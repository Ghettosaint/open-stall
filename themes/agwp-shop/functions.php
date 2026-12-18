<?php
/**
 * Open Stall Shop: the base theme of the demo shops.
 *
 * It keeps pages light (award sites read the HTML and time the load), adds the head tags
 * award checks look for, and prints the demo notice. Each shop's child theme brings its
 * colors, fonts and home page.
 *
 * @package AgwpShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Theme supports.
 */
function agwp_shop_setup() {
	// Product photos in the grids are 4:5 and sharp on large screens.
	add_theme_support(
		'woocommerce',
		array(
			'thumbnail_image_width' => 640,
			'single_image_width'    => 1000,
		)
	);
	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'responsive-embeds' );
	add_editor_style( 'assets/base.css' );
}
add_action( 'after_setup_theme', 'agwp_shop_setup' );

/**
 * The base stylesheet: a few rules theme.json cannot say.
 */
function agwp_shop_styles() {
	$theme = wp_get_theme( get_template() );
	wp_enqueue_style( 'agwp-shop', get_template_directory_uri() . '/assets/base.css', array(), $theme->get( 'Version' ) );
	// The shop's own rules, from the child theme.
	if ( is_child_theme() && file_exists( get_stylesheet_directory() . '/assets/theme.css' ) ) {
		wp_enqueue_style( 'agwp-shop-child', get_stylesheet_directory_uri() . '/assets/theme.css', array( 'agwp-shop' ), wp_get_theme()->get( 'Version' ) );
	}
}
add_action( 'wp_enqueue_scripts', 'agwp_shop_styles' );

/**
 * Remove the emoji script and styles. Its loader kept "network idle" from coming on the
 * HAEMUS site, so a design award could not take its screenshot.
 */
function agwp_shop_no_emoji() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	add_filter( 'emoji_svg_url', '__return_false' );
}
add_action( 'init', 'agwp_shop_no_emoji' );

/**
 * Head tags award checks look for: the color scheme the design is made for.
 */
function agwp_shop_head() {
	echo '<meta name="color-scheme" content="light">' . "\n";
	echo '<meta name="theme-color" content="' . esc_attr( agwp_shop_color( 'base' ) ) . '">' . "\n";
}
add_action( 'wp_head', 'agwp_shop_head', 1 );

/**
 * Preload the home page's large image, so it paints first.
 */
function agwp_shop_preload_hero() {
	if ( ! is_front_page() ) {
		return;
	}
	$hero = get_stylesheet_directory() . '/assets/images/hero.webp';
	if ( file_exists( $hero ) ) {
		$srcset = agwp_shop_hero_srcset();
		echo '<link rel="preload" as="image" href="' . esc_url( agwp_shop_asset( 'images/hero.webp' ) ) . '"' . ( $srcset ? ' imagesrcset="' . esc_attr( $srcset ) . '" imagesizes="100vw"' : '' ) . ' fetchpriority="high">' . "\n";
	}
}
add_action( 'wp_head', 'agwp_shop_preload_hero', 2 );

/**
 * The hero's srcset: a 960 px copy for phones and the full 1920 px one.
 *
 * @return string The srcset, or "" when the small copy is missing.
 */
function agwp_shop_hero_srcset() {
	if ( ! file_exists( get_stylesheet_directory() . '/assets/images/hero-960.webp' ) ) {
		return '';
	}
	return agwp_shop_asset( 'images/hero-960.webp' ) . ' 960w, ' . agwp_shop_asset( 'images/hero.webp' ) . ' 1920w';
}

/**
 * A meta description for search results and link previews, unless an SEO plugin writes
 * one: the tagline on the home page, the short description on a product, the excerpt
 * elsewhere.
 */
