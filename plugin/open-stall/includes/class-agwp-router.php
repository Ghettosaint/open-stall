<?php
/**
 * Serves the open agentic website's public files at the site's root.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers requests for the published files before WordPress builds a page.
 *
 * The runtime finds everything from the site base: the manifest, the network, links.json,
 * the bridge and its own modules. So they are served at the root, generated or read from
 * this plugin's folder. This runs early on "init", before redirect_canonical and before
 * page caches can wrap the reply.
 */
class AGWP_Router {

	/**
	 * Content types of the served files.
	 */
	const TYPES = array(
		'json' => 'application/json; charset=utf-8',
		'html' => 'text/html; charset=utf-8',
	);

	/**
	 * Whether the files already wait for the AI providers' keys.
	 *
	 * @var bool
	 */
	private static $waited = false;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_serve' ), 0 );
	}

	/**
	 * Serve the request when it asks for one of the published files, then stop.
	 */
	public static function maybe_serve() {
		// WordPress gives its AI Client the providers' keys at priority 20. When the shop pays
		// through it, the files are built after that, or they would say that nobody pays.
		if ( doing_action( 'init' ) && ! self::$waited && AGWP_Settings::get( 'paid_ai' ) && 'wordpress' === AGWP_Proxy::source() ) {
			self::$waited = true;
			add_action( 'init', array( __CLASS__, 'maybe_serve' ), 21 );
			return;
		}
		$path = self::request_path();
		if ( null === $path ) {
			return;
		}
		$json = self::generated( $path );
		if ( null !== $json ) {
			self::send_json( $json );
		}
		if ( 'bridge/action-bridge.html' === $path ) {
			self::send_bridge();
		}
	}

	/**
	 * Return the request's path relative to the site's home, or null for other methods.
	 *
	 * @return string|null The path without a leading slash, such as "agent-manifest.json".
	 */
	public static function request_path() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method && 'OPTIONS' !== $method ) {
			return null;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( 0 !== strpos( $path, $home ) ) {
			return null;
		}
		return rawurldecode( substr( $path, strlen( $home ) ) );
	}

	/**
	 * Build a generated file for this path.
	 *
	 * @param string $path The request path.
	 * @return array|null The file's data, or null when the path is not a generated file.
	 */
	public static function generated( $path ) {
		switch ( $path ) {
			case 'agent-manifest.json':
				return AGWP_Network::manifest();
			case AGWP_Network::name() . '.network.json':
				return AGWP_Network::network();
			case 'links.json':
				return AGWP_Network::links();
			case 'agent-mcp.json':
			case '.well-known/nsdeploy-agent.json':
				return AGWP_Network::agent_mcp();
			case '.well-known/nsdeploy.json':
				return AGWP_Network::linking();
			case 'bridge/agent-manifest.json':
				return AGWP_Network::bridge_manifest();
		}
		return null;
	}

	/**
	 * Send headers every published file shares, and drop ones that break the runtime.
	 *
	 * @param string $type The content type.
	 * @param bool   $cors Whether other sites may read the file.
	 */
	private static function send_headers( $type, $cors ) {
		// Caching and security plugins may have queued headers already.
		header_remove( 'X-Frame-Options' );
		header_remove( 'Content-Security-Policy' );
		header_remove( 'Set-Cookie' );
		status_header( 200 );
		header( 'Content-Type: ' . $type );
		header( 'X-Content-Type-Options: nosniff' );
		// The files follow the settings, so browsers and caches must check again.
		header( 'Cache-Control: no-cache' );
		if ( $cors ) {
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Access-Control-Allow-Methods: GET, HEAD, OPTIONS' );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/**
	 * Send a generated JSON file, readable by any site, and stop.
	 *
	 * @param array $data The data.
	 */
	private static function send_json( $data ) {
		self::send_headers( self::TYPES['json'], true );
		if ( 'OPTIONS' !== self::method() && 'HEAD' !== self::method() ) {
			echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		exit;
	}

	/**
	 * Send the action bridge page and stop. Other agent sites load it in a hidden frame.
	 * It reads bridge/agent-manifest.json next to its own address, and loads the bridge
	 * script from the runtime in this plugin's folder. Framing must stay allowed.
	 */
	private static function send_bridge() {
		self::send_headers( self::TYPES['html'], false );
		if ( 'HEAD' === self::method() || 'OPTIONS' === self::method() ) {
			exit;
		}
		$script = AGWP_URL . 'runtime/action-bridge.js?ver=' . AGWP_VERSION;
		?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>Action bridge</title>
<?php
// A bare page for a hidden frame: no theme, no wp_head(), so nothing can be enqueued here.
wp_print_inline_script_tag( AGWP_Mount::config_script() );
wp_print_script_tag(
	array(
		'type' => 'module',
		'src'  => esc_url( $script ),
	)
);
?>
</head>
<body></body>
</html>
		<?php
		exit;
	}

	/**
	 * Return the request method.
	 *
	 * @return string The method in capitals.
	 */
	private static function method() {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	}
}
