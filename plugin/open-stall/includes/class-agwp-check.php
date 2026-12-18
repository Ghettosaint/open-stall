<?php
/**
 * Checks the site's public files the way another agent site reads them.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the checks behind the admin page's "Run the check" button. Each item has a
 * status (ok, warn or fail), a label and a plain message that says what to fix. The
 * checks follow scripts/check_partner.mjs in github.com/cognizant-ai-labs/agentic-web.
 */
class AGWP_Check {

	/**
	 * A reply slower than this, in seconds, gets a warning: another site's agent gives
	 * this site's hidden bridge 10 seconds to start, and it loads several files.
	 */
	const SLOW = 2.0;

	/**
	 * Run every check.
	 *
	 * @return array The time and the items.
	 */
	public static function run() {
		$home  = home_url( '/' );
		$name  = AGWP_Network::name();
		$items = array();

		$items[] = self::https( $home );

		$manifest = self::fetch( $home . 'agent-manifest.json' );
		$items[]  = self::json_file( __( 'Manifest', 'open-stall' ), $manifest, true );
		if ( is_array( $manifest['json'] ) ) {
			$listed  = isset( $manifest['json']['networks'][0]['name'] ) ? $manifest['json']['networks'][0]['name'] : '';
			$items[] = $listed === $name
				? self::item( 'ok', __( 'Network name', 'open-stall' ), sprintf( /* translators: %s: network name */ __( 'The manifest lists the network %s.', 'open-stall' ), $name ) )
				: self::item( 'fail', __( 'Network name', 'open-stall' ), __( 'The manifest names another network. A cache plugin may be serving an old copy: empty its cache and run the check again.', 'open-stall' ) );
		}
		$items[] = self::speed( $manifest );

		$network = self::fetch( $home . $name . '.network.json' );
		$items[] = self::json_file( __( 'Network', 'open-stall' ), $network, true );
		if ( is_array( $network['json'] ) && empty( $network['json']['tools'] ) ) {
			$items[] = self::item( 'fail', __( 'Network agents', 'open-stall' ), __( 'The network file has no agents. Deactivate and activate the plugin, then run the check again.', 'open-stall' ) );
		}

		$items[] = self::json_file( 'links.json', self::fetch( $home . 'links.json' ), true );
		$items[] = self::bridge( self::fetch( $home . 'bridge/action-bridge.html' ) );
		$items[] = self::json_file( __( 'Bridge manifest', 'open-stall' ), self::fetch( $home . 'bridge/agent-manifest.json' ), false );
		$items[] = self::script( AGWP_URL . 'runtime/index.js', __( 'Assistant scripts', 'open-stall' ) );
		$items[] = self::script( AGWP_URL . 'runtime/generated/graph.gen.js', __( 'Assistant scripts in subfolders', 'open-stall' ) );
		$items[] = self::script( AGWP_URL . 'assets/site-actions.js?ver=' . AGWP_VERSION, __( 'Site actions', 'open-stall' ) );

		return array(
			'time'  => time(),
			'items' => $items,
		);
	}

