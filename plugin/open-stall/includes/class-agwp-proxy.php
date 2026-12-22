<?php
/**
 * Lets the shop pay for its visitors' AI, so they can chat without a key of their own.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small OpenAI-compatible proxy on the shop's own REST API. The browser runtime calls
 * it with no key (spec section 4, "Default inference"); the server asks the AI and passes
 * the answer back. The AI is the provider connected in WordPress (class-agwp-wp-ai.php) or
 * one the owner sets by address and key.
 *
 * Shoppers have no account, so the routes cannot ask for a login or a capability. A call
 * needs a session instead: signed by this server, short, and good only for the visitor's
 * network and the page's origin. Limits then bound what any caller can use: a daily cap
 * for the whole site and one per visitor, counted in the database so that calls sent at
 * the same moment cannot pass them, one model, a size cap per request and a max_tokens set
 * here. Off unless the owner turns it on.
 */
class AGWP_Proxy {

	/**
	 * The REST namespace and route. The manifest's base_url is the route's base, and the
	 * runtime posts to <base_url>/chat/completions.
	 */
	const NAMESPACE_ = 'open-stall/v1';
	const ROUTE      = '/llm/chat/completions';

	/**
	 * The route that starts a session, the header that carries it, and its life in seconds.
	 * The runtime starts a new one by itself (runtime/funded-session.js).
	 */
	const SESSION_ROUTE  = '/llm/session';
	const SESSION_HEADER = 'X-Open-Stall-Session';
	const SESSION_LIFE   = 1800;

