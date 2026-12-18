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
	 * The max_tokens the proxy sets on every call. Models that think before they answer,
	 * such as Claude Haiku 5.5, spend part of it on thinking.
	 */
	const MAX_TOKENS = 4000;

	/**
	 * The request fields passed on. Anything else is dropped, so a visitor cannot switch on
	 * paid extras at the provider.
	 */
	const FIELDS = array( 'messages', 'tools', 'tool_choice', 'stream' );

	/**
	 * The option with the provider's last refusal, shown to the owner in Settings.
	 */
	const LAST_ERROR = 'agwp_paid_ai_last_error';

	/**
	 * Cloudflare's addresses (cloudflare.com/ips, read 2026-12-15). Behind Cloudflare every
	 * visitor arrives from one of these, with their own address in CF-Connecting-IP.
	 */
	const CLOUDFLARE = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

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
		// Decoded as objects, not arrays: an empty {} in a tool's schema must stay {}.
		$sent = json_decode( $raw );
		if ( ! is_object( $sent ) || empty( $sent->messages ) || ! is_array( $sent->messages ) ) {
			self::refuse( 400, __( 'The request was not understood.', 'open-stall' ) );
		}
		if ( ! self::count_call() ) {
			self::refuse( 429, __( 'Today\'s free allowance on this site is used up. To keep going, add your own key in AI model settings.', 'open-stall' ) );
		}
		// Only the site's own model, whatever the browser asked for.
		$body = array(
			'model'      => self::model(),
			'max_tokens' => self::MAX_TOKENS,
		);
		foreach ( self::FIELDS as $field ) {
			if ( isset( $sent->$field ) ) {
				$body[ $field ] = $sent->$field;
			}
		}
		self::forward( $body );
	}

	/**
	 * Return the model the site pays for.
	 *
	 * @return string The model name.
	 */
	public static function model() {
		$model = AGWP_Settings::get( 'paid_ai_model' );
		return $model ? $model : AGWP_Settings::get( 'model' );
	}

	/**
	 * Return the visitor's address: the one Cloudflare reports when the call comes from
	 * Cloudflare, otherwise the connection's own. Anyone else could make that header up.
	 *
	 * @return string The address.
	 */
	private static function visitor_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$sent   = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
		if ( '' === $sent || ! filter_var( $sent, FILTER_VALIDATE_IP ) ) {
			return $remote;
		}
		foreach ( self::CLOUDFLARE as $range ) {
			if ( self::in_range( $remote, $range ) ) {
				return $sent;
			}
		}
		return $remote;
	}

	/**
	 * Tell whether an address is in a range.
	 *
	 * @param string $ip    The address, IPv4 or IPv6.
	 * @param string $range The range, such as 104.16.0.0/13.
	 * @return bool True when it is.
	 */
	public static function in_range( $ip, $range ) {
		list( $base, $bits ) = explode( '/', $range );
		$address = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		$network = inet_pton( $base );
		if ( false === $address || strlen( $address ) !== strlen( $network ) ) {
			return false;
		}
		$bytes = intdiv( (int) $bits, 8 );
		$rest  = (int) $bits % 8;
		if ( substr( $address, 0, $bytes ) !== substr( $network, 0, $bytes ) ) {
			return false;
		}
		if ( 0 === $rest ) {
			return true;
		}
		$mask = 0xFF << ( 8 - $rest ) & 0xFF;
		return ( ord( $address[ $bytes ] ) & $mask ) === ( ord( $network[ $bytes ] ) & $mask );
	}

	/**
	 * Count one call against the daily caps.
	 *
	 * @return bool False when a cap is reached.
	 */
	private static function count_call() {
		$day      = gmdate( 'Ymd' );
		$site_key = 'agwp_paid_ai_' . $day;
		$ip       = self::visitor_ip();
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
	 * Send the call to the provider with the shop's key and stream the reply unchanged. A
	 * refusal from the provider is about the shop's key or credit, so the visitor gets a
	 * short message and the owner sees the provider's own words in Settings.
	 *
	 * The call goes through the WordPress HTTP API. That API returns a reply only when it is
	 * complete, so its http_api_curl hook passes each piece on as it arrives. On a server
	 * without cURL the hook never runs, and the visitor gets the whole reply at once.
	 *
	 * @param array $body The OpenAI-format body.
	 */
	private static function forward( $body ) {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		$reply  = (object) array(
			'started' => false,
			'error'   => '',
			'type'    => empty( $body['stream'] ) ? 'application/json' : 'text/event-stream',
		);
		$stream = static function ( $handle ) use ( $reply ) {
			curl_setopt( // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- the HTTP API's own hook for this.
				$handle,
				CURLOPT_WRITEFUNCTION,
				static function ( $handle, $chunk ) use ( $reply ) {
					if ( 200 === (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- the status is not known elsewhere yet.
						self::pass_on( $reply, $chunk );
					} else {
						$reply->error = substr( $reply->error . $chunk, 0, 2000 );
					}
					return strlen( $chunk );
				}
			);
		};
		add_action( 'http_api_curl', $stream, 99 );
		$response = wp_remote_post(
			untrailingslashit( AGWP_Settings::get( 'paid_ai_router' ) ) . '/chat/completions',
			array(
				'timeout'     => 120, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout -- a model can take this long.
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . self::key(),
					'HTTP-Referer'  => home_url( '/' ),
					'X-Title'       => AGWP_Settings::get( 'site_name' ),
				),
				'body'        => wp_json_encode( $body ),
			)
		);
		remove_action( 'http_api_curl', $stream, 99 );

		$status  = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$failure = is_wp_error( $response ) ? $response->get_error_message() : '';
		$whole   = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		if ( ! $reply->started && '' !== $whole ) {
			if ( 200 === $status ) {
				self::pass_on( $reply, $whole );
			} else {
				$reply->error = substr( $whole, 0, 2000 );
			}
		}
		if ( $reply->started ) {
			if ( get_option( self::LAST_ERROR ) ) {
				delete_option( self::LAST_ERROR );
			}
			exit;
		}
		self::remember_error( $status, $reply->error, $failure );
		if ( 429 === $status || $status >= 500 || 0 === $status ) {
			self::refuse( 503, __( 'The AI this site pays for is busy. Try again in a minute, or add your own key in AI model settings.', 'open-stall' ) );
		}
		self::refuse( 503, __( 'The AI this site pays for is not available right now. To keep going, add your own key in AI model settings.', 'open-stall' ) );
	}

	/**
	 * Pass a piece of the provider's reply to the visitor, with the headers before the first.
	 *
	 * @param object $reply The reply so far: started and type.
	 * @param string $chunk The piece.
	 */
	private static function pass_on( $reply, $chunk ) {
		if ( ! $reply->started ) {
			$reply->started = true;
			status_header( 200 );
			header( 'Content-Type: ' . $reply->type );
			header( 'Cache-Control: no-cache, no-transform' );
			header( 'X-Accel-Buffering: no' );
		}
		echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON or an event stream for the chat's script, never HTML.
		flush();
	}

	/**
	 * Keep the provider's refusal for the owner. Keys in the text are blanked.
	 *
	 * @param int    $status  The provider's HTTP status, 0 when it did not answer.
	 * @param string $text    The provider's reply.
	 * @param string $failure The connection error, if any.
	 */
	private static function remember_error( $status, $text, $failure ) {
		$json    = json_decode( $text );
		$message = isset( $json->error->message ) && is_string( $json->error->message ) ? $json->error->message : ( '' !== $text ? $text : $failure );
		$message = str_replace( self::key(), '…', $message );
		$message = preg_replace( '/\b(sk|otk|gsk)[-_][A-Za-z0-9_-]{8,}/', '…', wp_strip_all_tags( $message ) );
		update_option(
			self::LAST_ERROR,
			array(
				'time'    => time(),
				'status'  => $status,
				'message' => mb_substr( $message, 0, 300 ),
			),
			false
		);
	}

	/**
	 * Return the provider's last refusal as text for the owner.
	 *
	 * @return string The text, or "" when the last call worked.
	 */
	public static function last_error() {
		$error = get_option( self::LAST_ERROR );
		if ( ! is_array( $error ) ) {
			return '';
		}
		/* translators: 1: time ago, 2: HTTP status, 3: the provider's message */
		return sprintf( __( 'The last call failed %1$s ago (HTTP %2$d). The provider said: %3$s', 'open-stall' ), human_time_diff( $error['time'] ), $error['status'], $error['message'] );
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