	/**
	 * Fetch an address without following redirects, as a browser on another site sees it.
	 *
	 * @param string $url The address.
	 * @return array The status, headers, body, decoded JSON, seconds and any error.
	 */
	public static function fetch( $url ) {
		$start    = microtime( true );
		$response = wp_remote_get(
			add_query_arg( 'agwp_check', wp_generate_password( 6, false ), $url ),
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Origin' => 'https://agent-site-check.invalid',
					'Accept' => 'application/json, text/html, */*',
				),
			)
		);
		$seconds = microtime( true ) - $start;
		if ( is_wp_error( $response ) ) {
			return array(
				'url'     => $url,
				'status'  => 0,
				'error'   => $response->get_error_message(),
				'headers' => array(),
				'body'    => '',
				'json'    => null,
				'seconds' => $seconds,
			);
		}
		$body = wp_remote_retrieve_body( $response );
		return array(
			'url'     => $url,
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'error'   => '',
			'headers' => wp_remote_retrieve_headers( $response ),
			'body'    => $body,
			'json'    => json_decode( $body, true ),
			'seconds' => $seconds,
		);
	}

	/**
	 * Check that the site uses https, which other sites require.
	 *
	 * @param string $home The home address.
	 * @return array The item.
	 */
	private static function https( $home ) {
		$label = __( 'HTTPS', 'open-stall' );
		if ( 'https' === wp_parse_url( $home, PHP_URL_SCHEME ) ) {
			return self::item( 'ok', $label, __( 'The site uses https.', 'open-stall' ) );
		}
		if ( AGWP_Settings::is_local_url( $home ) ) {
			return self::item( 'warn', $label, __( 'This is a site on your own computer. Other sites on the web cannot reach it; use https on a public address.', 'open-stall' ) );
		}
		return self::item( 'fail', $label, __( 'Other agent sites only call sites on https. Turn on an SSL certificate in your hosting panel and change the site address to https:// in Settings > General.', 'open-stall' ) );
	}

	/**
	 * Check one generated JSON file.
	 *
	 * @param string $label The item's label.
	 * @param array  $reply The reply from fetch().
	 * @param bool   $cors  Whether other sites must be able to read it.
	 * @return array The item.
	 */
	private static function json_file( $label, $reply, $cors ) {
		$problem = self::reply_problem( $reply );
		if ( $problem ) {
			return self::item( 'fail', $label, $problem );
		}
		if ( ! is_array( $reply['json'] ) ) {
			return self::item( 'fail', $label, __( 'The file is not valid JSON. Another plugin or the theme may print text into it; turn off debug output (WP_DEBUG_DISPLAY) and try again.', 'open-stall' ) );
		}
		if ( $cors && '*' !== self::header( $reply, 'access-control-allow-origin' ) ) {
			return self::item( 'fail', $label, __( 'Other sites are not allowed to read this file (no Access-Control-Allow-Origin: * header). A cache or security plugin, or the server, removed it. Exclude this address from page caching.', 'open-stall' ) );
		}
		return self::item( 'ok', $label, sprintf( /* translators: %s: address */ __( '%s loads, and other sites can read it.', 'open-stall' ), $reply['url'] ) );
	}

	/**
	 * Check that other sites may load the bridge page in a hidden frame.
	 *
	 * @param array $reply The reply from fetch().
	 * @return array The item.
	 */
	private static function bridge( $reply ) {
		$label   = __( 'Bridge page', 'open-stall' );
		$problem = self::reply_problem( $reply );
		if ( $problem ) {
			return self::item( 'fail', $label, $problem );
		}
		$frame = strtolower( self::header( $reply, 'x-frame-options' ) );
		$csp   = strtolower( self::header( $reply, 'content-security-policy' ) );
		if ( '' !== $frame || false !== strpos( $csp, 'frame-ancestors' ) ) {
			return self::item( 'fail', $label, __( 'The server or a security plugin forbids other sites to load this page in a frame (X-Frame-Options or frame-ancestors). Allow framing for the /bridge/ address only.', 'open-stall' ) );
		}
		if ( false === strpos( $reply['body'], 'action-bridge.js' ) ) {
			return self::item( 'fail', $label, __( 'The page does not load the bridge script. A cache or optimization plugin may have changed it: exclude /bridge/ from it.', 'open-stall' ) );
		}
		return self::item( 'ok', $label, __( 'Other sites can load the bridge page in a hidden frame.', 'open-stall' ) );
	}

	/**
	 * Check that a script file loads as JavaScript, which browsers need for modules.
	 *
	 * @param string $url   The address.
	 * @param string $label The item's label.
	 * @return array The item.
	 */
	private static function script( $url, $label ) {
		$reply   = self::fetch( $url );
		$problem = self::reply_problem( $reply );
		if ( $problem ) {
			return self::item( 'fail', $label, $problem );
		}
		$type = strtolower( self::header( $reply, 'content-type' ) );
		if ( false === strpos( $type, 'javascript' ) ) {
			/* translators: %s: content type the server sent */
			return self::item( 'fail', $label, sprintf( __( 'The server sends this script as "%s". Browsers only run modules sent as JavaScript. Ask your host to serve .js files as text/javascript.', 'open-stall' ), $type ) );
		}
		return self::item( 'ok', $label, __( 'Loads as JavaScript.', 'open-stall' ) );
	}

	/**
	 * Warn when the manifest is slow.
	 *
	 * @param array $reply The manifest reply.
	 * @return array The item.
	 */
	private static function speed( $reply ) {
		$label = __( 'Speed', 'open-stall' );
		/* translators: %s: seconds */
		$took = sprintf( __( 'The manifest took %s seconds.', 'open-stall' ), number_format_i18n( $reply['seconds'], 1 ) );
		if ( $reply['seconds'] > self::SLOW ) {
			return self::item( 'warn', $label, $took . ' ' . __( 'Other sites\' agents wait for this, and give your bridge 10 seconds to start. Faster hosting or fewer heavy plugins help.', 'open-stall' ) );
		}
		return self::item( 'ok', $label, $took );
	}

	/**
	 * Describe what is wrong with a reply, or return "" when it is a 200.
	 *
	 * @param array $reply The reply from fetch().
	 * @return string The problem, in plain words.
	 */
	private static function reply_problem( $reply ) {
		if ( $reply['error'] ) {
			/* translators: 1: address, 2: error */
			return sprintf( __( 'The site could not read %1$s from itself: %2$s. Some hosts block a site from calling itself; if the address opens in your browser, this item may be fine.', 'open-stall' ), $reply['url'], $reply['error'] );
		}
		if ( $reply['status'] >= 300 && $reply['status'] < 400 ) {
			$to = self::header( $reply, 'location' );
			/* translators: 1: address, 2: address it redirects to */
			return sprintf( __( '%1$s redirects to %2$s. Agent sites do not follow redirects across addresses. Make the site address in Settings > General the same as the address visitors use (with or without www).', 'open-stall' ), $reply['url'], $to );
		}
		if ( 200 !== $reply['status'] ) {
			/* translators: 1: address, 2: status code */
			return sprintf( __( '%1$s answers with HTTP %2$d. Check that the plugin is active and that no other plugin uses this address.', 'open-stall' ), $reply['url'], $reply['status'] );
		}
		return '';
	}

	/**
	 * Read one header from a reply.
	 *
	 * @param array  $reply The reply from fetch().
	 * @param string $name  The header, in lowercase.
	 * @return string The value, or "".
	 */
	private static function header( $reply, $name ) {
		$headers = $reply['headers'];
		if ( is_object( $headers ) && isset( $headers[ $name ] ) ) {
			$value = $headers[ $name ];
		} elseif ( is_array( $headers ) && isset( $headers[ $name ] ) ) {
			$value = $headers[ $name ];
		} else {
			return '';
		}
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	}

	/**
	 * Build one result item.
	 *
	 * @param string $status  ok, warn or fail.
	 * @param string $label   The label.
	 * @param string $message What it means and what to do.
	 * @return array The item.
	 */
	private static function item( $status, $label, $message ) {
		return array(
			'status'  => $status,
			'label'   => $label,
			'message' => $message,
		);
	}
}
