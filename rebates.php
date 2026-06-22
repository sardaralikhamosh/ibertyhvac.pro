<?php
/*
 * Template Name: Rebates
 */

get_header();

/* ── Pricing table ────────────────────────────────────────────────────── */
$pricing_table = [
    1.5 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    2.0 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    2.5 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    3.0 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    3.5 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    4.0 => ['condenser_series'=>'Lennox ML14','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>14000,'monthly_high'=>233.33,'price_low'=>13400,'monthly_low'=>111.67],
    5.0 => ['condenser_series'=>'Lennox ML17','furnace_series'=>'Lennox ML196','coil'=>'Cased w/TXV','price_high'=>16500,'monthly_high'=>275.00,'price_low'=>15900,'monthly_low'=>132.50],
];

/* BTU map */
$btu_map = [
    '18'=>['btuh'=>18000,'tons'=>1.5],
    '24'=>['btuh'=>24000,'tons'=>2.0],
    '30'=>['btuh'=>30000,'tons'=>2.5],
    '36'=>['btuh'=>36000,'tons'=>3.0],
    '42'=>['btuh'=>42000,'tons'=>3.5],
    '48'=>['btuh'=>48000,'tons'=>4.0],
    '60'=>['btuh'=>60000,'tons'=>5.0],
];

/* Helper: derive tons from model number */
function rb_tons_from_model($model, $btu_map) {
    if (preg_match('/[A-Z](\d{2})[A-Z0-9]/i', $model, $m)) {
        $code = $m[1];
        if (isset($btu_map[$code])) return $btu_map[$code];
    }
    if (preg_match('/(\d{2})/', $model, $m)) {
        $code = $m[1];
        if (isset($btu_map[$code])) return $btu_map[$code];
    }
    return null;
}

/* ── AJAX handler: proxy Claude API call (server-side, keeps key secret) ─ */
add_action('wp_ajax_rb_detect_model',        'rb_detect_model_ajax');
add_action('wp_ajax_nopriv_rb_detect_model', 'rb_detect_model_ajax');
function rb_detect_model_ajax() {
    /* Verify nonce */
    if ( ! isset($_POST['nonce']) || ! wp_verify_nonce($_POST['nonce'], 'rb_detect_model_nonce') ) {
        wp_send_json_error(['message' => 'Security check failed.'], 403);
    }

    $api_key = defined('ANTHROPIC_API_KEY') ? ANTHROPIC_API_KEY : get_option('anthropic_api_key', '');
    if ( empty($api_key) ) {
        wp_send_json_error(['message' => 'API key not configured. Please type the model number manually.'], 500);
    }

    /* ── Step 1: Image → identifier ── */
    $image_b64  = sanitize_text_field($_POST['image_b64']   ?? '');
    $media_type = sanitize_text_field($_POST['media_type']  ?? 'image/jpeg');

    $allowed_types = ['image/jpeg','image/png','image/gif','image/webp'];
    if ( ! in_array($media_type, $allowed_types, true) ) {
        wp_send_json_error(['message' => 'Unsupported image type.'], 400);
    }

    $step1_body = wp_json_encode([
        'model'      => 'claude-sonnet-4-6',
        'max_tokens' => 300,
        'messages'   => [[
            'role'    => 'user',
            'content' => [
                [
                    'type'   => 'image',
                    'source' => ['type' => 'base64', 'media_type' => $media_type, 'data' => $image_b64],
                ],
                [
                    'type' => 'text',
                    'text' => "This is an AC / HVAC unit label. Find and extract identifiers in this priority order:\n1. Model No / Model Number / Model\n2. Serial No / Serial Number\n3. Style No / Style Number\n4. Any other product identifier code visible on the label.\n\nAC model numbers can be in ANY format (e.g. CA9030UKA2, 4TTR3036L1000AA, 13ACXN036-230).\n\nRespond ONLY with valid JSON, no markdown:\n{\"identifier_type\":\"Model No\",\"value\":\"EXTRACTED_VALUE\",\"brand\":\"BRAND_IF_VISIBLE\"}\n\nIf nothing found: {\"identifier_type\":null,\"value\":null,\"brand\":null}",
                ],
            ],
        ]],
    ]);

    $r1 = wp_remote_post('https://api.anthropic.com/v1/messages', [
        'timeout' => 30,
        'headers' => [
            'Content-Type'      => 'application/json',
            'x-api-key'         => $api_key,
            'anthropic-version' => '2023-06-01',
        ],
        'body' => $step1_body,
    ]);

    if ( is_wp_error($r1) ) {
        wp_send_json_error(['message' => 'API connection failed: ' . $r1->get_error_message()], 502);
    }

    $d1 = json_decode(wp_remote_retrieve_body($r1), true);
    $raw1 = $d1['content'][0]['text'] ?? '';
    $clean1 = preg_replace('/```[a-z]*|```/i', '', $raw1);
    $parsed = json_decode(trim($clean1), true);

    if ( empty($parsed['value']) || $parsed['value'] === 'null' ) {
        wp_send_json_error(['message' => 'Could not read any identifier from the label. Please type the model number manually.'], 200);
    }

    $ident_type  = $parsed['identifier_type'] ?? 'Identifier';
    $ident_value = trim($parsed['value']);
    $brand       = $parsed['brand'] ?? '';

    /* ── Step 2: Web search for BTU/tons ── */
    $step2_body = wp_json_encode([
        'model'      => 'claude-sonnet-4-6',
        'max_tokens' => 400,
        'tools'      => [['type' => 'web_search_20250305', 'name' => 'web_search']],
        'messages'   => [[
            'role'    => 'user',
            'content' => 'Search for the AC unit with ' . $ident_type . ' "' . $ident_value . '"' .
                         ($brand ? ' brand "' . $brand . '"' : '') .
                         '. Find its cooling capacity in BTU and tons. Respond ONLY with valid JSON (no markdown):' .
                         '{"tons":3.0,"btuh":36000,"model_confirmed":"EXACT_MODEL_STRING"}' .
                         ' If not found: {"tons":null,"btuh":null,"model_confirmed":null}',
        ]],
    ]);

    $r2 = wp_remote_post('https://api.anthropic.com/v1/messages', [
        'timeout' => 40,
        'headers' => [
            'Content-Type'      => 'application/json',
            'x-api-key'         => $api_key,
            'anthropic-version' => '2023-06-01',
        ],
        'body' => $step2_body,
    ]);

    $specs = null;
    if ( ! is_wp_error($r2) ) {
        $d2 = json_decode(wp_remote_retrieve_body($r2), true);
        $raw2 = '';
        foreach ( ($d2['content'] ?? []) as $blk ) {
            if ( ($blk['type'] ?? '') === 'text' ) $raw2 .= $blk['text'];
        }
        $clean2 = preg_replace('/```[a-z]*|```/i', '', $raw2);
        if ( preg_match('/\{[\s\S]*\}/', $clean2, $jm) ) {
            $specs = json_decode($jm[0], true);
        }
    }

    wp_send_json_success([
        'ident_type'       => $ident_type,
        'ident_value'      => $ident_value,
        'brand'            => $brand,
        'tons'             => $specs['tons']            ?? null,
        'btuh'             => $specs['btuh']            ?? null,
        'model_confirmed'  => $specs['model_confirmed'] ?? null,
    ]);
}

/* ── Handle form submission ───────────────────────────────────────────── */
$form_sent = false;

/* One-shot lock: hash the submitted nonce and store it as a transient for
   60 seconds. If the same nonce arrives a second time (double-submit, browser
   reload, or any re-fire) the send is skipped entirely, preventing duplicates. */
$_rb_nonce_val    = $_POST['rebates_nonce'] ?? '';
$_rb_lock_key     = 'rb_sent_' . md5( $_rb_nonce_val );
$_rb_already_sent = $_rb_nonce_val && get_transient( $_rb_lock_key );

if (
    ! $_rb_already_sent &&
    isset($_POST['rebates_nonce']) &&
    wp_verify_nonce($_POST['rebates_nonce'], 'rebates_form_nonce') &&
    isset($_POST['rb_action']) && $_POST['rb_action'] === 'rebates_form_submit'
) {
    /* Mark this nonce as used for 60 s — blocks any retry or reload duplication */
    set_transient( $_rb_lock_key, 1, 60 );
    $name        = sanitize_text_field($_POST['rebate_name']        ?? '');
    $email       = sanitize_email($_POST['rebate_email']            ?? '');
    $phone       = sanitize_text_field($_POST['rebate_phone']       ?? '');
    $address     = sanitize_text_field($_POST['rebate_address']     ?? '');
    $city        = sanitize_text_field($_POST['rebate_city']        ?? '');
    $state       = sanitize_text_field($_POST['rebate_state']       ?? '');
    $zip         = sanitize_text_field($_POST['rebate_zip']         ?? '');
    $model       = sanitize_text_field($_POST['rebate_model']       ?? '');
    $tons_val    = sanitize_text_field($_POST['rebate_tons']        ?? '');
    $description = sanitize_textarea_field($_POST['rebate_description'] ?? '');
    $qualify     = sanitize_text_field($_POST['qualify']            ?? '');
    $issues      = isset($_POST['hvac_issues'])
                   ? array_map('sanitize_text_field', (array)$_POST['hvac_issues'])
                   : [];

    /* Full address for display */
    $full_address = $address;
    if ( $city || $state || $zip ) {
        $full_address .= '<br>' . esc_html($city);
        if ($state) $full_address .= ', ' . esc_html($state);
        if ($zip)   $full_address .= ' ' . esc_html($zip);
    }

    /* Derive BTU / tons */
    $btu_info  = rb_tons_from_model($model, $btu_map);
    $tons_num  = $btu_info ? $btu_info['tons'] : floatval($tons_val);
    $tons_num  = floatval($tons_num);

    /* Look up pricing row */
    $pricing   = $pricing_table[$tons_num] ?? null;
    $is_low    = (stripos($qualify, 'not') === false && trim($qualify) !== '');

    /* ── Fixed recipient + domain ── */
    $to_email    = 'service@lhvac.com';
    $site_domain = parse_url( get_site_url(), PHP_URL_HOST );
    $subject     = 'New Rebate Request – ' . $name;

    /* ── Pricing strings ── */
    $price_label  = $is_low ? 'Price After Rebate (Low Income)'  : 'Price After Rebate (High Income)';
    $price_val    = $is_low ? ($pricing['price_low']   ?? 'N/A') : ($pricing['price_high']   ?? 'N/A');
    $monthly_val  = $is_low ? ($pricing['monthly_low'] ?? 'N/A') : ($pricing['monthly_high'] ?? 'N/A');
    $price_fmt    = is_numeric($price_val)   ? '$' . number_format($price_val,   2) : $price_val;
    $monthly_fmt  = is_numeric($monthly_val) ? '$' . number_format($monthly_val, 2) : $monthly_val;

    $cond_series  = $pricing['condenser_series'] ?? 'N/A';
    $furn_series  = $pricing['furnace_series']   ?? 'N/A';
    $coil_val     = $pricing['coil']             ?? 'N/A';
    $btuh_display = $btu_info ? number_format($btu_info['btuh']) . ' BTUh' : 'N/A';
    $tons_display = $tons_num ? $tons_num . ' Tons' : 'N/A';

    /* ── Build HTML email ── */
    $html_email = '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#f0f2f5;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f0f2f5;padding:30px 0;">
<tr><td align="center">
<table width="620" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:4px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.12);">

  <!-- Header -->
  <tr><td style="background:#2d358e;padding:28px 36px 22px;">
    <table width="100%" cellpadding="0" cellspacing="0"><tr>
      <td><img src="https://libertyhvac.pro/wp-content/uploads/2024/12/Liberty-Hvac-Logo_bw.png"
               alt="Liberty HVAC" width="180" height="auto"
               style="display:block;width:180px;height:auto;max-width:180px;border:0;outline:0;">
          <p style="color:rgba(255,255,255,.75);font-size:13px;margin:8px 0 0;">Rebate Request — Quote Summary</p></td>
      <td align="right"><p style="color:#fff;font-size:13px;margin:0;opacity:.8;">Date: ' . date('F j, Y') . '</p>
          <p style="color:#eb2127;font-size:11px;font-weight:700;letter-spacing:1px;margin:4px 0 0;text-transform:uppercase;">INVOICE</p></td>
    </tr></table>
  </td></tr>

  <!-- Client Info -->
  <tr><td style="padding:28px 36px 0;">
    <p style="font-size:11px;font-weight:700;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin:0 0 12px;">Client Information</p>
    <table width="100%" cellpadding="0" cellspacing="0"><tr>
      <td width="50%" style="vertical-align:top;padding-right:16px;">
        <p style="margin:0 0 6px;font-size:13px;color:#555;">Name</p>
        <p style="margin:0 0 16px;font-size:14px;font-weight:700;color:#222;">' . esc_html($name) . '</p>
        <p style="margin:0 0 6px;font-size:13px;color:#555;">Email</p>
        <p style="margin:0 0 16px;font-size:14px;font-weight:700;color:#222;">' . esc_html($email) . '</p>
      </td>
      <td width="50%" style="vertical-align:top;">
        <p style="margin:0 0 6px;font-size:13px;color:#555;">Phone</p>
        <p style="margin:0 0 16px;font-size:14px;font-weight:700;color:#222;">' . esc_html($phone) . '</p>
        <p style="margin:0 0 6px;font-size:13px;color:#555;">Address</p>
        <p style="margin:0 0 4px;font-size:14px;font-weight:700;color:#222;">' . esc_html($address) . '</p>
        <p style="margin:0 0 16px;font-size:14px;font-weight:700;color:#222;">' . esc_html($city) . ($state ? ', ' . esc_html($state) : '') . ($zip ? ' ' . esc_html($zip) : '') . '</p>
      </td>
    </tr></table>
  </td></tr>

  <!-- Divider -->
  <tr><td style="padding:4px 36px 0;"><hr style="border:none;border-top:1px solid #eaeaea;margin:0;"></td></tr>

  <!-- Equipment Details -->
  <tr><td style="padding:24px 36px 0;">
    <p style="font-size:11px;font-weight:700;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin:0 0 14px;">Equipment Details</p>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
      <thead><tr style="background:#2d358e;">
        <th style="padding:11px 14px;font-size:12px;font-weight:700;color:#fff;text-align:left;">Field</th>
        <th style="padding:11px 14px;font-size:12px;font-weight:700;color:#fff;text-align:left;">Value</th>
      </tr></thead>
      <tbody>
        <tr style="background:#f7f8fc;"><td style="padding:11px 14px;font-size:13px;color:#555;">AC Model Number</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . esc_html($model) . '</td></tr>
        <tr style="background:#fff;"><td style="padding:11px 14px;font-size:13px;color:#555;">Cooling Capacity (BTUh)</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . $btuh_display . '</td></tr>
        <tr style="background:#f7f8fc;"><td style="padding:11px 14px;font-size:13px;color:#555;">Tons</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . $tons_display . '</td></tr>
        <tr style="background:#fff;"><td style="padding:11px 14px;font-size:13px;color:#555;">Condenser Series</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . esc_html($cond_series) . '</td></tr>
        <tr style="background:#f7f8fc;"><td style="padding:11px 14px;font-size:13px;color:#555;">Furnace Series</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . esc_html($furn_series) . '</td></tr>
        <tr style="background:#fff;"><td style="padding:11px 14px;font-size:13px;color:#555;">Coil</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:#222;">' . esc_html($coil_val) . '</td></tr>
        <tr style="background:#f7f8fc;"><td style="padding:11px 14px;font-size:13px;color:#555;">Income Eligibility</td><td style="padding:11px 14px;font-size:13px;font-weight:700;color:' . ($is_low ? '#2d358e' : '#555') . ';">' . esc_html($qualify) . '</td></tr>
      </tbody>
    </table>
  </td></tr>

  <!-- Pricing Summary -->
  <tr><td style="padding:24px 36px 0;">
    <p style="font-size:11px;font-weight:700;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin:0 0 14px;">Pricing Summary</p>
    <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
      <thead><tr style="background:#eb2127;">
        <th style="padding:12px 16px;font-size:13px;font-weight:700;color:#fff;text-align:left;">' . $price_label . '</th>
        <th style="padding:12px 16px;font-size:13px;font-weight:700;color:#fff;text-align:right;">Monthly Cost</th>
      </tr></thead>
      <tbody><tr style="background:#fff5f5;">
        <td style="padding:16px;font-size:26px;font-weight:900;color:#eb2127;">' . $price_fmt . '</td>
        <td style="padding:16px;font-size:26px;font-weight:900;color:#eb2127;text-align:right;">' . $monthly_fmt . '<span style="font-size:13px;font-weight:400;color:#888;">/mo</span></td>
      </tr></tbody>
    </table>
  </td></tr>

  <!-- HVAC Issues -->
  <tr><td style="padding:24px 36px 0;">
    <p style="font-size:11px;font-weight:700;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin:0 0 10px;">Reported HVAC Issues</p>
    <ul style="margin:0;padding-left:18px;">' .
      implode('', array_map(fn($i) => '<li style="font-size:13px;color:#444;margin-bottom:5px;">' . esc_html($i) . '</li>', $issues ?: ['None selected'])) .
    '</ul></td></tr>

  <!-- Description -->
  <tr><td style="padding:20px 36px 0;">
    <p style="font-size:11px;font-weight:700;color:#888;letter-spacing:1.5px;text-transform:uppercase;margin:0 0 8px;">Additional Description</p>
    <p style="font-size:13px;color:#444;margin:0;line-height:1.65;">' . nl2br(esc_html($description ?: 'N/A')) . '</p>
  </td></tr>

  <!-- Footer -->
  <tr><td style="padding:30px 36px;">
    <hr style="border:none;border-top:1px solid #eaeaea;margin:0 0 20px;">
    <p style="font-size:12px;color:#aaa;margin:0;text-align:center;">This is an automated quote summary from Liberty HVAC. A team member will contact you shortly.</p>
    <p style="font-size:12px;color:#aaa;margin:6px 0 0;text-align:center;">&copy; ' . date('Y') . ' Liberty HVAC &mdash; All Rights Reserved</p>
  </td></tr>

</table></td></tr></table>
</body></html>';

    /* ══════════════════════════════════════════════════════════════════════
       EMAIL SENDING — single send, one email total
       -----------------------------------------------------------------------
       To:  admin (service@lhvac.com)
       Cc:  customer (from the form's email field)
       Both parties see each other and receive exactly ONE email each.
    ══════════════════════════════════════════════════════════════════════ */

    /* ── Shared sender identity ── */
    $from_name = 'Liberty HVAC';
    $from_addr = 'noreply@' . $site_domain;   /* same domain as site → passes SPF */

    /* ── Force HTML content-type for the wp_mail call below ── */
    $rb_set_html_ct = static function () { return 'text/html'; };
    add_filter( 'wp_mail_content_type', $rb_set_html_ct );

    /* ── PHPMailer hook: align envelope MAIL FROM with header From
       (mismatch is the #1 cause of spam-folder classification)       ── */
    $rb_fix_sender = static function ( $phpmailer ) use ( $from_addr ) {
        $phpmailer->Sender  = $from_addr;   /* SMTP envelope From */
        $phpmailer->XMailer = ' ';          /* suppress X-Mailer fingerprint */
    };
    add_action( 'phpmailer_init', $rb_fix_sender );

    /* ── Collect any uploaded picture attachments ── */
    $attachments = [];
    if ( ! empty( $_FILES['rebate_pictures']['name'][0] ) ) {
        $upload = wp_upload_dir();
        foreach ( $_FILES['rebate_pictures']['tmp_name'] as $k => $tmp ) {
            if ( $_FILES['rebate_pictures']['error'][ $k ] === UPLOAD_ERR_OK ) {
                $fname = sanitize_file_name( $_FILES['rebate_pictures']['name'][ $k ] );
                $dest  = trailingslashit( $upload['path'] ) . $fname;
                if ( move_uploaded_file( $tmp, $dest ) ) {
                    $attachments[] = $dest;
                }
            }
        }
    }

    /* ── Build headers: To = admin, Cc = customer, Reply-To = customer ── */
    $headers = [
        'From: '     . $from_name . ' <' . $from_addr . '>',
        'Reply-To: ' . $name . ' <' . $email . '>',
    ];
    if ( $email && is_email( $email ) ) {
        $headers[] = 'Cc: ' . $name . ' <' . $email . '>';
    }

    /* ── Single send — admin gets it as To:, customer gets it as Cc: ── */
    $sent = wp_mail( $to_email, $subject, $html_email, $headers, $attachments );
    if ( ! $sent ) {
        error_log( '[Liberty HVAC Rebates] wp_mail FAILED — To: ' . $to_email . ' | Cc: ' . $email );
    }

    /* ── Clean up hooks immediately so other WP emails are unaffected ── */
    remove_filter( 'wp_mail_content_type', $rb_set_html_ct );
    remove_action( 'phpmailer_init',       $rb_fix_sender );

    $form_sent = true;
}
?>
<style>
/* ═══════════════════════════════════════════════
   BASE RESET (scoped)
   ═══════════════════════════════════════════════ */
