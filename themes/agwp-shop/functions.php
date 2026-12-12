<?php
/**
 * Agentic WP Shop: the base theme of the demo shops.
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
		echo '<link rel="preload" as="image" href="' . esc_url( get_stylesheet_directory_uri() . '/assets/images/hero.webp' ) . '" fetchpriority="high">' . "\n";
	}
}
add_action( 'wp_head', 'agwp_shop_preload_hero', 2 );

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
	$text = sprintf( __( '%s is a demo shop for Agentic WP, an open agentic web project. The products and prices are made up, and nothing is sold or shipped.', 'agwp-shop' ), get_bloginfo( 'name' ) );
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
