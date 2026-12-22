<?php
/**
 * The site's agent settings, with defaults taken from the site itself.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the plugin's settings. Every value has a default, so the plugin works
 * right after it is turned on. The admin page only overrides these.
 */
class AGWP_Settings {

	/**
	 * The option that holds the saved settings.
	 */
	const OPTION = 'agwp_settings';

	/**
	 * The LLM router the site names by default. Otari is the router the challenge gives
	 * credits for; the visitor can pick another in the chat's settings.
	 */
	const DEFAULT_ROUTER = 'https://api.otari.ai/api/v1';

	/**
	 * The default model on that router.
	 */
	const DEFAULT_MODEL = 'alibaba/qwen3.8-flash';

	/**
	 * Return all settings, saved values over defaults.
	 *
	 * @return array The settings.
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Return one setting.
	 *
	 * @param string $key The setting's name.
	 * @return mixed The value, or null when there is no such setting.
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Return the defaults, built from the site's name and what is installed.
	 *
	 * @return array The default settings.
	 */
	public static function defaults() {
		$name = wp_strip_all_tags( get_bloginfo( 'name' ) );
		if ( '' === $name ) {
			$name = wp_parse_url( home_url(), PHP_URL_HOST );
		}
		return array(
			'site_name'      => $name,
			'network_name'   => self::network_slug( $name ),
			'model'          => self::DEFAULT_MODEL,
			'router'         => self::DEFAULT_ROUTER,
			'theme_primary'  => self::theme_accent(),
			'allowed_peers'  => array(),
			'sample_queries' => array(),
			// Let other agent sites search this site's public articles, pages and products.
			'share_reads'    => true,
			// The shop pays for visitors' AI through its own proxy (class-agwp-proxy.php).
			'paid_ai'             => false,
			// "wordpress" for the provider connected in WordPress, "address" for the plugin's own
			// address and key. Empty until the owner picks (AGWP_Proxy::source).
			'paid_ai_source'      => '',
			'paid_ai_router'      => '',
			'paid_ai_model'       => '',
			'paid_ai_daily'       => 300,
			'paid_ai_per_visitor' => 60,
			'paid_ai_origins'     => array(),
			// Agent sites that may add products to a visitor's cart here, after the visitor
			// confirms in this shop's window.
			'cart_callers'   => array(),
			// Show the "Ask <site>" button on the site's pages.
			'show_launcher'  => true,
		);
	}

	/**
	 * Return the active theme's accent color, so the assistant button matches the site.
	 * Block themes name it "accent" or "primary" in theme.json.
	 *
	 * @return string A hex color.
	 */
	public static function theme_accent() {
		if ( function_exists( 'wp_get_global_settings' ) && did_action( 'after_setup_theme' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			foreach ( array( 'accent', 'primary' ) as $slug ) {
				foreach ( (array) $palette as $color ) {
					if ( isset( $color['slug'], $color['color'] ) && $slug === $color['slug'] && sanitize_hex_color( $color['color'] ) ) {
						return $color['color'];
					}
				}
			}
		}
		return '#2f5bea';
	}

	/**
	 * Turn a site name into a network name: lowercase letters, digits and underscores,
	 * starting with a letter.
	 *
	 * @param string $name The site name.
	 * @return string The network name.
	 */
	public static function network_slug( $name ) {
		$slug = strtolower( remove_accents( $name ) );
		$slug = preg_replace( '/[^a-z0-9]+/', '_', $slug );
		$slug = trim( $slug, '_' );
		if ( '' === $slug || ! preg_match( '/^[a-z]/', $slug ) ) {
			$slug = 'site_' . $slug;
		}
		return rtrim( substr( $slug, 0, 40 ), '_' ) . '_agents';
	}

	/**
	 * Clean settings sent from the admin page. Unknown keys are dropped; a bad value
	 * falls back to the default and adds a message.
	 *
	 * @param array $input  The raw values.
	 * @param array $errors Receives one message per value that was refused.
	 * @return array The clean settings.
	 */
	public static function sanitize( $input, &$errors = array() ) {
		$defaults = self::defaults();
		$clean    = array();
		$input    = is_array( $input ) ? $input : array();

		$name               = isset( $input['site_name'] ) ? trim( sanitize_text_field( wp_unslash( $input['site_name'] ) ) ) : '';
		$clean['site_name'] = '' !== $name ? substr( $name, 0, 80 ) : $defaults['site_name'];

		$network = isset( $input['network_name'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $input['network_name'] ) ) ) ) : '';
		if ( preg_match( '/^[a-z][a-z0-9_]{2,63}$/', $network ) ) {
			$clean['network_name'] = $network;
		} else {
			$clean['network_name'] = $defaults['network_name'];
			if ( '' !== $network ) {
				$errors[] = __( 'The network name may use lowercase letters, digits and underscores, start with a letter, and be 3 to 64 characters long. The default is used instead.', 'open-stall' );
			}
		}

