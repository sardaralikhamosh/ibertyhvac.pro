<header id="masthead" class="site-header">
    <div class="header-container">
        <!-- Logo -->
        <div class="header-logo">
            <?php if ( has_custom_logo() ) : ?>
                <?php the_custom_logo(); ?>
            <?php else : ?>
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a>
            <?php endif; ?>
        </div>

        <!-- Navigation (desktop) -->
        <nav class="header-nav" id="main-nav">
            <?php
            wp_nav_menu( array(
                'theme_location' => 'primary', // Change to your menu location slug (e.g., 'menu-1')
                'menu_class'     => 'menu',
                'container'      => false,
                'fallback_cb'    => false,
            ) );
            ?>
        </nav>

        <!-- Button (you can make this dynamic via a custom field or static) -->
        <div class="header-button">
            <a href="<?php echo esc_url( get_permalink( get_page_by_path( 'rebates' ) ) ); ?>" class="btn-rebates">Rebates</a>
        </div>

        <!-- Mobile Hamburger (left side) -->
        <button class="hamburger" id="hamburger" aria-label="Toggle menu">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>
</header>