function agwp_shop_meta_description() {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return;
	}
	$text = '';
	if ( is_front_page() || is_home() ) {
		$text = get_bloginfo( 'name' ) . ': ' . get_bloginfo( 'description' ) . '.';
	} elseif ( function_exists( 'is_product' ) && is_product() ) {
		$product = wc_get_product( get_queried_object_id() );
		$text    = $product ? $product->get_short_description() : '';
	} elseif ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) {
		/* translators: %s: site name */
		$text = sprintf( __( 'All products from %s.', 'agwp-shop' ), get_bloginfo( 'name' ) ) . ' ' . get_bloginfo( 'description' ) . '.';
	} elseif ( is_singular() ) {
		$text = get_the_excerpt( get_queried_object_id() );
	}
	$text = trim( wp_strip_all_tags( $text ) );
	if ( '' !== $text ) {
		echo '<meta name="description" content="' . esc_attr( wp_html_excerpt( $text, 160, '…' ) ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'agwp_shop_meta_description', 1 );

/**
 * Say "Sold out" on the button of a product that cannot be bought now, instead of the
 * generic "Read more", which search checks flag as unclear link text.
 *
 * @param string     $text    The button text.
 * @param WC_Product $product The product.
 * @return string The text.
 */
function agwp_shop_sold_out_text( $text, $product ) {
	if ( $product && ! $product->is_in_stock() ) {
		return __( 'Sold out', 'agwp-shop' );
	}
	return $text;
}
add_filter( 'woocommerce_product_add_to_cart_text', 'agwp_shop_sold_out_text', 10, 2 );

/**
 * Read a color from the theme's palette, the child's over the parent's.
 *
 * @param string $slug The palette slug.
 * @return string The color, or "#ffffff".
 */
function agwp_shop_color( $slug ) {
	$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
	foreach ( (array) $palette as $color ) {
		if ( isset( $color['slug'], $color['color'] ) && $slug === $color['slug'] ) {
			return $color['color'];
		}
	}
	return '#ffffff';
}

/**
 * The URL of a file in the child theme's assets folder, for patterns.
 *
 * @param string $path The path inside assets/.
 * @return string The URL.
 */
function agwp_shop_asset( $path ) {
	return get_stylesheet_directory_uri() . '/assets/' . ltrim( $path, '/' );
}

/**
 * The demo notice, also as the [agwp_demo_notice] shortcode for the footer. It keeps AI
 * search tools from taking the made-up prices as facts about the domain's owner.
 *
 * @return string The notice.
 */
function agwp_shop_demo_notice() {
	/* translators: %s: site name */
	$text = sprintf( __( '%s is a demo shop for Open Stall, an open agentic web project. The products and prices are made up, and nothing is sold or shipped.', 'agwp-shop' ), get_bloginfo( 'name' ) );
	return '<p class="agwp-demo-notice">' . esc_html( $text ) . '</p>';
}
add_shortcode( 'agwp_demo_notice', 'agwp_shop_demo_notice' );

/**
 * Register the pattern category the child themes use.
 */
function agwp_shop_patterns() {
	register_block_pattern_category( 'agwp-shop', array( 'label' => __( 'Shop', 'agwp-shop' ) ) );
}
add_action( 'init', 'agwp_shop_patterns' );

/**
 * Crop the grid photos to 4:5 instead of WooCommerce's square default.
 *
 * @param array $size The size: width, height and crop.
 * @return array The size.
 */
function agwp_shop_thumbnail_size( $size ) {
	$size['width']  = 640;
	$size['height'] = 800;
	$size['crop']   = 1;
	return $size;
}
add_filter( 'woocommerce_get_image_size_thumbnail', 'agwp_shop_thumbnail_size' );

/**
 * Keep WooCommerce from adding its Mini-Cart after the header menu. Its hidden drawer
 * holds a focusable button inside aria-hidden, which accessibility checks flag; the
 * header has a plain Cart link instead.
 *
 * @param string[] $hooked The block types to insert.
 * @return string[] The block types.
 */
function agwp_shop_no_mini_cart( $hooked ) {
	return array_values( array_diff( (array) $hooked, array( 'woocommerce/mini-cart' ) ) );
}
add_filter( 'hooked_block_types', 'agwp_shop_no_mini_cart', 20 );

/**
 * Keep one account icon. WooCommerce adds one after every menu in the header, and the
 * Cart link is a menu of its own (the one that never folds into the mobile menu).
 *
 * @param array|null $block    The account block to insert, or null for none.
 * @param string     $type     Its block type.
 * @param string     $position Where it goes, such as "after".
 * @param array      $anchor   The block it goes next to.
 * @return array|null The block, or null after the Cart link.
 */
function agwp_shop_one_account_icon( $block, $type, $position, $anchor ) {
	$overlay = isset( $anchor['attrs']['overlayMenu'] ) ? $anchor['attrs']['overlayMenu'] : '';
	return 'never' === $overlay ? null : $block;
}
add_filter( 'hooked_block_woocommerce/customer-account', 'agwp_shop_one_account_icon', 20, 4 );
