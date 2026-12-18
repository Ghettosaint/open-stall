<?php
/**
 * Adds the assistant to the site's pages.
 *
 * @package OpenStall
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
	 * Load the panel's stylesheet, the page config and the panel's script.
	 */
	public static function enqueue() {
		if ( ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'agwp-assistant', AGWP_URL . 'assets/assistant.css', array(), AGWP_VERSION );
		wp_add_inline_style( 'agwp-assistant', sprintf( '#agent-app,.agwp-launcher,.agwp-review{--ns-primary:%1$s;--ns-accent:%1$s;}', sanitize_hex_color( AGWP_Settings::get( 'theme_primary' ) ) ) );
		wp_register_script( 'agwp-config', false, array(), AGWP_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'agwp-config' );
		wp_add_inline_script( 'agwp-config', self::config_script() );
		// Modules run after the page is read, so the config and the panel are there by then.
		wp_enqueue_script_module( 'agwp-assistant', AGWP_URL . 'assets/site.js', array(), AGWP_VERSION );
	}

	/**
	 * Return the script that sets window.agwpConfig.
	 *
	 * @return string The JavaScript.
	 */
	public static function config_script() {
		return 'window.agwpConfig = ' . wp_json_encode( self::config(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';';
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
			// With Polylang: the page's language and where each language starts.
			'language'  => function_exists( 'pll_current_language' ) ? (string) pll_current_language( 'slug' ) : '',
			'languages' => AGWP_Settings::languages(),
			'text'      => self::texts(),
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
	 * Return the panel's words in the page's language. "words" replaces the chat's own.
	 *
	 * @return array The texts.
	 */
	private static function texts() {
		$site = AGWP_Settings::get( 'site_name' );
		return array(
			'greeting' => AGWP_Settings::has_shop()
				/* translators: %s: site name */
				? sprintf( __( 'I can find answers in the articles and pages of %s, look up products and prices, and add them to your cart.', 'open-stall' ), $site )
				/* translators: %s: site name */
				: sprintf( __( 'I can find answers in the articles and pages of %s, with a link to each source.', 'open-stall' ), $site ),
			'loading'  => __( 'Loading the assistant…', 'open-stall' ),
			'ready'    => __( 'Assistant ready.', 'open-stall' ),
			'needsKey' => __( 'Add your AI provider key in AI model settings to start.', 'open-stall' ),
			'failed'   => __( 'The assistant could not load. You can still use the site directly.', 'open-stall' ),
			'words'    => array(
				'Type a request…' => __( 'Type a request…', 'open-stall' ),
				'Add guidance while the agents work…' => __( 'Add guidance while the agents work…', 'open-stall' ),
				'Send'            => __( 'Send', 'open-stall' ),
				'Update'          => __( 'Update', 'open-stall' ),
				'New chat'        => __( 'New chat', 'open-stall' ),
			),
		);
	}

	/**
	 * Return the line at the top of the panel: where messages go, and who confirms.
	 *
	 * @return string The line.
	 */
	private static function note() {
		$note = AGWP_Proxy::enabled()
			? __( 'Free to use: this site pays for the AI. Your messages and the pages the assistant reads go through this site to its AI provider.', 'open-stall' )
			: __( 'Your messages and the pages the assistant reads go to the AI provider you choose in the settings.', 'open-stall' );
		return AGWP_Settings::has_shop() ? $note . ' ' . __( 'You confirm every change to your cart.', 'open-stall' ) : $note;
	}

	/**
	 * Print the launcher and the panel.
	 */
	public static function render() {
		if ( ! self::enabled() ) {
			return;
		}
		$site = AGWP_Settings::get( 'site_name' );
		?>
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
	<p class="agwp-note"><?php echo esc_html( self::note() ); ?></p>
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
		<?php
	}
}
