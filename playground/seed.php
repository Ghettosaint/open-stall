<?php
/**
 * Fills the one-click demo with the Harbor Goods content. playground/blueprint.json runs
 * it once, after the plugins and the theme are in place.
 */

require_once '/wordpress/wp-load.php';
require_once WP_PLUGIN_DIR . '/agwp-demo-shop/agwp-demo-shop.php';

update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_coming_soon', 'no' );
delete_transient( '_wc_activation_redirect' );

$shops = AGWP_Demo_Shop::shops();
AGWP_Demo_Shop::seed( $shops['harbor'], true, 'harbor' );

flush_rewrite_rules();
