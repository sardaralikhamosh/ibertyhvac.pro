<?php
/*
 * Template Name: Rebates
 */

get_header();

/* ── Handle form submission ───────────────────────────────────────────── */
$form_sent = false;
if (
    isset($_POST['rebates_nonce']) &&
    wp_verify_nonce($_POST['rebates_nonce'], 'rebates_form_nonce') &&
    isset($_POST['action']) && $_POST['action'] === 'rebates_form_submit'
) {
    $name        = sanitize_text_field($_POST['rebate_name']        ?? '');
    $email       = sanitize_email($_POST['rebate_email']            ?? '');
    $phone       = sanitize_text_field($_POST['rebate_phone']       ?? '');
    $address     = sanitize_text_field($_POST['rebate_address']     ?? '');
    $model       = sanitize_text_field($_POST['rebate_model']       ?? '');
    $description = sanitize_textarea_field($_POST['rebate_description'] ?? '');
    $qualify     = sanitize_text_field($_POST['qualify']            ?? '');
    $issues      = isset($_POST['hvac_issues'])
                   ? array_map('sanitize_text_field', (array)$_POST['hvac_issues'])
                   : [];

    $issues_str  = $issues ? implode("\n  - ", $issues) : 'None selected';
    $admin_email = get_option('admin_email');
    $subject     = 'New Rebate Request – ' . $name;

    $body  = "NEW REBATE FORM SUBMISSION\n";
    $body .= str_repeat('=', 40) . "\n\n";
    $body .= "Name:          {$name}\n";
    $body .= "Email:         {$email}\n";
    $body .= "Phone:         {$phone}\n";
    $body .= "Address:       {$address}\n";
    $body .= "AC Model No.:  {$model}\n\n";
    $body .= "HVAC Issues:\n  - {$issues_str}\n\n";
    $body .= "Description:\n{$description}\n\n";
    $body .= "Eligibility:   {$qualify}\n";

    $headers = [
        'Content-Type: text/plain; charset=UTF-8',
        'From: Liberty HVAC <' . $admin_email . '>',
        'Reply-To: ' . $name . ' <' . $email . '>',
    ];

    /* attachments */
    $attachments = [];
    if (!empty($_FILES['rebate_pictures']['name'][0])) {
        $upload = wp_upload_dir();
        foreach ($_FILES['rebate_pictures']['tmp_name'] as $k => $tmp) {
            if ($_FILES['rebate_pictures']['error'][$k] === UPLOAD_ERR_OK) {
                $fname = sanitize_file_name($_FILES['rebate_pictures']['name'][$k]);
                $dest  = trailingslashit($upload['path']) . $fname;
                if (move_uploaded_file($tmp, $dest)) {
                    $attachments[] = $dest;
                }
            }
        }
    }

    wp_mail($admin_email, $subject, $body, $headers, $attachments);
    $form_sent = true;
}
?>
<!— styles scoped to this template —>
<style>
/* ═══════════════════════════════════════════════
   BASE RESET (scoped)
   ═══════════════════════════════════════════════ */
.rb-wrap *, .rb-wrap *::before, .rb-wrap *::after {
    box-sizing: border-box;
}
.rb-wrap {
    font-family: 'Roboto', sans-serif;
    color: #222;
    line-height: 1.5;
}

/* ═══════════════════════════════════════════════
   HERO BANNER
   ═══════════════════════════════════════════════ */
.rb-hero {
    position: relative;
    background: url('https://libertyhvac.pro/wp-content/uploads/2026/06/slider-banner-scaled.png')
                center top / cover no-repeat;
    padding: 56px 24px 48px;
    text-align: center;
}
.rb-hero::after {
    content: '';
    position: absolute;
    inset: 0;
/*     background: rgba(0,0,0,.54); */
}
.rb-hero__inner {
    position: relative;
    z-index: 2;
    max-width: 700px;
    margin: 0 auto;
}
.rb-hero h1 {
    font-size: 30px;
    font-weight: 900;
    color: #fff;
    line-height: 1.25;
    margin: 0 0 12px;
    letter-spacing: .2px;
}
.rb-hero p {
    font-size: 14px;
    color: rgba(255,255,255,.88);
    font-weight: 400;
    margin: 0;
    line-height: 1.65;
}

