<?php
/**
 * Plugin Name:       Open Stall Demo Shop
 * Description:       Fills a WooCommerce site with one of three made-up test shops (articles, pages and products) for trying Open Stall. Remove it when you are done.
 * Version:           0.3.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       agwp-demo-shop
 *
 * @package AgenticWPDemoShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds Tools > Demo shop, where the owner picks a test shop and creates its content.
 */
class AGWP_Demo_Shop {

	/**
	 * The page's slug.
	 */
	const PAGE = 'agwp-demo-shop';

	/**
	 * Post meta that marks what this plugin created, so it can be found again.
	 */
	const META = '_agwp_demo_shop';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_agwp_demo_shop', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Return the test shops.
	 *
	 * @return array The shops by id.
	 */
	public static function shops() {
		return require __DIR__ . '/data.php';
	}

	/**
	 * Add the page under Tools.
	 */
	public static function menu() {
		add_management_page( __( 'Demo shop', 'agwp-demo-shop' ), __( 'Demo shop', 'agwp-demo-shop' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Print the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$done = isset( $_GET['created'] ) ? sanitize_text_field( wp_unslash( $_GET['created'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
<div class="wrap">
	<h1><?php esc_html_e( 'Demo shop', 'agwp-demo-shop' ); ?></h1>
		<?php if ( '' !== $done ) : ?>
	<div class="notice notice-success"><p><?php echo esc_html( $done ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! class_exists( 'WooCommerce' ) ) : ?>
	<div class="notice notice-warning"><p><?php esc_html_e( 'WooCommerce is not active, so no products will be created. Activate WooCommerce first.', 'agwp-demo-shop' ); ?></p></div>
		<?php endif; ?>
	<p><?php esc_html_e( 'Creates the articles, pages (About us, Shipping and returns, Contact) and products of one made-up shop, with product photos. Items with the same title are skipped and products that have a photo keep it, so running it again only adds what is missing.', 'agwp-demo-shop' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="agwp_demo_shop">
		<?php wp_nonce_field( 'agwp_demo_shop' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="agwp-demo-shop-id"><?php esc_html_e( 'Shop', 'agwp-demo-shop' ); ?></label></th>
				<td><select id="agwp-demo-shop-id" name="shop">
				<?php foreach ( self::shops() as $id => $shop ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $shop['name'] . ' (' . $shop['city'] . ')' ); ?></option>
				<?php endforeach; ?>
				</select></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Site title', 'agwp-demo-shop' ); ?></th>
				<td><label><input type="checkbox" name="set_title" value="1" checked> <?php esc_html_e( 'Also set the site title, tagline, store address and currency (USD)', 'agwp-demo-shop' ); ?></label></td>
			</tr>
		</table>
		<?php submit_button( __( 'Create the demo content', 'agwp-demo-shop' ) ); ?>
	</form>
</div>
		<?php
	}

	/**
	 * Create the chosen shop's content and go back to the page.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot do this.', 'agwp-demo-shop' ), 403 );
		}
		check_admin_referer( 'agwp_demo_shop' );
		$id    = isset( $_POST['shop'] ) ? sanitize_key( wp_unslash( $_POST['shop'] ) ) : '';
		$shops = self::shops();
		if ( ! isset( $shops[ $id ] ) ) {
			wp_die( esc_html__( 'Unknown shop.', 'agwp-demo-shop' ), 400 );
		}
		$counts = self::seed( $shops[ $id ], ! empty( $_POST['set_title'] ), $id );
		/* translators: 1: shop name, 2: articles, 3: pages, 4: products, 5: photos */
		$message = sprintf( __( '%1$s: created %2$d articles, %3$d pages and %4$d products, and added %5$d product photos.', 'agwp-demo-shop' ), $shops[ $id ]['name'], $counts['posts'], $counts['pages'], $counts['products'], $counts['photos'] );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'created' => rawurlencode( $message ) ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * Create one shop's content. Items whose title already exists are skipped.
	 *
	 * @param array  $shop      The shop from data.php.
	 * @param bool   $set_title Whether to set the site title and store settings.
	 * @param string $shop_id   The shop's id in data.php, which names its photos folder.
	 * @return array How many articles, pages, products and photos were created.
	 */
	public static function seed( $shop, $set_title, $shop_id = '' ) {
		$counts = array(
			'posts'    => 0,
			'pages'    => 0,
			'products' => 0,
			'photos'   => 0,
		);
		if ( $set_title ) {
			update_option( 'blogname', $shop['name'] );
			update_option( 'blogdescription', $shop['tagline'] );
			update_option( 'woocommerce_store_address', $shop['address'] );
			update_option( 'woocommerce_store_city', $shop['city'] );
			update_option( 'woocommerce_currency', 'USD' );
			// Prices as "$16.00", whatever the site's language suggests.
			update_option( 'woocommerce_currency_pos', 'left' );
			update_option( 'woocommerce_price_decimal_sep', '.' );
			update_option( 'woocommerce_price_thousand_sep', ',' );
			update_option( 'woocommerce_price_num_decimals', '2' );
			// An empty review form on every product looks unfinished in a demo.
			update_option( 'woocommerce_enable_reviews', 'no' );
		}
		self::remove_samples();
		if ( class_exists( 'WC_Install' ) ) {
			// The shop, cart and checkout pages, when WooCommerce has not made them yet.
			WC_Install::create_pages();
		}
		foreach ( $shop['posts'] as $post ) {
			$counts['posts'] += self::insert( 'post', $post[0], $post[1] );
		}
		$pages = array(
			array( 'About us', $shop['about'] ),
			array( 'Shipping and returns', $shop['shipping'] ),
			array( 'Contact', $shop['contact'] ),
		);
		foreach ( $pages as $page ) {
			$counts['pages'] += self::insert( 'page', $page[0], $page[1] );
		}
		if ( class_exists( 'WC_Product_Simple' ) ) {
			foreach ( $shop['products'] as $p ) {
				if ( self::exists( 'product', $p[0] ) ) {
					continue;
				}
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
				$product->update_meta_data( self::META, 1 );
				$product->save();
				++$counts['products'];
			}
		}
		if ( class_exists( 'WC_Product_Simple' ) ) {
			self::describe_products( $shop );
		}
		if ( '' !== $shop_id ) {
			$counts['photos'] = self::attach_photos( $shop_id, $shop );
		}
		return $counts;
	}

	/**
	 * Move WordPress's sample post, its comment and the sample page to the trash, so the
	 * demo shows only its own content. Each is left alone once someone has edited it.
	 */
	public static function remove_samples() {
		foreach ( array( array( 'hello-world', 'post' ), array( 'sample-page', 'page' ) ) as $sample ) {
			$post = get_page_by_path( $sample[0], OBJECT, $sample[1] );
			if ( $post && 'publish' === $post->post_status && $post->post_modified_gmt === $post->post_date_gmt ) {
				foreach ( get_comments( array( 'post_id' => $post->ID ) ) as $comment ) {
					if ( 'A WordPress Commenter' === $comment->comment_author ) {
						wp_trash_comment( $comment->comment_ID );
					}
				}
				wp_trash_post( $post->ID );
			}
		}
	}

	/**
	 * Put each product in a category by what it is, and give it a longer description with
	 * care notes when it has none. Products already described keep their text.
	 *
	 * @param array $shop The shop from data.php.
	 */
	public static function describe_products( $shop ) {
		$kinds = array(
			'Linen'    => array( '/towel|napkin/i', "Made of linen, which dries fast and gets softer with every wash.\n\nCare: wash at 30 to 40 degrees with a mild detergent and no fabric softener. Dry on a line or on low heat." ),
			'Ceramics' => array( '/mug|bowl/i', "Thrown in stoneware and fired hot, so it holds heat and stands daily use.\n\nCare: safe in the dishwasher and the microwave. Hand washing keeps the glaze matte for longer." ),
			'Kitchen'  => array( '/wrap/i', "Organic cotton coated in beeswax, a reusable stand-in for cling film for bread, cheese and fruit. Not for raw meat.\n\nCare: rinse in cool water with a little soap and let it dry. Lasts about a year, then compost it." ),
			'Wool'     => array( '/throw|wool/i', "Soft lambswool, woven for warm evenings on the sofa or at the foot of the bed.\n\nCare: air it often, wash by hand in cold water with wool soap, and dry it flat." ),
		);
		foreach ( $shop['products'] as $p ) {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'title'          => $p[0],
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$product = $ids ? wc_get_product( $ids[0] ) : null;
			if ( ! $product ) {
				continue;
			}
			foreach ( $kinds as $category => $kind ) {
				if ( ! preg_match( $kind[0], $p[0] ) ) {
					continue;
				}
				$term = term_exists( $category, 'product_cat' );
				if ( ! $term ) {
					$term = wp_insert_term( $category, 'product_cat' );
				}
				if ( ! is_wp_error( $term ) ) {
					$product->set_category_ids( array( (int) $term['term_id'] ) );
				}
				if ( '' === trim( $product->get_description() ) ) {
					$product->set_description( $p[4] . "\n\n" . $kind[1] );
				}
				$product->save();
				break;
			}
		}
	}

	/**
	 * Give each product that has no image its photo from photos/<shop>/<slug>.webp. A
	 * product that already has an image keeps it, so running this again adds nothing.
	 *
	 * @param string $shop_id The shop's id.
	 * @param array  $shop    The shop from data.php.
	 * @return int How many photos were added.
	 */
	public static function attach_photos( $shop_id, $shop ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$added = 0;
		foreach ( $shop['products'] as $p ) {
			$slug = sanitize_title( $p[0] );
			$file = __DIR__ . '/photos/' . sanitize_key( $shop_id ) . '/' . $slug . '.webp';
			if ( ! file_exists( $file ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'title'          => $p[0],
					'posts_per_page' => 1,
					'fields'         => 'ids',
				)
			);
			$product = $ids ? wc_get_product( $ids[0] ) : null;
			if ( ! $product || $product->get_image_id() ) {
				continue;
			}
			// media_handle_sideload moves the file, so give it a copy.
			$tmp = wp_tempnam( $slug . '.webp' );
			if ( ! $tmp || ! copy( $file, $tmp ) ) {
				continue;
			}
			$attachment = media_handle_sideload(
				array(
					'name'     => $slug . '.webp',
					'tmp_name' => $tmp,
				),
				$product->get_id(),
				$p[0]
			);
			if ( is_wp_error( $attachment ) ) {
				wp_delete_file( $tmp );
				continue;
			}
			update_post_meta( $attachment, '_wp_attachment_image_alt', $p[0] . ': ' . rtrim( $p[4], '.' ) );
			update_post_meta( $attachment, self::META, 1 );
			$product->set_image_id( $attachment );
			$product->save();
			++$added;
		}
		return $added;
	}

	/**
	 * Create a published post or page unless one with the same title exists.
	 *
	 * @param string $type    "post" or "page".
	 * @param string $title   The title.
	 * @param string $content The text.
	 * @return int 1 when created, 0 when skipped.
	 */
	private static function insert( $type, $title, $content ) {
		if ( self::exists( $type, $title ) ) {
			return 0;
		}
		$id = wp_insert_post(
			array(
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'publish',
				'post_type'    => $type,
				'meta_input'   => array( self::META => 1 ),
			)
		);
		return $id && ! is_wp_error( $id ) ? 1 : 0;
	}

	/**
	 * Tell whether a published item of this type has this exact title.
	 *
	 * @param string $type  The post type.
	 * @param string $title The title.
	 * @return bool True when one exists.
	 */
	private static function exists( $type, $title ) {
		$found = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'title'          => $title,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return ! empty( $found );
	}
}

AGWP_Demo_Shop::init();
