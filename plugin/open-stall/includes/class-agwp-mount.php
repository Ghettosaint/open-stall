<?php
/**
 * Adds the assistant to the site's pages.
 *
 * @package AgenticWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints a launcher button and the assistant's panel on every front-end page. The
 * runtime loads only when a visitor opens the panel.
 */
class AGWP_Mount {

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 20 );
	}

	/**
	 * Tell whether this request shows the assistant.
	 *
	 * @return bool True on front-end pages.
	 */
	public static function enabled() {
		return AGWP_Settings::get( 'show_launcher' ) && ! is_admin() && ! wp_doing_ajax() && ! is_feed() && ! is_embed();
	}

	/**
	 * Load the panel's stylesheet.
	 */
	public static function enqueue() {
		if ( ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'agwp-assistant', AGWP_URL . 'assets/assistant.css', array(), AGWP_VERSION );
		wp_add_inline_style( 'agwp-assistant', sprintf( '#agent-app,.agwp-launcher,.agwp-review{--ns-primary:%1$s;--ns-accent:%1$s;}', sanitize_hex_color( AGWP_Settings::get( 'theme_primary' ) ) ) );
	}

	/**
	 * Return what the page scripts need to know, for window.agwpConfig.
	 *
	 * @return array The config.
	 */
	public static function config() {
		$config = array(
			'home'     => home_url( '/' ),
			'runtime'  => AGWP_URL . 'runtime/',
			'restRoot' => esc_url_raw( rest_url() ),
			'siteName' => AGWP_Settings::get( 'site_name' ),
			'accent'   => AGWP_Settings::get( 'theme_primary' ),
			// The agent sites that may add to a visitor's cart here (bridge-actions.js).
			'cartCallers' => AGWP_Network::shares_cart() ? array_values( (array) AGWP_Settings::get( 'cart_callers' ) ) : array(),
			'shop'     => null,
		);
		if ( AGWP_Settings::has_shop() ) {
			$config['shop'] = array(
				'shopUrl'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '',
				'cartUrl'     => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
				'checkoutUrl' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
				'currency'    => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			);
		}
		return $config;
	}

	/**
	 * Print the launcher, the panel and the scripts.
	 */
	public static function render() {
		if ( ! self::enabled() ) {
			return;
		}
		$site = AGWP_Settings::get( 'site_name' );
		?>
<script id="agwp-config">window.agwpConfig = <?php echo wp_json_encode( self::config() ); ?>;</script>
<button type="button" class="agwp-launcher" aria-controls="agwp-panel" aria-expanded="false">
	<?php
	/* translators: %s: site name */
	echo esc_html( sprintf( __( 'Ask %s', 'open-stall' ), $site ) );
	?>
</button>
<section id="agwp-panel" class="agwp-panel" aria-labelledby="agwp-heading" hidden>
	<header class="agwp-panel-head">
		<h2 id="agwp-heading">
		<?php
		/* translators: %s: site name */
		echo esc_html( sprintf( __( 'Ask %s', 'open-stall' ), $site ) );
		?>
		</h2>
		<button type="button" class="agwp-close" aria-label="<?php esc_attr_e( 'Close the assistant', 'open-stall' ); ?>">&times;</button>
	</header>
	<p class="agwp-note"><?php
	echo esc_html(
		AGWP_Proxy::enabled()
			? __( 'Free to use: this site pays for the AI. Your messages and the pages the assistant reads go through this site to its AI provider. You confirm every change to your cart.', 'open-stall' )
			: __( 'Your messages and the pages the assistant reads go to the AI provider you choose in the settings. You confirm every change to your cart.', 'open-stall' )
	);
	?></p>
	<p id="assistant-status" role="status"><?php esc_html_e( 'The assistant loads when you open it.', 'open-stall' ); ?></p>
	<div id="agent-app">
		<div data-ns-slot="header"></div>
		<details class="agwp-settings">
			<summary><?php esc_html_e( 'AI model settings', 'open-stall' ); ?></summary>
			<div data-ns-slot="settings"></div>
		</details>
		<details class="agwp-agents">
			<summary><?php esc_html_e( 'Agents', 'open-stall' ); ?></summary>
			<div data-ns-slot="agents"></div>
		</details>
		<div data-ns-slot="chat"></div>
	</div>
</section>
<script type="module" src="<?php echo esc_url( AGWP_URL . 'assets/site.js?ver=' . AGWP_VERSION ); ?>"></script>
		<?php
	}
}