		$model          = isset( $input['model'] ) ? trim( sanitize_text_field( wp_unslash( $input['model'] ) ) ) : '';
		$clean['model'] = preg_match( '#^[A-Za-z0-9._:/@-]{1,120}$#', $model ) ? $model : $defaults['model'];

		$router = isset( $input['router'] ) ? esc_url_raw( trim( wp_unslash( $input['router'] ) ), array( 'https', 'http' ) ) : '';
		if ( '' !== $router && ( 'https' === wp_parse_url( $router, PHP_URL_SCHEME ) || self::is_local_url( $router ) ) ) {
			$clean['router'] = untrailingslashit( $router );
		} else {
			$clean['router'] = $defaults['router'];
			if ( '' !== $router ) {
				$errors[] = __( 'The AI router address must start with https://. The default is used instead.', 'open-stall' );
			}
		}

		$color                  = isset( $input['theme_primary'] ) ? sanitize_hex_color( wp_unslash( $input['theme_primary'] ) ) : '';
		$clean['theme_primary'] = $color ? $color : $defaults['theme_primary'];

		// WordPress may run this twice on the first save, the second time on clean values,
		// so the lists arrive as text from the form or as arrays from the first pass.
		$queries = isset( $input['sample_queries'] ) ? self::lines( $input['sample_queries'], '/\r\n|\r|\n/' ) : array();
		$queries = array_filter( array_map( 'sanitize_text_field', array_map( 'trim', $queries ) ) );
		$clean['sample_queries'] = array_slice( array_values( $queries ), 0, 8 );

		$peers = isset( $input['allowed_peers'] ) ? self::lines( $input['allowed_peers'], '/[\r\n,]+/' ) : array();
		$clean['allowed_peers'] = array();
		foreach ( array_filter( array_map( 'trim', $peers ) ) as $peer ) {
			$origin = self::origin( $peer );
			if ( null === $origin ) {
				/* translators: %s: the address the owner typed */
				$errors[] = sprintf( __( '"%s" is not a site address such as https://shop.example. It was left out.', 'open-stall' ), $peer );
				continue;
			}
			$clean['allowed_peers'][] = $origin;
		}
		$clean['allowed_peers'] = array_values( array_unique( $clean['allowed_peers'] ) );

		$callers = isset( $input['cart_callers'] ) ? self::lines( $input['cart_callers'], '/[\r\n,]+/' ) : array();
		$clean['cart_callers'] = array();
		foreach ( array_filter( array_map( 'trim', $callers ) ) as $caller ) {
			$origin = self::origin( $caller );
			if ( null === $origin ) {
				/* translators: %s: the address the owner typed */
				$errors[] = sprintf( __( '"%s" is not a site address such as https://shop.example. It was left out.', 'open-stall' ), $caller );
				continue;
			}
			$clean['cart_callers'][] = $origin;
		}
		$clean['cart_callers'] = array_values( array_unique( $clean['cart_callers'] ) );