	/**
	 * The start of the option names that hold the day's counts.
	 */
	const COUNT_PREFIX = 'agwp_ai_count_';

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
		add_filter( 'rest_allowed_cors_headers', array( __CLASS__, 'allow_session_header' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_refusal' ), 20, 3 );
	}

	/**
	 * Tell whether the shop pays for visitors' AI.
	 *
	 * @return bool True when it is on and its provider is set up.
	 */
	public static function enabled() {
		if ( ! AGWP_Settings::get( 'paid_ai' ) ) {
			return false;
		}
		if ( 'wordpress' === self::source() ) {
			return AGWP_WP_AI::ready() && '' !== (string) AGWP_Settings::get( 'paid_ai_model' );
		}
		return '' !== self::key() && '' !== (string) AGWP_Settings::get( 'paid_ai_router' );
	}

	/**
	 * Return where the AI comes from. Until the owner picks, it is the provider connected in
	 * WordPress, or the plugin's own key when one is already saved or WordPress is older.
	 *
	 * @return string "wordpress" or "address".
	 */
	public static function source() {
		$source = (string) AGWP_Settings::get( 'paid_ai_source' );
		if ( ! AGWP_WP_AI::available() ) {
			return 'address';
		}
		if ( in_array( $source, array( 'wordpress', 'address' ), true ) ) {
			return $source;
		}
		return '' === self::key() ? 'wordpress' : 'address';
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
	 * Register the routes. WordPress itself answers the browser's preflight (OPTIONS).
	 */
	public static function routes() {
		register_rest_route(
			self::NAMESPACE_,
			self::SESSION_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start_session' ),
				'permission_callback' => array( __CLASS__, 'may_start' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => array( __CLASS__, 'may_chat' ),
			)
		);
	}

	/**
	 * Tell whether a caller may start a session: the shop pays for AI, and the page is one of
	 * the allowed sites. A program can make the Origin header up, so this only keeps other
	 * websites out. The session and the daily counts limit everyone.
	 *
	 * @return true|WP_Error True, or the reason why not.
	 */
	public static function may_start() {
		if ( ! self::enabled() ) {
			return self::refuse( 404, __( 'This site does not pay for visitors\' AI. Add your own key in AI model settings.', 'open-stall' ) );
		}
		if ( ! in_array( self::caller_origin(), self::origins(), true ) ) {
			return self::refuse( 403, __( 'This site pays for AI only on its own pages.', 'open-stall' ) );
		}
		return true;
	}

	/**
	 * Tell whether a caller may use the AI: all of may_start(), and a session this server
	 * signed for this visitor's network and this origin that has not run out.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error True, or the reason why not.
	 */
	public static function may_chat( $request ) {
		$allowed = self::may_start();
		if ( true !== $allowed ) {
			return $allowed;
		}
		if ( ! self::valid_session( (string) $request->get_header( self::SESSION_HEADER ) ) ) {
			return self::refuse( 401, __( 'This chat has expired. Reload the page to go on.', 'open-stall' ) );
		}
		return true;
	}

	/**
	 * Start a session.
	 *
	 * @return WP_REST_Response The session, for the X-Open-Stall-Session header.
	 */
	public static function start_session() {
		$expires  = time() + self::SESSION_LIFE;
		$response = new WP_REST_Response( array( 'session' => $expires . '.' . self::sign( $expires ) ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Check a session.
	 *
	 * @param string $session The header's value.
	 * @return bool True when this server signed it for this caller and it has not run out.
	 */
	private static function valid_session( $session ) {
		if ( ! preg_match( '/^(\d{1,12})\.([a-f0-9]{64})$/', $session, $parts ) ) {
			return false;
		}
		return (int) $parts[1] >= time() && hash_equals( self::sign( (int) $parts[1] ), $parts[2] );
	}

	/**
	 * Sign a session for the current caller.
	 *
	 * @param int $expires When it runs out, as a Unix time.
	 * @return string The signature.
	 */
	private static function sign( $expires ) {
		return hash_hmac( 'sha256', implode( '|', array( 'open-stall-chat', $expires, self::caller_origin(), self::visitor() ) ), wp_salt( 'nonce' ) );
	}

	/**
	 * Return the origin of the page that calls.
	 *
	 * @return string The origin, or "".
	 */
	private static function caller_origin() {
		return isset( $_SERVER['HTTP_ORIGIN'] ) ? untrailingslashit( esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) ) : '';
	}

	/**
	 * Let the browser send the session header from the other sites the owner lists.
	 *
	 * @param string[] $headers The allowed request headers.
	 * @return string[] The headers with ours.
	 */
	public static function allow_session_header( $headers ) {
		$headers[] = self::SESSION_HEADER;
		return $headers;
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
	 * Answer a call: check it, then pass on the AI's reply, or explain the refusal.
	 * may_chat() has already checked the caller.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_Error The refusal. An answer is sent as it arrives, and the request ends.
	 */
	public static function handle( $request ) {
		$raw = (string) $request->get_body();
		if ( strlen( $raw ) > self::MAX_BODY ) {
			return self::refuse( 413, __( 'This request is too long for the site\'s free allowance. Start a new chat, or add your own key in AI model settings.', 'open-stall' ) );
		}
		// Decoded as objects, not arrays: an empty {} in a tool's schema must stay {}.
		$sent = json_decode( $raw );
		if ( ! is_object( $sent ) || empty( $sent->messages ) || ! is_array( $sent->messages ) ) {
			return self::refuse( 400, __( 'The request was not understood.', 'open-stall' ) );
		}
		if ( ! self::count_call() ) {
			return self::refuse( 429, __( 'Today\'s free allowance on this site is used up. To keep going, add your own key in AI model settings.', 'open-stall' ) );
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
		return 'wordpress' === self::source() ? self::ask_wordpress( $body ) : self::forward( $body );
	}

	/**
	 * Ask the provider connected in WordPress. Its AI Client returns a reply only when it is
	 * complete, so the visitor gets the whole reply at once.
	 *
	 * @param array $body The OpenAI-format body.
	 * @return WP_Error The refusal, when there is no answer.
	 */
	private static function ask_wordpress( $body ) {
		$answer = AGWP_WP_AI::answer( $body );
		if ( is_wp_error( $answer ) ) {
			$data   = $answer->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
			self::remember_error( $status, '', $answer->get_error_message() );
			return self::unavailable( $status );
		}
		self::clean_buffers();
		$reply = (object) array(
			'started' => false,
			'type'    => empty( $body['stream'] ) ? 'application/json' : 'text/event-stream',
		);
		self::pass_on( $reply, empty( $body['stream'] ) ? wp_json_encode( AGWP_WP_AI::completion( $answer ) ) : AGWP_WP_AI::event_stream( $answer ) );
		self::finish();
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
	 * Return the visitor's network, which sessions and counts go by: an IPv4 address, or the
	 * first 64 bits of an IPv6 one. One home or phone has all the addresses under those.
	 *
	 * @return string The network.
	 */
	private static function visitor() {
		$ip     = self::visitor_ip();
		$packed = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return $ip;
		}
		// An IPv4 address written as IPv6, such as ::ffff:203.0.113.9.
		if ( 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return inet_ntop( substr( $packed, 12 ) );
		}
		return inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Count one call against the daily caps.
	 *
	 * @return bool False when a cap is reached.
	 */
	private static function count_call() {
		$today   = self::COUNT_PREFIX . gmdate( 'Ymd' ) . '_';
		$visitor = substr( hash_hmac( 'sha256', self::visitor(), wp_salt( 'nonce' ) ), 0, 32 );
		if ( self::count_one( $today . $visitor ) > (int) AGWP_Settings::get( 'paid_ai_per_visitor' ) ) {
			return false;
		}
		$site = self::count_one( $today . 'site' );
		if ( 1 === $site ) {
			self::delete_counts( $today );
		}
		return $site <= (int) AGWP_Settings::get( 'paid_ai_daily' );
	}

	/**
	 * Add one to a count and return it. The database adds in one step: with get_transient()
	 * and set_transient(), calls sent at the same moment would all read the same number and
	 * pass the cap together.
	 *
	 * @param string $name The option name.
	 * @return int The new count. The largest number when the database did not answer.
	 */
	private static function count_one( $name ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- must be one step and never from a cache, see above.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $name ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		// phpcs:enable
		return $count > 0 ? $count : PHP_INT_MAX;
	}

	/**
	 * Delete the counts, all or those of earlier days.
	 *
	 * @param string $keep The start of the names to keep, or "" for none.
	 */
	public static function delete_counts( $keep = '' ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no function that deletes options by the start of their name.
		if ( '' === $keep ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::COUNT_PREFIX ) . '%' ) );
		} else {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s", $wpdb->esc_like( self::COUNT_PREFIX ) . '%', $wpdb->esc_like( $keep ) . '%' ) );
		}
		// phpcs:enable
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
	 * @return WP_Error The refusal, when there is no answer.
	 */
	private static function forward( $body ) {
		self::clean_buffers();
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
			self::finish();
		}
		self::remember_error( $status, $reply->error, $failure );
		return self::unavailable( $status );
	}

	/**
	 * Drop anything other code has buffered, so the reply goes out as it arrives.
	 */
	private static function clean_buffers() {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
	}

	/**
	 * End the request after an answer, and forget the last refusal.
	 */
	private static function finish() {
		if ( get_option( self::LAST_ERROR ) ) {
			delete_option( self::LAST_ERROR );
		}
		exit;
	}

	/**
	 * Explain to the visitor that the shop's AI did not answer.
	 *
	 * @param int $status The provider's HTTP status, 0 when it did not answer.
	 * @return WP_Error The refusal.
	 */
	private static function unavailable( $status ) {
		if ( 429 === $status || $status >= 500 || 0 === $status ) {
			return self::refuse( 503, __( 'The AI this site pays for is busy. Try again in a minute, or add your own key in AI model settings.', 'open-stall' ) );
		}
		return self::refuse( 503, __( 'The AI this site pays for is not available right now. To keep going, add your own key in AI model settings.', 'open-stall' ) );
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
			// may_start() has checked the origin against the owner's list.
			header( 'Access-Control-Allow-Origin: ' . self::caller_origin() );
			header( 'Vary: Origin' );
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
		$message = '' === self::key() ? $message : str_replace( self::key(), '…', $message );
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
	 * Make a refusal with a message for the visitor.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The message.
	 * @return WP_Error The refusal.
	 */
	private static function refuse( $status, $message ) {
		return new WP_Error( 'open_stall_ai_refused', $message, array( 'status' => $status ) );
	}

	/**
	 * Send this proxy's refusals as short plain text, which the chat shows as written.
	 *
	 * @param bool             $served   Whether the response has been sent.
	 * @param WP_HTTP_Response $response The response.
	 * @param WP_REST_Request  $request  The request.
	 * @return bool Whether the response has been sent.
	 */
	public static function serve_refusal( $served, $response, $request ) {
		$data = $response->get_data();
		if ( $served || 0 !== strpos( $request->get_route(), '/' . self::NAMESPACE_ . '/llm/' ) || ! is_array( $data ) || ! isset( $data['code'], $data['message'] ) || 'open_stall_ai_refused' !== $data['code'] ) {
			return $served;
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo wp_strip_all_tags( $data['message'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/plain, shown as written.
		return true;
	}
}
