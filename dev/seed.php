<?php
/**
 * Fills the local test site with a few articles, pages and products. Runs once from the
 * Playground blueprint. Test data only.
 */

update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_address', '12 Quay Street' );
update_option( 'woocommerce_store_city', 'Varna' );

if ( class_exists( 'WC_Install' ) ) {
	WC_Install::create_pages();
}

$posts = array(
	array( 'How to care for linen towels', "Wash linen towels at 40 degrees with a mild detergent. Skip fabric softener: it coats the fibres and makes them less absorbent.\n\nDry them on a line or on low heat. Linen gets softer after about ten washes." ),
	array( 'Choosing a ceramic mug that keeps coffee warm', "Thick stoneware walls hold heat longer than thin porcelain. A mug of about 350 ml with a narrow top keeps coffee warm for roughly 20 minutes.\n\nWarm the mug with hot water first." ),
	array( 'Getting started with beeswax wraps', "Beeswax wraps replace cling film for bread, cheese and half a lemon. Do not use them for raw meat.\n\nClean them in cool water with a little soap. They last about a year; then they can go in the compost." ),
);
foreach ( $posts as $post ) {
	wp_insert_post( array( 'post_title' => $post[0], 'post_content' => $post[1], 'post_status' => 'publish', 'post_type' => 'post' ) );
}

$pages = array(
	array( 'About us', "Harbor Goods is a two-person shop in Varna. We make and pick small-batch home goods: linen, ceramics and beeswax wraps." ),
	array( 'Shipping and returns', "We ship within the EU in 2 to 4 working days. Shipping is free over 50 dollars, otherwise 6 dollars.\n\nYou can return unused items within 30 days. Write to us first; we do not take returns of opened beeswax wraps." ),
	array( 'Contact', "Write to hello@harborgoods.test or visit the shop at 12 Quay Street, Varna, Tuesday to Saturday, 10:00 to 18:00." ),
);
foreach ( $pages as $page ) {
	wp_insert_post( array( 'post_title' => $page[0], 'post_content' => $page[1], 'post_status' => 'publish', 'post_type' => 'page' ) );
}

if ( class_exists( 'WC_Product_Simple' ) ) {
	$products = array(
		array( 'Linen hand towel, natural', '18.00', '', 25, 'Stonewashed linen, 50 x 70 cm.' ),
		array( 'Linen bath towel, sage', '42.00', '36.00', 8, 'Stonewashed linen, 70 x 140 cm.' ),
		array( 'Stoneware mug, 350 ml', '24.00', '', 12, 'Hand-thrown stoneware with a matte glaze.' ),
		array( 'Beeswax wraps, set of 3', '16.00', '', 40, 'Small, medium and large. Organic cotton and beeswax.' ),
		array( 'Linen napkins, set of 4', '28.00', '', 0, 'Stonewashed linen, 45 x 45 cm.' ),
	);
	foreach ( $products as $p ) {
		$product = new WC_Product_Simple();
		$product->set_name( $p[0] );
		$product->set_regular_price( $p[1] );
		if ( '' !== $p[2] ) {
			$product->set_sale_price( $p[2] );
		}
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $p[3] );
		$product->set_short_description( $p[4] );
		$product->set_status( 'publish' );
		$product->save();
	}
}

flush_rewrite_rules();