		$clean['paid_ai'] = ! empty( $input['paid_ai'] );
		$paid_source             = isset( $input['paid_ai_source'] ) ? $input['paid_ai_source'] : '';
		$clean['paid_ai_source'] = in_array( $paid_source, array( 'wordpress', 'address' ), true ) ? $paid_source : '';
		$paid_router      = isset( $input['paid_ai_router'] ) ? esc_url_raw( trim( wp_unslash( $input['paid_ai_router'] ) ), array( 'https', 'http' ) ) : '';
		// The shop's key goes to this address, so plain http only on this computer.
		$paid_router_ok          = 'https' === wp_parse_url( $paid_router, PHP_URL_SCHEME ) || self::is_local_url( $paid_router );
		$clean['paid_ai_router'] = $paid_router_ok ? untrailingslashit( $paid_router ) : $defaults['paid_ai_router'];
		$paid_model              = isset( $input['paid_ai_model'] ) ? trim( sanitize_text_field( wp_unslash( $input['paid_ai_model'] ) ) ) : '';
		$clean['paid_ai_model']  = preg_match( '#^[A-Za-z0-9._:/@-]{1,120}$#', $paid_model ) ? $paid_model : '';
		$clean['paid_ai_daily']       = isset( $input['paid_ai_daily'] ) ? max( 0, min( 100000, (int) $input['paid_ai_daily'] ) ) : $defaults['paid_ai_daily'];
		$clean['paid_ai_per_visitor'] = isset( $input['paid_ai_per_visitor'] ) ? max( 0, min( 10000, (int) $input['paid_ai_per_visitor'] ) ) : $defaults['paid_ai_per_visitor'];
		$paid_origins                 = isset( $input['paid_ai_origins'] ) ? self::lines( $input['paid_ai_origins'], '/[\r\n,]+/' ) : array();
		$clean['paid_ai_origins']     = array();
		foreach ( array_filter( array_map( 'trim', $paid_origins ) ) as $paid_origin ) {
			$origin = self::origin( $paid_origin );
			if ( null === $origin ) {
				/* translators: %s: the address the owner typed */
				$errors[] = sprintf( __( '"%s" is not a site address such as https://shop.example. It was left out.', 'open-stall' ), $paid_origin );
				continue;
			}
			$clean['paid_ai_origins'][] = $origin;
		}

		$clean['share_reads']   = ! empty( $input['share_reads'] );
		$clean['show_launcher'] = ! empty( $input['show_launcher'] );
		return $clean;
	}

	/**
	 * Split a text field into lines, or take a list as it is.
	 *
	 * @param string|array $value   The posted text, or a list from an earlier pass.
	 * @param string       $pattern The separator pattern.
	 * @return string[] The items.
	 */
	private static function lines( $value, $pattern ) {
		if ( is_array( $value ) ) {
			return array_map( 'strval', $value );
		}
		return preg_split( $pattern, (string) wp_unslash( $value ) );
	}

	/**
	 * Turn an address into an origin: scheme, host and port, with no path.
	 *
	 * @param string $url The address.
	 * @return string|null The origin, or null when it is not an http(s) address. Plain
	 *                     http is allowed only for this computer.
	 */
	public static function origin( $url ) {
		$parts = wp_parse_url( trim( $url ) );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'], array( 'https', 'http' ), true ) ) {
			return null;
		}
		$origin = strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		if ( 'http' === $parts['scheme'] && ! self::is_local_url( $origin ) ) {
			return null;
		}
		return $origin;
	}

	/**
	 * Tell whether an address is on this computer, where plain http is allowed.
	 *
	 * @param string $url The address.
	 * @return bool True for localhost, 127.0.0.1 and [::1].
	 */
	public static function is_local_url( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
	}

	/**
	 * Return the site's languages when Polylang gives it two or more.
	 *
	 * @return array Each language's slug, name and home address; empty on a one-language site.
	 */
	public static function languages() {
		if ( ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_home_url' ) ) {
			return array();
		}
		$slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		$names = (array) pll_languages_list( array( 'fields' => 'name' ) );
		if ( count( $slugs ) < 2 ) {
			return array();
		}
		$languages = array();
		foreach ( $slugs as $i => $slug ) {
			$languages[] = array(
				'slug' => $slug,
				'name' => isset( $names[ $i ] ) ? $names[ $i ] : $slug,
				'home' => pll_home_url( $slug ),
			);
		}
		return $languages;
	}

	/**
	 * Tell whether WooCommerce is active.
	 *
	 * @return bool True when WooCommerce is loaded.
	 */
	public static function has_shop() {
		return class_exists( 'WooCommerce' );
	}
}
