<?php
/**
 * Fills a local test shop from a Playground blueprint, which defines AGWP_DEV_SHOP to pick
 * the shop. Uses the same data and code as the Agentic WP Demo Shop plugin.
 */

require_once '/wordpress/wp-content/plugins/agwp-demo-shop/agwp-demo-shop.php';

$shop_id = defined( 'AGWP_DEV_SHOP' ) ? AGWP_DEV_SHOP : 'harbor';
$shops   = AGWP_Demo_Shop::shops();

update_option( 'permalink_structure', '/%postname%/' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_coming_soon', 'no' );

AGWP_Demo_Shop::seed( $shops[ $shop_id ], true, $shop_id );

flush_rewrite_rules();