.rb-wrap *, .rb-wrap *::before, .rb-wrap *::after { box-sizing: border-box; }
.rb-wrap { font-family: 'Roboto', sans-serif; color: #222; line-height: 1.5; }

/* ═══════════════════════════════════════════════
   HERO BANNER
   ═══════════════════════════════════════════════ */
.rb-hero {
    position: relative;
    background: url('https://libertyhvac.pro/wp-content/uploads/2026/06/slider-banner-scaled-1.png')
                center top / cover no-repeat;
    padding: 56px 24px 48px;
    text-align: center;
}
.rb-hero::after { content: ''; position: absolute; inset: 0; }
.rb-hero__inner { position: relative; z-index: 2; max-width: 700px; margin: 0 auto; }
.rb-hero h1 { font-size: 30px; font-weight: 900; color: #fff; line-height: 1.25; margin: 0 0 12px; letter-spacing: .2px; }
.rb-hero p  { font-size: 14px; color: rgba(255,255,255,.88); font-weight: 400; margin: 0; line-height: 1.65; }

/* ═══════════════════════════════════════════════
   FORM WRAPPER
   ═══════════════════════════════════════════════ */
.rb-form-wrap { max-width: 600px; margin: 0 auto; padding: 36px 24px 0; }

.rb-group { margin-bottom: 16px; }
.rb-label { display: block; font-size: 13.5px; font-weight: 700; color: #111; margin-bottom: 5px; }
.rb-input,
.rb-textarea {
    display: block; width: 100%; padding: 9px 11px;
    background: #e4e4e4; border: none; border-radius: 0;
    font-size: 13.5px; font-family: inherit; color: #333;
    outline: none; appearance: none; -webkit-appearance: none;
}
.rb-input::placeholder, .rb-textarea::placeholder { color: #aaa; font-size: 13px; }
.rb-textarea { z-index: 1; position: relative; height: 112px; resize: vertical; }

/* ── Two-col row ── */
.rb-row-2 { display: flex; gap: 14px; }
.rb-row-2 .rb-group { flex: 1; min-width: 0; }

/* ── Three-col row (City / State / Zip) ── */
.rb-row-3 { display: flex; gap: 14px; }
.rb-row-3 .rb-group { min-width: 0; }
.rb-row-3 .rb-col-city  { flex: 2; }   /* City gets more space */
.rb-row-3 .rb-col-state { flex: 1; }
.rb-row-3 .rb-col-zip   { flex: 1; }

/* ── Checkboxes ── */
.rb-cb-heading { font-size: 14px; font-weight: 700; color: #111; margin-bottom: 10px; display: block; }
.rb-cb-item { display: flex; align-items: center; gap: 10px; margin-bottom: 9px; }
.rb-cb-item input[type="checkbox"] {
    width: 17px; height: 17px; border: 3.5px solid #fff; border-radius: 2px;
    background: #e8e8e8; appearance: none; -webkit-appearance: none;
    cursor: pointer; flex-shrink: 0; position: relative; accent-color: #2d358e;
}
.rb-cb-item input[type="checkbox"]:checked { background: #2d358e; border-color: #2d358e; }
.rb-cb-item input[type="checkbox"]:checked::after {
    content: ''; position: absolute; left: 3px; top: 0px;
    width: 5px; height: 9px; border: 3.5px solid #fff;
    border-top: none; border-left: none; transform: rotate(45deg);
}
.rb-cb-item span { font-size: 13.5px; color: #333; }

/* ── Model number section ── */
.rb-model-tabs { display: flex; gap: 0; margin-bottom: 10px; }
.rb-model-tab {
    flex: 1; padding: 8px 12px; font-size: 12.5px; font-weight: 600;
    font-family: inherit; cursor: pointer; border: none;
    border-bottom: 3px solid transparent; background: #e4e4e4;
    color: #666; transition: all .2s; text-align: center;
}
.rb-model-tab.rb-tab-active { background: #2d358e; color: #fff; border-bottom-color: #eb2127; }
.rb-model-panel { display: none; }
.rb-model-panel.rb-panel-active { display: block; }

.rb-model-img-zone {
    position: relative; background: #efefef; border: 1.5px dashed #c0c0c0;
    padding: 28px 20px 22px; text-align: center; cursor: pointer;
}
.rb-model-img-zone input[type="file"] {
    position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
}
.rb-model-img-zone .rb-upload-text { font-size: 14px; font-weight: 600; color: #888; margin: 0 0 3px; }
.rb-model-img-zone .rb-upload-sub  { font-size: 12px; color: #aaa; margin: 0; }

.rb-detect-status { margin-top: 8px; font-size: 13px; color: #2d358e; font-weight: 600; min-height: 20px; }
.rb-detect-status.rb-error   { color: #eb2127; }
.rb-detect-status.rb-success { color: #1a8a3c; }

/* ── Select dropdown ── */
.rb-select {
    cursor: pointer;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%23666' d='M6 8L0 0h12z'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 12px center; padding-right: 34px;
}
.rb-select option { font-size: 13.5px; }
.rb-select.rb-auto-filled { background-color: #d4f0dd; color: #1a5c2a; font-weight: 700; }
#rb_model_tons.rb-auto-filled { background: #d4f0dd; color: #1a5c2a; font-weight: 700; }
#rb_model_tons:focus { background: #e4e4e4 !important; color: #333 !important; font-weight: 400; }

/* ── Upload zone ── */
.rb-upload-label { display: block; font-size: 13.5px; font-weight: 700; color: #111; margin-bottom: 6px; }
.rb-upload-zone {
    position: relative; background: #efefef; border: 1.5px dashed #c0c0c0;
    padding: 36px 20px 30px; text-align: center; cursor: pointer; margin-bottom: 0;
}
.rb-upload-zone input[type="file"] {
    position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
}
.rb-upload-zone .rb-cloud-icon { width: 52px; height: 52px; display: block; margin: 0 auto 10px; }
.rb-upload-zone .rb-upload-text { font-size: 14px; font-weight: 600; color: #888; margin: 0 0 3px; }
.rb-upload-zone .rb-upload-sub  { font-size: 12px; color: #aaa; margin: 0; }
.rb-file-names { font-size: 12px; color: #555; margin-top: 6px; word-break: break-all; }

/* ═══════════════════════════════════════════════
   BLUE BAND
   ═══════════════════════════════════════════════ */
.rb-blue-band { background: #2d358e; height: 48px; width: 100%; }

/* ═══════════════════════════════════════════════
   ELIGIBILITY SECTION
   ═══════════════════════════════════════════════ */
.rb-eligibility { background: #2d358e; padding: 8px 24px 36px; text-align: center; }
.rb-eligibility h2 { font-size: 28px; font-weight: 900; color: #fff; margin: 0 0 6px; letter-spacing: .2px; }
.rb-eligibility p  { font-size: 14px; color: rgba(255,255,255,.80); margin: 0; font-weight: 400; }

/* ═══════════════════════════════════════════════
   INCOME TABLE
   ═══════════════════════════════════════════════ */
.rb-table-outer { max-width: 600px; margin: 0 auto; padding: 30px 24px 0; }
.rb-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.rb-table thead th { padding: 13px 16px; font-size: 14.5px; font-weight: 700; color: #fff; text-align: center; font-family: inherit; }
.rb-table thead th:first-child { background: #2d358e; width: 36%; }
.rb-table thead th:last-child  { background: #eb2127; width: 64%; }
.rb-table tbody td { padding: 13px 16px; font-size: 16px; font-weight: 700; text-align: center; color: #222; font-family: inherit; border: 1px solid #fff; }
.rb-table tbody tr:nth-child(odd)  td:first-child { background: #c8d3df; }
.rb-table tbody tr:nth-child(even) td:first-child { background: #d6dfe9; }
.rb-table tbody tr:nth-child(odd)  td:last-child  { background: #d6dfe9; }
.rb-table tbody tr:nth-child(even) td:last-child  { background: #e0e6ee; }

/* ═══════════════════════════════════════════════
   QUALIFY BUTTONS
   ═══════════════════════════════════════════════ */
.rb-qualify-wrap { max-width: 600px; margin: 22px auto 0; padding: 0 24px; display: flex; gap: 0; }
.rb-qualify-btn {
    flex: 1; padding: 12px 10px; font-size: 14px; font-weight: 600; font-family: inherit;
    cursor: pointer; background: #fff; border-radius: 0;
    transition: background .25s, color .25s; text-align: center; letter-spacing: .2px;
}
.rb-qualify-btn--yes { border: 2px solid #eb2127; color: #eb2127; }
.rb-qualify-btn--yes.rb-active, .rb-qualify-btn--yes:hover { background: #eb2127; color: #fff; }
.rb-qualify-btn--no  { border: 2px solid #ccc; border-left: none; color: #555; }
.rb-qualify-btn--no.rb-active, .rb-qualify-btn--no:hover { background: #ccc; color: #333; }

/* ═══════════════════════════════════════════════
   SUBMIT BUTTON
   ═══════════════════════════════════════════════ */
.rb-submit-wrap { max-width: 600px; margin: 22px auto 44px; padding: 0 24px; text-align: center; }
.rb-submit-btn {
    display: inline-block; background: #eb2127; color: #fff; border: none;
    padding: 13px 0; width: 220px; font-size: 13.5px; font-weight: 700; font-family: inherit;
    letter-spacing: 1.2px; text-transform: uppercase; cursor: pointer; border-radius: 0;
    transition: background .25s;
}
.rb-submit-btn:hover { background: #c41a1f; }

/* ═══════════════════════════════════════════════
   NJ NATURAL GAS SECTION
   ═══════════════════════════════════════════════ */
.rb-njgas { background: #2d358e; padding: 38px 24px 42px; text-align: center; }
.rb-njgas h3 { font-size: 24px; font-weight: 700; color: #fff; margin: 0 0 5px; }
.rb-njgas p  { font-size: 14px; color: rgba(255,255,255,.78); margin: 0 0 22px; font-weight: 400; }
.rb-njgas-btn {
    display: inline-block; background: #eb2127; color: #fff;
    padding: 13px 32px; font-size: 13px; font-weight: 700;
    letter-spacing: 1.2px; text-decoration: none; text-transform: uppercase;
    font-family: inherit; border-radius: 0; transition: background .25s;
}
.rb-njgas-btn:hover { background: #c41a1f; color: #fff; text-decoration: none; }

/* ═══════════════════════════════════════════════
   SUCCESS POPUP
   ═══════════════════════════════════════════════ */
.rb-overlay {
    display: none; position: fixed; inset: 0;
    background: rgba(0,0,0,.6); z-index: 999999;
    align-items: center; justify-content: center; padding: 20px;
}
.rb-overlay.rb-show { display: flex; }
.rb-popup {
    background: #fff; max-width: 440px; width: 100%;
    padding: 46px 36px 40px; text-align: center;
    border-top: 6px solid #2d358e; animation: rbPop .3s ease; position: relative;
}
@keyframes rbPop { from { transform: scale(.84); opacity: 0; } to { transform: scale(1); opacity: 1; } }
.rb-popup__icon {
    width: 60px; height: 60px; background: #2d358e; border-radius: 50%;
    display: flex; align-items: center; justify-content: center; margin: 0 auto 18px;
}
.rb-popup__icon svg { width: 28px; height: 28px; stroke: #fff; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; fill: none; }
.rb-popup h3 { font-size: 21px; font-weight: 900; color: #2d358e; margin: 0 0 10px; }
.rb-popup p  { font-size: 14.5px; color: #555; line-height: 1.65; margin: 0 0 24px; }
.rb-popup__close {
    background: #eb2127; color: #fff; border: none;
    padding: 12px 38px; font-size: 13.5px; font-weight: 700;
    letter-spacing: .8px; text-transform: uppercase; cursor: pointer;
    font-family: inherit; border-radius: 0; transition: background .25s;
}
.rb-popup__close:hover { background: #c41a1f; }

/* ═══════════════════════════════════════════════
   VALIDATION STYLES
   ═══════════════════════════════════════════════ */
.rb-input.rb-field-error,
.rb-textarea.rb-field-error { border: 2px solid #eb2127 !important; background: #fff0f0 !important; outline: none; }
.rb-field-error-msg { display: none; color: #eb2127; font-size: 12px; font-weight: 600; margin-top: 4px; }
.rb-field-error-msg.rb-show { display: block; }
.rb-model-img-zone.rb-field-error { border-color: #eb2127 !important; background: #fff0f0 !important; }

.rb-qualify-error-msg { display: none; text-align: center; color: #eb2127; font-size: 12.5px; font-weight: 600; margin-top: 8px; padding: 0 24px; }
.rb-qualify-error-msg.rb-show { display: block; }
.rb-qualify-wrap.rb-qualify-group-error .rb-qualify-btn--yes,
.rb-qualify-wrap.rb-qualify-group-error .rb-qualify-btn--no {
    border-color: #eb2127 !important; color: #eb2127 !important; animation: rbShake .35s ease;
}
@keyframes rbShake { 0%,100% { transform: translateX(0); } 20% { transform: translateX(-5px); } 60% { transform: translateX(5px); } }

.rb-error-banner { display: none; max-width: 600px; margin: 14px auto 0; padding: 12px 18px; background: #fff0f0; border-left: 4px solid #eb2127; font-size: 13px; font-weight: 600; color: #c00; }
.rb-error-banner.rb-show { display: block; }

.rb-spinner { display: inline-block; width: 14px; height: 14px; border: 2px solid #c0c8e8; border-top-color: #2d358e; border-radius: 50%; animation: rbSpin .7s linear infinite; vertical-align: middle; margin-right: 6px; }
@keyframes rbSpin { to { transform: rotate(360deg); } }

/* ═══════════════════════════════════════════════
   RESPONSIVE
   ═══════════════════════════════════════════════ */
@media (max-width: 768px) {
    .rb-hero h1 { font-size: 24px; }
    .rb-eligibility h2 { font-size: 24px; }
}
@media (max-width: 560px) {
    .rb-hero { padding: 44px 16px 36px; }
    .rb-hero h1 { font-size: 21px; }
    .rb-form-wrap { padding: 28px 16px 0; }
    .rb-row-2 { flex-direction: column; gap: 0; }
    .rb-row-3 { flex-direction: column; gap: 0; }  /* stack on mobile */
    .rb-table-outer { padding: 22px 16px 0; }
    .rb-qualify-wrap { padding: 0 16px; flex-direction: column; gap: 10px; }
    .rb-qualify-btn--no { border-left: 2px solid #ccc; }
    .rb-submit-wrap { padding: 0 16px; }
    .rb-submit-btn { width: 100%; }
    .rb-table thead th { font-size: 13px; padding: 11px 10px; }
    .rb-table tbody td { font-size: 14px; padding: 11px 10px; border: 2px solid #fff; }
    .rb-njgas h3 { font-size: 20px; }
    .rb-popup { padding: 36px 22px 30px; }
}
@media (max-width: 380px) {
    .rb-hero h1 { font-size: 18px; }
    .rb-njgas-btn { padding: 12px 20px; font-size: 12px; }
    .rb-hero__inner { min-height: 300px; display: grid; justify-content: center; align-content: end; }
}
@media screen and (min-width: 400px) {
    .rb-hero__inner { min-height: 450px; position: relative; display: grid; justify-content: center; align-content: center; }
}
</style>

<div class="rb-wrap">

    <!-- ── HERO ─────────────────────────────── -->
    <div class="rb-hero">
        <div class="rb-hero__inner">
            <h1>Brand New HVAC System<br>$0 Down 0% Financing</h1>
            <p>Please tell us about yourself and your heat and AC equipment<br>Fill out and receive a quote in your inbox in minutes</p>
        </div>
    </div>

    <!-- ── FORM ─────────────────────────────── -->
    <form id="rb-form" method="post" enctype="multipart/form-data" novalidate>
        <?php wp_nonce_field('rebates_form_nonce', 'rebates_nonce'); ?>
        <input type="hidden" name="rb_action" value="rebates_form_submit">
        <input type="hidden" name="qualify"   id="rb-qualify-val" value="">

        <div class="rb-form-wrap">

            <!-- Name -->
            <div class="rb-group">
                <label class="rb-label" for="rb_name">Name* (as it appears on utility bills)</label>
                <input class="rb-input" type="text" id="rb_name" name="rebate_name" required>
                <span class="rb-field-error-msg" id="err-name">Please enter your name.</span>
            </div>

            <!-- Email + Phone -->
            <div class="rb-row-2">
                <div class="rb-group">
                    <label class="rb-label" for="rb_email">Email*</label>
                    <input class="rb-input" type="email" id="rb_email" name="rebate_email" required>
                    <span class="rb-field-error-msg" id="err-email">Please enter a valid email address.</span>
                </div>
                <div class="rb-group">
                    <label class="rb-label" for="rb_phone">Phone*</label>
                    <input class="rb-input" type="tel" id="rb_phone" name="rebate_phone" required>
                    <span class="rb-field-error-msg" id="err-phone">Please enter your phone number.</span>
                </div>
            </div>

            <!-- Address -->
            <div class="rb-group">
                <label class="rb-label" for="rb_address">Address*</label>
                <input class="rb-input" type="text" id="rb_address" name="rebate_address"
                       placeholder="Street address" required>
                <span class="rb-field-error-msg" id="err-address">Please enter your address.</span>
            </div>

            <!-- City / State / Zip -->
            <div class="rb-row-3">
                <div class="rb-group rb-col-city">
                    <label class="rb-label" for="rb_city">City*</label>
                    <input class="rb-input" type="text" id="rb_city" name="rebate_city" required>
                    <span class="rb-field-error-msg" id="err-city">Please enter your city.</span>
                </div>
                <div class="rb-group rb-col-state">
                    <label class="rb-label" for="rb_state">State*</label>
                    <input class="rb-input" type="text" id="rb_state" name="rebate_state"
                           placeholder="e.g. NJ" maxlength="2" required>
                    <span class="rb-field-error-msg" id="err-state">Required.</span>
                </div>
                <div class="rb-group rb-col-zip">
                    <label class="rb-label" for="rb_zip">Zip*</label>
                    <input class="rb-input" type="text" id="rb_zip" name="rebate_zip"
                           placeholder="00000" maxlength="10" required>
                    <span class="rb-field-error-msg" id="err-zip">Required.</span>
                </div>
            </div>

            <!-- AC Model Number — dual-input -->
            <div class="rb-group">
                <label class="rb-label">AC outside unit model number*</label>

                <div class="rb-model-tabs">
                    <button type="button" class="rb-model-tab rb-tab-active" id="rb-tab-manual">
                        ✏️ &nbsp;Type Model Number
                    </button>
                    <button type="button" class="rb-model-tab" id="rb-tab-image">
                        📷 &nbsp;Upload Label Photo
                    </button>
                </div>

                <!-- Panel 1: manual -->
                <div class="rb-model-panel rb-panel-active" id="rb-panel-manual">
                    <input class="rb-input" type="text" id="rb_model" name="rebate_model"
                           placeholder="e.g. CA9030UKA2, 4TTR3036L1000AA, 13ACXN036-230…" autocomplete="off">
                    <span class="rb-field-error-msg" id="err-model">Please enter or detect the AC model number.</span>
                </div>

                <!-- Panel 2: image upload -->
                <div class="rb-model-panel" id="rb-panel-image">
                    <div class="rb-model-img-zone" id="rb-model-img-zone">
                        <input type="file" id="rb_model_image" accept="image/*" aria-label="Upload model label photo">
                        <p class="rb-upload-text">Drag &amp; drop or click to upload label photo</p>
                        <p class="rb-upload-sub">We'll detect the model number automatically</p>
                    </div>
                    <div class="rb-detect-status" id="rb-detect-status"></div>
                </div>
            </div>

            <!-- Tons dropdown -->
            <div class="rb-group">
                <label class="rb-label" for="rb_model_tons">Tons* <span style="font-weight:400;color:#888;font-size:12px;">(auto-detected or select manually)</span></label>
                <select class="rb-input rb-select" id="rb_model_tons" name="rebate_tons">
                    <option value="">— Select Tons —</option>
                    <option value="1.5">1.5 Tons (18,000 BTUh)</option>
                    <option value="2">2.0 Tons (24,000 BTUh)</option>
                    <option value="2.5">2.5 Tons (30,000 BTUh)</option>
                    <option value="3">3.0 Tons (36,000 BTUh)</option>
                    <option value="3.5">3.5 Tons (42,000 BTUh)</option>
                    <option value="4">4.0 Tons (48,000 BTUh)</option>
                    <option value="5">5.0 Tons (60,000 BTUh)</option>
                </select>
                <span class="rb-field-error-msg" id="err-tons">Please select the Tons value.</span>
            </div>

            <!-- Checkboxes -->
            <div class="rb-group">
                <span class="rb-cb-heading">Tell us about your Heat and AC issues:</span>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss1" name="hvac_issues[]" value="Unit is just old and its time to replace">
                    <span>Unit is just old and its time to replace</span>
                </div>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss2" name="hvac_issues[]" value="Some rooms get too cold while others are too hot">
                    <span>Some rooms get too cold while others are too hot</span>
                </div>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss3" name="hvac_issues[]" value="The AC can't keep up on hot days">
                    <span>The AC can't keep up on hot days</span>
                </div>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss4" name="hvac_issues[]" value="It's too dry or humid">
                    <span>It's too dry or humid</span>
                </div>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss5" name="hvac_issues[]" value="The system is noisy">
                    <span>The system is noisy</span>
                </div>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss6" name="hvac_issues[]" value="Other (please specify)">
                    <span>Other (please specify)</span>
                </div>
            </div>

            <!-- Textarea -->
            <div class="rb-group">
                <textarea class="rb-textarea" name="rebate_description" placeholder="Describe the issue in detail:"></textarea>
            </div>

        </div><!-- /.rb-form-wrap -->

        <!-- ── VALIDATION ERROR BANNER ────── -->
        <div class="rb-error-banner" id="rb-error-banner">
            ⚠️ Please fill in all required fields and select your eligibility before submitting.
        </div>

        <!-- ── BLUE BAND ───────────────────── -->
        <div class="rb-blue-band"></div>

        <!-- ── ELIGIBILITY ─────────────────── -->
        <div class="rb-eligibility">
            <h2>Check your Eligibility</h2>
            <p>for special lower monthly cost and additional rebates</p>
        </div>

        <!-- ── INCOME TABLE ────────────────── -->
        <div class="rb-table-outer">
            <table class="rb-table" role="table" aria-label="Income eligibility table">
                <thead>
                    <tr>
                        <th scope="col">Household Size</th>
                        <th scope="col">Maximum Gross Annual Income</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>1</td><td>$63,840</td></tr>
                    <tr><td>2</td><td>$86,560</td></tr>
                    <tr><td>3</td><td>$109,280</td></tr>
                    <tr><td>4</td><td>$132,000</td></tr>
                    <tr><td>5</td><td>$154,720</td></tr>
                    <tr><td>6</td><td>$177,440</td></tr>
                    <tr><td>7</td><td>$200,160</td></tr>
                    <tr><td>8</td><td>$222,880</td></tr>
                    <tr><td>9</td><td>$238,600</td></tr>
                    <tr><td>10</td><td>$260,600</td></tr>
                </tbody>
            </table>
        </div>

        <!-- ── QUALIFY BUTTONS ─────────────── -->
        <div class="rb-qualify-wrap" id="rb-qualify-wrap">
            <button type="button" class="rb-qualify-btn rb-qualify-btn--yes" id="rb-btn-yes">I Qualify</button>
            <button type="button" class="rb-qualify-btn rb-qualify-btn--no"  id="rb-btn-no">I do not Qualify</button>
        </div>
        <div class="rb-qualify-error-msg" id="rb-qualify-error">Please select your eligibility (I Qualify / I do not Qualify)</div>

        <!-- ── SUBMIT ──────────────────────── -->
        <div class="rb-submit-wrap">
            <button type="submit" class="rb-submit-btn">SUBMIT</button>
        </div>

    </form>

    <!-- ── NJ NATURAL GAS ─────────────────── -->
    <div class="rb-njgas">
        <h3>NJ Natural Gas</h3>
        <p>(sign up for utility company financing)</p>
        <a href="https://powerforms.docusign.net/22cbeaf4-ad88-4419-8f57-e014c1687adb?env=na2&acct=012126eb-efad-4a70-b29a-c2482d2a8b9f&accountId=012126eb-efad-4a70-b29a-c2482d2a8b9f"
           target="_blank" rel="noopener noreferrer" class="rb-njgas-btn">
            CLICK HERE TO APPLY
        </a>
    </div>

</div><!-- /.rb-wrap -->

<!-- ── SUCCESS POPUP ──────────────────────── -->
<div class="rb-overlay" id="rb-overlay" role="dialog" aria-modal="true" aria-labelledby="rb-popup-title">
    <div class="rb-popup">
        <div class="rb-popup__icon">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
        </div>
        <h3 id="rb-popup-title">Thank You!</h3>
        <p>Your request has been submitted successfully.<br>
           We'll be in touch shortly with your quote.<br>
           <strong>A copy has been sent to your email.</strong></p>
        <button class="rb-popup__close" id="rb-popup-close">OK, GOT IT</button>
    </div>
</div>

<!-- ── JAVASCRIPT ─────────────────────────── -->
<script>
(function () {
    'use strict';

    /* ── WP AJAX config injected by PHP ── */
    var RB_AJAX_URL   = '<?php echo esc_js(admin_url("admin-ajax.php")); ?>';
    var RB_NONCE      = '<?php echo esc_js(wp_create_nonce("rb_detect_model_nonce")); ?>';

    /* ─── BTU / Tons lookup table ─── */
    var BTU_MAP = {
        '18': { btuh: 18000, tons: 1.5 },
        '24': { btuh: 24000, tons: 2.0 },
        '30': { btuh: 30000, tons: 2.5 },
        '36': { btuh: 36000, tons: 3.0 },
        '42': { btuh: 42000, tons: 3.5 },
        '48': { btuh: 48000, tons: 4.0 },
        '60': { btuh: 60000, tons: 5.0 }
    };

    function tonsFromModel(model) {
        if (!model) return null;
        var m;
        m = model.match(/[A-Z](\d{2})[A-Z0-9]/i);
        if (m && BTU_MAP[m[1]]) return BTU_MAP[m[1]];
        m = model.match(/[-_]0?(\d{2,3})[-_]/);
        if (m) {
            var seg = m[1].replace(/^0+/, '');
            if (seg.length === 3) seg = seg.slice(0, 2);
            if (BTU_MAP[seg]) return BTU_MAP[seg];
        }
        m = model.match(/0(\d{2})/g);
        if (m) {
            for (var i = 0; i < m.length; i++) {
                var code = m[i].slice(1);
                if (BTU_MAP[code]) return BTU_MAP[code];
            }
        }
        m = model.match(/(\d{2})/g);
        if (m) {
            for (var j = 0; j < m.length; j++) {
                if (BTU_MAP[m[j]]) return BTU_MAP[m[j]];
            }
        }
        return null;
    }

    function applyTons(info) {
        var tonsField = document.getElementById('rb_model_tons');
        if (!tonsField) return;
        if (info) {
            var tonsStr = String(info.tons);
            if (tonsStr.endsWith('.0')) tonsStr = tonsStr.slice(0, -2);
            tonsField.value = tonsStr;
            tonsField.classList.add('rb-auto-filled');
            tonsField.classList.remove('rb-field-error');
            var e = document.getElementById('err-tons');
            if (e) e.classList.remove('rb-show');
        } else {
            tonsField.value = '';
            tonsField.classList.remove('rb-auto-filled');
        }
    }

    /* ─── Model number tabs ─── */
    var tabManual   = document.getElementById('rb-tab-manual');
    var tabImage    = document.getElementById('rb-tab-image');
    var panelManual = document.getElementById('rb-panel-manual');
    var panelImage  = document.getElementById('rb-panel-image');
    var modelInput  = document.getElementById('rb_model');

    function showTab(tab) {
        var isManual = (tab === 'manual');
        tabManual.classList.toggle('rb-tab-active', isManual);
        tabImage.classList.toggle('rb-tab-active', !isManual);
        panelManual.classList.toggle('rb-panel-active', isManual);
        panelImage.classList.toggle('rb-panel-active', !isManual);
    }

    if (tabManual) tabManual.addEventListener('click', function () { showTab('manual'); });
    if (tabImage)  tabImage.addEventListener('click',  function () { showTab('image');  });

    /* ─── Manual model → auto-fill tons ─── */
    if (modelInput) {
        modelInput.addEventListener('input', function () {
            applyTons(tonsFromModel(this.value.trim()));
        });
    }

    /* ─── Detect status helper ─── */
    var detectStatus = document.getElementById('rb-detect-status');
    function setStatus(msg, type) {
        if (!detectStatus) return;
        detectStatus.className = 'rb-detect-status' + (type ? ' rb-' + type : '');
        detectStatus.innerHTML = msg;
    }

    /* ─── Image → WP AJAX proxy → detect model ─── */
    var modelImgInput = document.getElementById('rb_model_image');

    function toBase64(file) {
        return new Promise(function (resolve, reject) {
            var reader = new FileReader();
            reader.onload  = function () { resolve(reader.result.split(',')[1]); };
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
    }

    async function detectModelFromImage(file) {
        setStatus('<span class="rb-spinner"></span>Reading label…');
        try {
            var b64       = await toBase64(file);
            var mediaType = file.type || 'image/jpeg';

            /* POST to WP admin-ajax — the PHP handler calls Claude server-side */
            var fd = new FormData();
            fd.append('action',     'rb_detect_model');
            fd.append('nonce',      RB_NONCE);
            fd.append('image_b64',  b64);
            fd.append('media_type', mediaType);

            var resp = await fetch(RB_AJAX_URL, { method: 'POST', body: fd });
            var data = await resp.json();

            if (!data.success) {
                setStatus(data.data.message || 'Detection failed. Please type the model number manually.', 'error');
                return;
            }

            var d          = data.data;
            var identType  = d.ident_type  || 'Identifier';
            var identValue = d.ident_value || '';
            var tons       = d.tons        ? parseFloat(d.tons)  : null;
            var btuh       = d.btuh        ? parseInt(d.btuh)    : null;
            var confirmed  = d.model_confirmed || identValue;

            /* Fill model field and switch to manual tab */
            if (modelInput && confirmed && confirmed !== 'null') modelInput.value = confirmed;
            showTab('manual');

            /* Try local lookup first, then use API result */
            var localInfo = tonsFromModel(confirmed || identValue);
            if (localInfo) {
                applyTons(localInfo);
                setStatus('✓ ' + identType + ': <strong>' + (confirmed || identValue) + '</strong> — ' +
                          localInfo.tons + ' Tons (' + (localInfo.btuh / 1000) + ',000 BTUh)', 'success');
                return;
            }

            if (tons) {
                var btuhFinal = btuh || Math.round(tons * 12000);
                applyTons({ tons: tons, btuh: btuhFinal });
                setStatus('✓ ' + identType + ': <strong>' + (confirmed || identValue) + '</strong> — ' +
                          tons + ' Tons (' + (btuhFinal / 1000).toFixed(0) + ',000 BTUh) via web lookup', 'success');
            } else {
                applyTons(null);
                setStatus('✓ ' + identType + ' detected: <strong>' + (confirmed || identValue) + '</strong> — Tons not found. Please select manually.', 'success');
            }

        } catch (err) {
            setStatus('Detection failed. Please type the model number manually.', 'error');
            console.error('Model detection error:', err);
        }
    }

    if (modelImgInput) {
        modelImgInput.addEventListener('change', function () {
            if (this.files && this.files[0]) detectModelFromImage(this.files[0]);
        });
    }

    /* ─── Picture upload file names ─── */
    var fileInput = document.getElementById('rb_pictures');
    var fileLabel = document.getElementById('rb-file-names');
    if (fileInput && fileLabel) {
        fileInput.addEventListener('change', function () {
            var names = Array.from(this.files).map(function (f) { return f.name; });
            fileLabel.textContent = names.join(', ');
        });
    }

    /* ─── Qualify toggle ─── */
    var btnYes      = document.getElementById('rb-btn-yes');
    var btnNo       = document.getElementById('rb-btn-no');
    var qualVal     = document.getElementById('rb-qualify-val');
    var qualifyWrap = document.getElementById('rb-qualify-wrap');
    var qualifyErr  = document.getElementById('rb-qualify-error');

    function clearQualifyError() {
        if (qualifyWrap) qualifyWrap.classList.remove('rb-qualify-group-error');
        if (qualifyErr)  qualifyErr.classList.remove('rb-show');
    }

    if (btnYes && btnNo && qualVal) {
        btnYes.addEventListener('click', function () {
            qualVal.value = 'I Qualify';
            btnYes.classList.add('rb-active');
            btnNo.classList.remove('rb-active');
            clearQualifyError();
        });
        btnNo.addEventListener('click', function () {
            qualVal.value = 'I do not Qualify';
            btnNo.classList.add('rb-active');
            btnYes.classList.remove('rb-active');
            clearQualifyError();
        });
    }

    /* ─── Clear error on input ─── */
    function clearFieldError(inputEl, errId) {
        if (!inputEl) return;
        inputEl.addEventListener('input', function () {
            inputEl.classList.remove('rb-field-error');
            var e = document.getElementById(errId);
            if (e) e.classList.remove('rb-show');
        });
    }
    clearFieldError(document.getElementById('rb_name'),    'err-name');
    clearFieldError(document.getElementById('rb_email'),   'err-email');
    clearFieldError(document.getElementById('rb_phone'),   'err-phone');
    clearFieldError(document.getElementById('rb_address'), 'err-address');
    clearFieldError(document.getElementById('rb_city'),    'err-city');
    clearFieldError(document.getElementById('rb_state'),   'err-state');
    clearFieldError(document.getElementById('rb_zip'),     'err-zip');
    clearFieldError(document.getElementById('rb_model'),   'err-model');

    var tonsSelect = document.getElementById('rb_model_tons');
    if (tonsSelect) {
        tonsSelect.addEventListener('change', function () {
            tonsSelect.classList.remove('rb-field-error', 'rb-auto-filled');
            var e = document.getElementById('err-tons');
            if (e) e.classList.remove('rb-show');
        });
    }

    /* ─── Form validation on submit ─── */
    var rbForm      = document.getElementById('rb-form');
    var errorBanner = document.getElementById('rb-error-banner');

    function showFieldError(inputEl, errId) {
        if (inputEl) inputEl.classList.add('rb-field-error');
        var e = document.getElementById(errId);
        if (e) e.classList.add('rb-show');
    }
    function hideFieldError(inputEl, errId) {
        if (inputEl) inputEl.classList.remove('rb-field-error');
        var e = document.getElementById(errId);
        if (e) e.classList.remove('rb-show');
    }

    if (rbForm) {
        rbForm.addEventListener('submit', function (e) {
            var valid = true;

            /* Name */
            var fName = document.getElementById('rb_name');
            if (!fName || !fName.value.trim()) { showFieldError(fName, 'err-name'); valid = false; }
            else hideFieldError(fName, 'err-name');

            /* Email */
            var fEmail  = document.getElementById('rb_email');
            var emailOk = fEmail && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fEmail.value.trim());
            if (!emailOk) { showFieldError(fEmail, 'err-email'); valid = false; }
            else hideFieldError(fEmail, 'err-email');

            /* Phone */
            var fPhone = document.getElementById('rb_phone');
            if (!fPhone || !fPhone.value.trim()) { showFieldError(fPhone, 'err-phone'); valid = false; }
            else hideFieldError(fPhone, 'err-phone');

            /* Address */
            var fAddr = document.getElementById('rb_address');
            if (!fAddr || !fAddr.value.trim()) { showFieldError(fAddr, 'err-address'); valid = false; }
            else hideFieldError(fAddr, 'err-address');

            /* City */
            var fCity = document.getElementById('rb_city');
            if (!fCity || !fCity.value.trim()) { showFieldError(fCity, 'err-city'); valid = false; }
            else hideFieldError(fCity, 'err-city');

            /* State */
            var fState = document.getElementById('rb_state');
            if (!fState || !fState.value.trim()) { showFieldError(fState, 'err-state'); valid = false; }
            else hideFieldError(fState, 'err-state');

            /* Zip */
            var fZip = document.getElementById('rb_zip');
            if (!fZip || !fZip.value.trim()) { showFieldError(fZip, 'err-zip'); valid = false; }
            else hideFieldError(fZip, 'err-zip');

            /* Model */
            var fModel = document.getElementById('rb_model');
            if (!fModel || !fModel.value.trim()) {
                showFieldError(fModel, 'err-model');
                var imgZone = document.getElementById('rb-model-img-zone');
                if (imgZone) imgZone.classList.add('rb-field-error');
                valid = false;
            } else {
                hideFieldError(fModel, 'err-model');
                var imgZone2 = document.getElementById('rb-model-img-zone');
                if (imgZone2) imgZone2.classList.remove('rb-field-error');
            }

            /* Tons */
            var fTons = document.getElementById('rb_model_tons');
            if (!fTons || !fTons.value) { showFieldError(fTons, 'err-tons'); valid = false; }
            else hideFieldError(fTons, 'err-tons');

            /* Qualify */
            var qualSelected = qualVal && qualVal.value.trim() !== '';
            if (!qualSelected) {
                if (qualifyWrap) qualifyWrap.classList.add('rb-qualify-group-error');
                if (qualifyErr)  qualifyErr.classList.add('rb-show');
                valid = false;
            } else { clearQualifyError(); }

            if (!valid) {
                e.preventDefault();
                if (errorBanner) errorBanner.classList.add('rb-show');
                var firstErr = rbForm.querySelector('.rb-field-error, .rb-qualify-group-error');
                if (firstErr) firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                if (errorBanner) errorBanner.classList.remove('rb-show');
            }
        });
    }

    /* ─── Popup helpers ─── */
    var overlay  = document.getElementById('rb-overlay');
    var closeBtn = document.getElementById('rb-popup-close');

    function openPopup() {
        overlay.classList.add('rb-show');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        if (closeBtn) closeBtn.focus();
    }
    function closePopup() { overlay.classList.remove('rb-show'); }

    if (closeBtn) closeBtn.addEventListener('click', closePopup);
    if (overlay)  overlay.addEventListener('click', function (e) { if (e.target === overlay) closePopup(); });
    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Escape' || e.keyCode === 27) && overlay && overlay.classList.contains('rb-show')) closePopup();
    });

    window.rbShowPopup = openPopup;

    <?php if ($form_sent): ?>
    document.addEventListener('DOMContentLoaded', function () { openPopup(); });
    <?php endif; ?>

})();
</script>

<?php get_footer(); ?>