/* ═══════════════════════════════════════════════
   FORM WRAPPER
   ═══════════════════════════════════════════════ */
.rb-form-wrap {
    max-width: 600px;
    margin: 0 auto;
    padding: 36px 24px 0;
}

/* ── Field groups ── */
.rb-group {
    margin-bottom: 16px;
}
.rb-label {
    display: block;
    font-size: 13.5px;
    font-weight: 700;
    color: #111;
    margin-bottom: 5px;
}
.rb-input,
.rb-textarea {
    display: block;
    width: 100%;
    padding: 9px 11px;
    background: #e4e4e4;
    border: none;
    border-radius: 0;
    font-size: 13.5px;
    font-family: inherit;
    color: #333;
    outline: none;
    appearance: none;
    -webkit-appearance: none;
}
.rb-input::placeholder,
.rb-textarea::placeholder {
    color: #aaa;
    font-size: 13px;
}
.rb-textarea {
    height: 112px;
    resize: vertical;
}

/* ── Two-col row ── */
.rb-row-2 {
    display: flex;
    gap: 14px;
}
.rb-row-2 .rb-group {
    flex: 1;
    min-width: 0;
}

/* ── Checkboxes ── */
.rb-cb-heading {
    font-size: 14px;
    font-weight: 700;
    color: #111;
    margin-bottom: 10px;
    display: block;
}
.rb-cb-item {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 9px;
}
.rb-cb-item input[type="checkbox"] {
    width: 17px;
    height: 17px;
    border: 1.5px solid #bbb;
    border-radius: 2px;
    background: #e8e8e8;
    appearance: none;
    -webkit-appearance: none;
    cursor: pointer;
    flex-shrink: 0;
    position: relative;
    accent-color: #2d358e;
}
    .rb-cb-item input[type="checkbox"]{
         border: 3.5px solid #fff;
    }
.rb-cb-item input[type="checkbox"]:checked {
    background: #2d358e;
    border-color: #2d358e;
}
.rb-cb-item input[type="checkbox"]:checked::after {
    content: '';
    position: absolute;
    left: 3px; top: 0px;
    width: 5px; height: 9px;
    border: 3.5px solid #fff;
    border-top: none;
    border-left: none;
    transform: rotate(45deg);
}
.rb-cb-item span {
    font-size: 13.5px;
    color: #333;
}

/* ── Upload zone ── */
.rb-upload-label {
    display: block;
    font-size: 13.5px;
    font-weight: 700;
    color: #111;
    margin-bottom: 6px;
}
.rb-upload-zone {
    position: relative;
    background: #efefef;
    border: 1.5px dashed #c0c0c0;
    padding: 36px 20px 30px;
    text-align: center;
    cursor: pointer;
    /* bottom of the zone sits behind the blue band */
    margin-bottom: 0;
}
.rb-upload-zone input[type="file"] {
    position: absolute;
    inset: 0;
    opacity: 0;
    cursor: pointer;
    width: 100%;
    height: 100%;
}
.rb-upload-zone .rb-cloud-icon {
    width: 52px;
    height: 52px;
    display: block;
    margin: 0 auto 10px;
}
.rb-upload-zone .rb-upload-text {
    font-size: 14px;
    font-weight: 600;
    color: #888;
    margin: 0 0 3px;
}
.rb-upload-zone .rb-upload-sub {
    font-size: 12px;
    color: #aaa;
    margin: 0;
}
.rb-file-names {
    font-size: 12px;
    color: #555;
    margin-top: 6px;
    word-break: break-all;
}

/* ═══════════════════════════════════════════════
   BLUE BAND  (cuts into the upload box)
   ═══════════════════════════════════════════════ */
.rb-blue-band {
    background: #2d358e;
    /* 48px tall, pulling up to overlap the upload zone bottom */
    height: 48px;
    margin-top: -45px;
    /* extend full width */
    width: 100%;
}

/* ═══════════════════════════════════════════════
   ELIGIBILITY SECTION
   ═══════════════════════════════════════════════ */
.rb-eligibility {
    background: #2d358e;
    /* tight padding — the blue band above already gives top space */
    padding: 8px 24px 36px;
    text-align: center;
}
.rb-eligibility h2 {
    font-size: 28px;
    font-weight: 900;
    color: #fff;
    margin: 0 0 6px;
    letter-spacing: .2px;
}
.rb-eligibility p {
    font-size: 14px;
    color: rgba(255,255,255,.80);
    margin: 0;
    font-weight: 400;
}

