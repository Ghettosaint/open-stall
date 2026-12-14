<?php
/**
 * Lets the shop pay for its visitors' AI, so they can chat without a key of their own.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small OpenAI-compatible proxy on the shop's own REST API. The browser runtime calls
 * it with no key (spec section 4, "Default inference"); it adds the shop's key on the
 * server and streams the provider's answer back. Limits: a daily cap for the whole site,
 * a cap per visitor (by IP address), the allowed models only, a size cap per request and
 * a max_tokens set here. Off unless the owner turns it on and saves a key.
 */
class AGWP_Proxy {

	/**
	 * The REST namespace and route. The manifest's base_url is the route's base, and the
	 * runtime posts to <base_url>/chat/completions.
	 */
	const NAMESPACE_ = 'open-stall/v1';
	const ROUTE      = '/llm/chat/completions';

	/**
	 * The largest request body, in bytes.
	 */
	const MAX_BODY = 262144;

	/**
	 * The max_tokens the proxy sets on every call.
	 */
	const MAX_TOKENS = 1500;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Tell whether the shop pays for visitors' AI.
	 *
	 * @return bool True when it is on and a key is saved.
	 */
	public static function enabled() {
		return (bool) AGWP_Settings::get( 'paid_ai' ) && '' !== self::key();
	}

	/**
	 * Return the base URL for the manifest.
	 *
	 * @return string The URL.
	 */
	public static function base_url() {
		return untrailingslashit( rest_url( self::NAMESPACE_ . '/llm' ) );
	}

	/**
	 * Return the saved provider key.
	 *
	 * @return string The key, or "".
	 */
	public static function key() {
		return (string) get_option( 'agwp_paid_ai_key', '' );
	}

	/**
	 * Register the route. Preflight (OPTIONS) goes through the same callback.
	 */
	public static function routes() {
		register_rest_route(
			self::NAMESPACE_,
			self::ROUTE,
			array(
				'methods'             => array( 'POST', 'OPTIONS' ),
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Return the origins allowed to call the proxy: this site and the ones the owner lists.
	 *
	 * @return string[] The origins.
	 */
	public static function origins() {
		$home    = AGWP_Settings::origin( home_url( '/' ) );
		$origins = array_merge( array( $home ), (array) AGWP_Settings::get( 'paid_ai_origins' ) );
		return array_values( array_unique( array_filter( $origins ) ) );
	}

	/**
	 * Answer a call: check it, then stream the provider's reply, or explain the refusal.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function handle( $request ) {
		$origin  = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		$allowed = in_array( untrailingslashit( $origin ), self::origins(), true );
		if ( $allowed ) {
			header( 'Access-Control-Allow-Origin: ' . untrailingslashit( $origin ) );
			header( 'Vary: Origin' );
			header( 'Access-Control-Allow-Methods: POST, OPTIONS' );
			header( 'Access-Control-Allow-Headers: Content-Type' );
		}
		if ( 'OPTIONS' === $request->get_method() ) {
			status_header( $allowed ? 204 : 403 );
			exit;
		}
		if ( ! self::enabled() ) {
			self::refuse( 404, __( 'This site does not pay for visitors\' AI. Add your own key in AI model settings.', 'open-stall' ) );
		}
		if ( ! $allowed ) {
			self::refuse( 403, __( 'This site pays for AI only on its own pages.', 'open-stall' ) );
		}
		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > self::MAX_BODY ) {
			self::refuse( 413, __( 'This request is too long for the site\'s free allowance. Start a new chat, or add your own key in AI model settings.', 'open-stall' ) );
		}
		$body = json_decode( $raw, true );
		if ( ! is_array( $body ) || empty( $body['messages'] ) ) {
			self::refuse( 400, __( 'The request was not understood.', 'open-stall' ) );
		}
		if ( ! self::count_call() ) {
			self::refuse( 429, __( 'Today\'s free allowance on this site is used up. To keep going, add your own key in AI model settings.', 'open-stall' ) );
		}
		// Only the site's own model, whatever the browser asked for.
		$body['model']      = AGWP_Settings::get( 'paid_ai_model' ) ? AGWP_Settings::get( 'paid_ai_model' ) : AGWP_Settings::get( 'model' );
		$body['max_tokens'] = self::MAX_TOKENS;
		unset( $body['max_completion_tokens'] );
		self::forward( $body );
	}

	/**
	 * Count one call against the daily caps.
	 *
	 * @return bool False when a cap is reached.
	 */
	private static function count_call() {
		$day      = gmdate( 'Ymd' );
		$site_key = 'agwp_paid_ai_' . $day;
		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$ip_key   = 'agwp_paid_ai_ip_' . md5( $ip . $day );
		$site     = (int) get_transient( $site_key );
		$visitor  = (int) get_transient( $ip_key );
		if ( $site >= (int) AGWP_Settings::get( 'paid_ai_daily' ) || $visitor >= (int) AGWP_Settings::get( 'paid_ai_per_visitor' ) ) {
			return false;
		}
		set_transient( $site_key, $site + 1, DAY_IN_SECONDS );
		set_transient( $ip_key, $visitor + 1, DAY_IN_SECONDS );
		return true;
	}

	/**
	 * Send the call to the provider with the shop's key and stream the reply unchanged.
	 *
	 * @param array $body The OpenAI-format body.
	 */
	private static function forward( $body ) {
		$url = untrailingslashit( AGWP_Settings::get( 'paid_ai_router' ) ) . '/chat/completions';
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		$stream = ! empty( $body['stream'] );
		header( 'Content-Type: ' . ( $stream ? 'text/event-stream' : 'application/json' ) );
		header( 'Cache-Control: no-cache' );
		header( 'X-Accel-Buffering: no' );
		$curl = curl_init( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- streaming needs cURL.
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => wp_json_encode( $body ),
				CURLOPT_HTTPHEADER     => array(
					'Content-Type: application/json',
					'Authorization: Bearer ' . self::key(),
					'HTTP-Referer: ' . home_url( '/' ),
					'X-Title: ' . AGWP_Settings::get( 'site_name' ),
				),
				CURLOPT_TIMEOUT        => 120,
				CURLOPT_WRITEFUNCTION  => static function ( $handle, $chunk ) {
					echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the provider's reply, passed on unchanged.
					flush();
					return strlen( $chunk );
				},
				CURLOPT_HEADERFUNCTION => static function ( $handle, $line ) {
					if ( preg_match( '/^HTTP\/\S+\s+(\d{3})/', $line, $match ) ) {
						status_header( (int) $match[1] );
					}
					return strlen( $line );
				},
			)
		);
		$ok = curl_exec( $curl ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec
		if ( false === $ok ) {
			status_header( 502 );
			// Plain text: the chat shows it as written.
			echo wp_strip_all_tags( __( 'The site\'s AI provider did not answer. Try again in a minute.', 'open-stall' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain.
		}
		curl_close( $curl ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_close
		exit;
	}

	/**
	 * Stop with a short plain-text message the chat shows as written.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The message.
	 */
	private static function refuse( $status, $message ) {
		status_header( $status );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo wp_strip_all_tags( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain, shown as written.
		exit;
	}
}
