<?php
/**
 * Fills a local test shop with articles, pages and products. Runs once from a Playground
 * blueprint, which defines AGWP_DEV_SHOP to pick the shop. Test data only: the shops,
 * towns, addresses and emails are made up.
 */

$shop_id = defined( 'AGWP_DEV_SHOP' ) ? AGWP_DEV_SHOP : 'harbor';

$shops = array(
	'harbor'     => array(
		'name'     => 'Harbor Goods',
		'tagline'  => 'Small-batch home goods and guides',
		'city'     => 'Varna',
		'address'  => '12 Quay Street',
		'posts'    => array(
			array( 'How to care for linen towels', "Wash linen towels at 40 degrees with a mild detergent. Skip fabric softener: it coats the fibres and makes them less absorbent.\n\nDry them on a line or on low heat. Linen gets softer after about ten washes." ),
			array( 'Choosing a ceramic mug that keeps coffee warm', "Thick stoneware walls hold heat longer than thin porcelain. A mug of about 350 ml with a narrow top keeps coffee warm for roughly 20 minutes.\n\nWarm the mug with hot water first." ),
			array( 'Getting started with beeswax wraps', "Beeswax wraps replace cling film for bread, cheese and half a lemon. Do not use them for raw meat.\n\nClean them in cool water with a little soap. They last about a year; then they can go in the compost." ),
		),
		'about'    => 'Harbor Goods is a two-person shop in Varna. We make and pick small-batch home goods: linen, ceramics and beeswax wraps.',
		'shipping' => "We ship within the EU in 2 to 4 working days. Shipping is free over 50 dollars, otherwise 6 dollars.\n\nYou can return unused items within 30 days. Write to us first; we do not take returns of opened beeswax wraps.",
		'contact'  => 'Write to hello@harborgoods.test or visit the shop at 12 Quay Street, Varna, Tuesday to Saturday, 10:00 to 18:00.',
		'products' => array(
			array( 'Linen hand towel, natural', '18.00', '', 25, 'Stonewashed linen, 50 x 70 cm.' ),
			array( 'Linen bath towel, sage', '42.00', '36.00', 8, 'Stonewashed linen, 70 x 140 cm.' ),
			array( 'Stoneware mug, 350 ml', '24.00', '', 12, 'Hand-thrown stoneware with a matte glaze.' ),
			array( 'Beeswax wraps, set of 3', '16.00', '', 40, 'Small, medium and large. Organic cotton and beeswax.' ),
			array( 'Linen napkins, set of 4', '28.00', '', 0, 'Stonewashed linen, 45 x 45 cm.' ),
		),
	),
	'linen-clay' => array(
		'name'     => 'Linen and Clay',
		'tagline'  => 'Linen and pottery from our Plovdiv studio',
		'city'     => 'Plovdiv',
		'address'  => '4 Potters Lane',
		'posts'    => array(
			array( 'Why we wash every towel before it ships', "Every towel goes through one wash in our studio before it ships. It takes out the stiffness, so it dries you from the first use.\n\nWash it again at home at 30 to 40 degrees." ),
			array( 'Is speckled stoneware safe in the dishwasher?', "Yes. Our speckled glaze is fired at 1240 degrees and is safe in the dishwasher and the microwave. Hand washing keeps the matte finish longer." ),
		),
		'about'    => 'Linen and Clay is a small studio in Plovdiv. We weave linen and throw pottery, and sell what we make.',
		'shipping' => "We ship within the EU in 3 to 5 working days. Shipping is 5 dollars, free over 40 dollars.\n\nReturns are accepted within 14 days if the item is unused.",
		'contact'  => 'Write to studio@linenandclay.test. The studio at 4 Potters Lane, Plovdiv, is open on Saturdays, 10:00 to 15:00.',
		'products' => array(
			array( 'Linen hand towel, oat', '15.00', '', 6, 'Washed linen, 45 x 65 cm.' ),
			array( 'Linen tea towel, striped', '12.00', '', 20, 'Washed linen, 50 x 70 cm.' ),
			array( 'Speckled stoneware mug, 300 ml', '21.00', '', 9, 'Wheel-thrown, dishwasher safe.' ),
			array( 'Stoneware bowl, 15 cm', '19.00', '', 14, 'Wheel-thrown, speckled glaze.' ),
			array( 'Linen napkins, set of 4', '25.00', '', 5, 'Washed linen, 40 x 40 cm.' ),
		),
	),
	'north-loom' => array(
		'name'     => 'North Loom',
		'tagline'  => 'Woven textiles for slow homes',
		'city'     => 'Sofia',
		'address'  => '27 Vitosha Boulevard',
		'posts'    => array(
			array( 'Waffle linen or flat linen towels?', "Waffle linen dries faster and feels lighter. Flat linen is thinner and packs smaller, so it is good for travel.\n\nBoth get softer with every wash." ),
		),
		'about'    => 'North Loom is a textile shop in Sofia. We work with three weaving mills in Bulgaria and Lithuania.',
		'shipping' => "We ship worldwide. EU orders arrive in 1 to 3 working days and shipping is 7 dollars, free over 60 dollars.\n\nYou can return any item within 60 days, also opened.",
		'contact'  => 'Write to hello@northloom.test. The shop at 27 Vitosha Boulevard, Sofia, is open every day, 10:00 to 20:00.',
		'products' => array(
			array( 'Waffle linen hand towel', '22.00', '19.00', 30, 'Waffle-weave linen, 50 x 70 cm.' ),
			array( 'Linen bath towel, white', '39.00', '', 12, 'Flat linen, 70 x 140 cm.' ),
			array( 'Linen napkins, set of 6', '33.00', '', 18, 'Flat linen, 45 x 45 cm.' ),
			array( 'Wool throw, grey', '89.00', '', 4, 'Lambswool, 130 x 180 cm.' ),
			array( 'Beeswax wraps, set of 5', '24.00', '', 0, 'Five sizes. Organic cotton and beeswax.' ),
		),
	),
);

$shop = $shops[ $shop_id ];

update_option( 'blogname', $shop['name'] );
update_option( 'blogdescription', $shop['tagline'] );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_currency', 'USD' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_address', $shop['address'] );
update_option( 'woocommerce_store_city', $shop['city'] );

if ( class_exists( 'WC_Install' ) ) {
	WC_Install::create_pages();
}

foreach ( $shop['posts'] as $post ) {
	wp_insert_post( array( 'post_title' => $post[0], 'post_content' => $post[1], 'post_status' => 'publish', 'post_type' => 'post' ) );
}

$pages = array(
	array( 'About us', $shop['about'] ),
	array( 'Shipping and returns', $shop['shipping'] ),
	array( 'Contact', $shop['contact'] ),
);
foreach ( $pages as $page ) {
	wp_insert_post( array( 'post_title' => $page[0], 'post_content' => $page[1], 'post_status' => 'publish', 'post_type' => 'page' ) );
}

if ( class_exists( 'WC_Product_Simple' ) ) {
	foreach ( $shop['products'] as $p ) {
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
