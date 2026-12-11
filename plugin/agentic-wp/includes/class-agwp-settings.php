<?php
/**
 * The site's agent settings, with defaults taken from the site itself.
 *
 * @package AgenticWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the plugin's settings. Every value has a default, so the plugin works right
 * after it is turned on. The admin page (later) only overrides these.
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
			'theme_primary'  => '#2f5bea',
			'allowed_peers'  => array(),
			'sample_queries' => array(),
			// Let other agent sites search this site's public articles, pages and products.
			'share_reads'    => true,
		);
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
	 * Tell whether WooCommerce is active.
	 *
	 * @return bool True when WooCommerce is loaded.
	 */
	public static function has_shop() {
		return class_exists( 'WooCommerce' );
	}
}