/* ═══════════════════════════════════════════════
   INCOME TABLE
   ═══════════════════════════════════════════════ */
.rb-table-outer {
    max-width: 600px;
    margin: 0 auto;
    padding: 30px 24px 0;
}
.rb-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}
.rb-table thead th {
    padding: 13px 16px;
    font-size: 14.5px;
    font-weight: 700;
    color: #fff;
    text-align: center;
    font-family: inherit;
}
.rb-table thead th:first-child {
    background: #2d358e;
    width: 36%;
}
.rb-table thead th:last-child {
    background: #eb2127;
    width: 64%;
}
.rb-table tbody td {
    padding: 13px 16px;
    font-size: 16px;
    font-weight: 700;
    text-align: center;
    color: #222;
    font-family: inherit;
}
/* Alternating row colors — left cell slightly darker blue-gray */
.rb-table tbody tr:nth-child(odd)  td:first-child { background: #c8d3df; }
.rb-table tbody tr:nth-child(even) td:first-child { background: #d6dfe9; }
.rb-table tbody tr:nth-child(odd)  td:last-child  { background: #d6dfe9; }
.rb-table tbody tr:nth-child(even) td:last-child  { background: #e0e6ee; }

/* ═══════════════════════════════════════════════
   QUALIFY BUTTONS
   ═══════════════════════════════════════════════ */
.rb-qualify-wrap {
    max-width: 600px;
    margin: 22px auto 0;
    padding: 0 24px;
    display: flex;
    gap: 0;
}
.rb-qualify-btn {
    flex: 1;
    padding: 12px 10px;
    font-size: 14px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    background: #fff;
    border-radius: 0;
    transition: background .25s, color .25s;
    text-align: center;
    letter-spacing: .2px;
}
/* "I Quality" — red outline */
.rb-qualify-btn--yes {
    border: 2px solid #eb2127;
    color: #eb2127;
}
.rb-qualify-btn--yes.rb-active,
.rb-qualify-btn--yes:hover {
    background: #eb2127;
    color: #fff;
}
/* "I do not Quality" — gray outline */
.rb-qualify-btn--no {
    border: 2px solid #ccc;
    border-left: none;
    color: #555;
}
.rb-qualify-btn--no.rb-active,
.rb-qualify-btn--no:hover {
    background: #ccc;
    color: #333;
}

/* ═══════════════════════════════════════════════
   SUBMIT BUTTON
   ═══════════════════════════════════════════════ */
.rb-submit-wrap {
    max-width: 600px;
    margin: 22px auto 44px;
    padding: 0 24px;
    text-align: center;
}
.rb-submit-btn {
    display: inline-block;
    background: #eb2127;
    color: #fff;
    border: none;
    padding: 13px 0;
    width: 220px;
    font-size: 13.5px;
    font-weight: 700;
    font-family: inherit;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    cursor: pointer;
    border-radius: 0;
    transition: background .25s;
}
.rb-submit-btn:hover { background: #c41a1f; }

/* ═══════════════════════════════════════════════
   NJ NATURAL GAS SECTION
   ═══════════════════════════════════════════════ */
.rb-njgas {
    background: #2d358e;
    padding: 38px 24px 42px;
    text-align: center;
}
.rb-njgas h3 {
    font-size: 24px;
    font-weight: 700;
    color: #fff;
    margin: 0 0 5px;
}
.rb-njgas p {
    font-size: 14px;
    color: rgba(255,255,255,.78);
    margin: 0 0 22px;
    font-weight: 400;
}
.rb-njgas-btn {
    display: inline-block;
    background: #eb2127;
    color: #fff;
    padding: 13px 32px;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 1.2px;
    text-decoration: none;
    text-transform: uppercase;
    font-family: inherit;
    border-radius: 0;
    transition: background .25s;
}
.rb-njgas-btn:hover {
    background: #c41a1f;
    color: #fff;
    text-decoration: none;
}

/* ═══════════════════════════════════════════════
   SUCCESS POPUP
   ═══════════════════════════════════════════════ */
.rb-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.6);
    z-index: 999999;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.rb-overlay.rb-show { display: flex; }
.rb-popup {
    background: #fff;
    max-width: 440px;
    width: 100%;
    padding: 46px 36px 40px;
    text-align: center;
    border-top: 6px solid #2d358e;
    animation: rbPop .3s ease;
    position: relative;
}
@keyframes rbPop {
    from { transform: scale(.84); opacity: 0; }
    to   { transform: scale(1);   opacity: 1; }
}
.rb-popup__icon {
    width: 60px; height: 60px;
    background: #2d358e;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 18px;
}
.rb-popup__icon svg {
    width: 28px; height: 28px;
    stroke: #fff;
    stroke-width: 3;
    stroke-linecap: round;
    stroke-linejoin: round;
    fill: none;
}
.rb-popup h3 {
    font-size: 21px;
    font-weight: 900;
    color: #2d358e;
    margin: 0 0 10px;
}
.rb-popup p {
    font-size: 14.5px;
    color: #555;
    line-height: 1.65;
    margin: 0 0 24px;
}
.rb-popup__close {
    background: #eb2127;
    color: #fff;
    border: none;
    padding: 12px 38px;
    font-size: 13.5px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
    cursor: pointer;
    font-family: inherit;
    border-radius: 0;
    transition: background .25s;
}
.rb-popup__close:hover { background: #c41a1f; }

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
    .rb-table-outer { padding: 22px 16px 0; }
    .rb-qualify-wrap { padding: 0 16px; flex-direction: column; gap: 10px; }
    .rb-qualify-btn--no { border-left: 2px solid #ccc; }
    .rb-submit-wrap { padding: 0 16px; }
    .rb-submit-btn { width: 100%; }
    .rb-table thead th { font-size: 13px; padding: 11px 10px; }
    .rb-table tbody td { font-size: 14px; padding: 11px 10px; border: 2px solid #fff;}
    .rb-njgas h3 { font-size: 20px; }
    .rb-popup { padding: 36px 22px 30px; }
}
@media (max-width: 380px) {
    .rb-hero h1 { font-size: 18px; }
    .rb-njgas-btn { padding: 12px 20px; font-size: 12px; }
    .rb-hero__inner {
        min-height: 300px;
        display: grid;
    justify-content: center;
        align-content: end;
    }
}

@media screen and (min-width:400px){
        .rb-hero__inner {
    min-height: 450px;
    position: relative;
    display: grid;
    justify-content: center;
    align-content: center;
}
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
        <input type="hidden" name="action" value="rebates_form_submit">
        <input type="hidden" name="qualify" id="rb-qualify-val" value="">

        <div class="rb-form-wrap">

            <!-- Name -->
            <div class="rb-group">
                <label class="rb-label" for="rb_name">Name* (as it appears on utility bills)</label>
                <input class="rb-input" type="text" id="rb_name" name="rebate_name" required>
            </div>

            <!-- Email + Phone -->
            <div class="rb-row-2">
                <div class="rb-group">
                    <label class="rb-label" for="rb_email">Email*</label>
                    <input class="rb-input" type="email" id="rb_email" name="rebate_email" required>
                </div>
                <div class="rb-group">
                    <label class="rb-label" for="rb_phone">Phone*</label>
                    <input class="rb-input" type="tel" id="rb_phone" name="rebate_phone" required>
                </div>
            </div>

            <!-- Address -->
            <div class="rb-group">
                <label class="rb-label" for="rb_address">Address*</label>
                <input class="rb-input" type="text" id="rb_address" name="rebate_address" required>
            </div>

            <!-- AC Model -->
            <div class="rb-group">
                <label class="rb-label" for="rb_model">AC outside unit model number*</label>
                <input class="rb-input" type="text" id="rb_model" name="rebate_model" required>
            </div>

            <!-- Checkboxes -->
            <div class="rb-group">
                <span class="rb-cb-heading">Tell us about your Heat and AC issues:</span>
                <div class="rb-cb-item">
                    <input type="checkbox" id="iss1" name="hvac_issues[]" value="Unit is just old and its time to replace">
                    <span>Unit is just old and its time to replace:</span>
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

            <!-- Upload -->
            <div class="rb-group">
                <label class="rb-upload-label">Upload Picture(s)</label>
                <div class="rb-upload-zone" id="rb-dropzone">
                    <input type="file" id="rb_pictures" name="rebate_pictures[]"
                           multiple accept="image/*" aria-label="Upload pictures">
                    <!-- Cloud upload icon -->
                    <svg class="rb-cloud-icon" viewBox="0 0 64 64"
                         xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <path d="M46 30c0-7.18-5.82-13-13-13a13 13 0 0 0-12.74 10.56C16.53 28.14 12 32.35 12 37.5
                                 12 43.3 16.7 48 22.5 48H46a9 9 0 0 0 0-18z" fill="#c8c8c8"/>
                        <line x1="32" y1="55" x2="32" y2="38"
                              stroke="#b0b0b0" stroke-width="3" stroke-linecap="round"/>
                        <polyline points="25,45 32,38 39,45" fill="none"
                                  stroke="#b0b0b0" stroke-width="3"
                                  stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <p class="rb-upload-text">Drag and drop or click here</p>
                    <p class="rb-upload-sub">to upload your image (max 2mb)</p>
                    <div class="rb-file-names" id="rb-file-names"></div>
                </div>
            </div>

        </div><!-- /.rb-form-wrap -->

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
        <div class="rb-qualify-wrap">
            <button type="button" class="rb-qualify-btn rb-qualify-btn--yes"
                    id="rb-btn-yes">I Quality</button>
            <button type="button" class="rb-qualify-btn rb-qualify-btn--no"
                    id="rb-btn-no">I do not Quality</button>
        </div>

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
<div class="rb-overlay" id="rb-overlay" role="dialog" aria-modal="true"
     aria-labelledby="rb-popup-title">
    <div class="rb-popup">
        <div class="rb-popup__icon">
            <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
        </div>
        <h3 id="rb-popup-title">Thank You!</h3>
        <p>Your request has been submitted successfully.<br>
           We'll be in touch shortly with your quote.</p>
        <button class="rb-popup__close" id="rb-popup-close">OK, GOT IT</button>
    </div>
</div>

<!-- ── JAVASCRIPT ─────────────────────────── -->
<script>
(function () {
    'use strict';

    /* ── File upload names ── */
    var fileInput = document.getElementById('rb_pictures');
    var fileLabel = document.getElementById('rb-file-names');
    if (fileInput && fileLabel) {
        fileInput.addEventListener('change', function () {
            var names = Array.from(this.files).map(function (f) { return f.name; });
            fileLabel.textContent = names.join(', ');
        });
    }

    /* ── Qualify toggle ── */
    var btnYes   = document.getElementById('rb-btn-yes');
    var btnNo    = document.getElementById('rb-btn-no');
    var qualVal  = document.getElementById('rb-qualify-val');

    if (btnYes && btnNo && qualVal) {
        btnYes.addEventListener('click', function () {
            qualVal.value = 'I Qualify';
            btnYes.classList.add('rb-active');
            btnNo.classList.remove('rb-active');
        });
        btnNo.addEventListener('click', function () {
            qualVal.value = 'I do not Qualify';
            btnNo.classList.add('rb-active');
            btnYes.classList.remove('rb-active');
        });
    }

    /* ── Popup helpers ── */
    var overlay   = document.getElementById('rb-overlay');
    var closeBtn  = document.getElementById('rb-popup-close');

    function openPopup() {
        overlay.classList.add('rb-show');
        window.scrollTo({ top: 0, behavior: 'smooth' });
        if (closeBtn) closeBtn.focus();
    }
    function closePopup() {
        overlay.classList.remove('rb-show');
    }

    if (closeBtn) closeBtn.addEventListener('click', closePopup);
    if (overlay)  overlay.addEventListener('click', function (e) {
        if (e.target === overlay) closePopup();
    });

    /* Close on Escape key */
    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Escape' || e.keyCode === 27) &&
            overlay && overlay.classList.contains('rb-show')) {
            closePopup();
        }
    });

    /* Expose to PHP-injected inline script */
    window.rbShowPopup = openPopup;

    <?php if ($form_sent): ?>
    /* Form was submitted server-side — show popup on page load */
    document.addEventListener('DOMContentLoaded', function () {
        openPopup();
    });
    <?php endif; ?>

})();
</script>

<?php get_footer(); ?>
