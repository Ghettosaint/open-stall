<?php
/**
 * Checks the parts of the AI proxy that protect the shop's key and limits, without
 * WordPress. Run from the repository root: php tests/proxy.test.php
 */

define( 'ABSPATH', __DIR__ );

$options = array( 'agwp_paid_ai_key' => 'sk-ant-secret-key-123456' );
function get_option( $name, $default = false ) {
	global $options;
	return isset( $options[ $name ] ) ? $options[ $name ] : $default;
}
function update_option( $name, $value ) {
	global $options;
	$options[ $name ] = $value;
}
function wp_strip_all_tags( $text ) {
	return strip_tags( $text );
}
function sanitize_text_field( $text ) {
	return trim( $text );
}
function wp_unslash( $value ) {
	return $value;
}

function untrailingslashit( $text ) {
	return rtrim( $text, '/' );
}
function esc_url_raw( $url ) {
	return $url;
}
function home_url( $path = '' ) {
	return 'https://shop.example' . $path;
}
function wp_salt() {
	return 'a salt only this site knows';
}
function __( $text ) {
	return $text;
}

/** Holds what the proxy asks WordPress for. */
class WP_Error {
	public $status;
	public function __construct( $code, $message, $data ) {
		$this->status = $data['status'];
	}
}
class WP_REST_Response {
	public $data;
	public function __construct( $data ) {
		$this->data = $data;
	}
	public function header() {}
}
class WP_AI_Off {
	public static function available() {
		return false;
	}
}
class_alias( 'WP_AI_Off', 'AGWP_WP_AI' );
class AGWP_Settings {
	public static $values = array(
		'paid_ai'             => true,
		'paid_ai_source'      => '',
		'paid_ai_router'      => 'https://provider.example/v1',
		'paid_ai_origins'     => array( 'https://partner.example' ),
		'paid_ai_daily'       => 5,
		'paid_ai_per_visitor' => 3,
	);
	public static function get( $name ) {
		return self::$values[ $name ];
	}
	public static function origin( $url ) {
		return rtrim( $url, '/' );
	}
}
class Fake_Request {
	public $session;
	public function __construct( $session ) {
		$this->session = $session;
	}
	public function get_header() {
		return $this->session;
	}
}
/** A table of counts that adds in one step, as the real query does. */
class Fake_DB {
	public $options = 'wp_options';
	public $counts  = array();
	public $deleted = array();
	public function prepare( $sql, ...$values ) {
		return array( $sql, $values );
	}
	public function esc_like( $text ) {
		return $text;
	}
	public function query( $query ) {
		list( $sql, $values ) = $query;
		if ( 0 === strpos( $sql, 'DELETE' ) ) {
			$this->deleted[] = $values;
			return;
		}
		$this->counts[ $values[0] ] = ( isset( $this->counts[ $values[0] ] ) ? $this->counts[ $values[0] ] : 0 ) + 1;
	}
	public function get_var( $query ) {
		return isset( $this->counts[ $query[1][0] ] ) ? (string) $this->counts[ $query[1][0] ] : null;
	}
}
$wpdb = new Fake_DB();

require dirname( __DIR__ ) . '/plugin/open-stall/includes/class-agwp-proxy.php';

$failed = 0;
function check( $name, $ok ) {
	global $failed;
	echo $ok ? 'ok   ' : 'FAIL ', $name, "\n";
	$failed += $ok ? 0 : 1;
}
function call( $method, ...$args ) {
	$reflection = new ReflectionMethod( 'AGWP_Proxy', $method );
	$reflection->setAccessible( true );
	return $reflection->invoke( null, ...$args );
}

// Address ranges, at their edges.
foreach ( array(
	array( '104.16.0.0', '104.16.0.0/13', true ),
	array( '104.23.255.255', '104.16.0.0/13', true ),
	array( '104.24.0.0', '104.16.0.0/13', false ),
	array( '2a06:98c7:ffff::1', '2a06:98c0::/29', true ),
	array( '2a06:98c8::1', '2a06:98c0::/29', false ),
	array( '104.16.0.1', '2606:4700::/32', false ),
	array( 'not an address', '104.16.0.0/13', false ),
) as $case ) {
	check( "{$case[0]} in {$case[1]}", AGWP_Proxy::in_range( $case[0], $case[1] ) === $case[2] );
}

// A visitor behind Cloudflare counts as themself. Nobody else can pretend to be another.
$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.9';
$_SERVER['REMOTE_ADDR']           = '172.64.1.1';
check( 'Cloudflare reports the visitor', '203.0.113.9' === call( 'visitor_ip' ) );
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
check( 'a made-up Cloudflare header is ignored', '198.51.100.7' === call( 'visitor_ip' ) );

// The owner sees why the provider refused, but never a key.
call( 'remember_error', 401, '{"error":{"message":"invalid key sk-ant-secret-key-123456 or sk-proj-abcdef123456"}}', '' );
$error = $options[ AGWP_Proxy::LAST_ERROR ];
check( 'the status is kept', 401 === $error['status'] );
check( 'the reason is kept', 0 === strpos( $error['message'], 'invalid key' ) );
check( 'keys are blanked', false === strpos( $error['message'], 'secret' ) && false === strpos( $error['message'], 'abcdef' ) );

// One IPv6 network is one visitor, and an IPv4 address written as IPv6 is that address.
unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
$networks = array();
foreach ( array( '2001:db8:1:2::1', '2001:db8:1:2:ffff:1:2:3', '2001:db8:1:3::1', '::ffff:203.0.113.9', '203.0.113.9' ) as $address ) {
	$_SERVER['REMOTE_ADDR'] = $address;
	$networks[]             = call( 'visitor' );
}
check( 'addresses in one /64 are one visitor', $networks[0] === $networks[1] );
check( 'another /64 is another visitor', $networks[0] !== $networks[2] );
check( 'a mapped IPv4 address is the IPv4 visitor', '203.0.113.9' === $networks[3] && $networks[3] === $networks[4] );

// Only a session this server signed for this visitor and this origin opens the AI.
function status( $session ) {
	$answer = AGWP_Proxy::may_chat( new Fake_Request( $session ) );
	return true === $answer ? 200 : $answer->status;
}
$_SERVER['HTTP_ORIGIN'] = 'https://shop.example';
check( 'an allowed page may start a session', true === AGWP_Proxy::may_start() );
$session = AGWP_Proxy::start_session()->data['session'];
check( 'a session opens the AI', 200 === status( $session ) );
check( 'the right Origin alone does not', 401 === status( '' ) );
check( 'a changed signature does not', 401 === status( substr( $session, 0, -1 ) . ( '0' === substr( $session, -1 ) ? '1' : '0' ) ) );
list( $expires, $signature ) = explode( '.', $session );
check( 'a longer life does not', 401 === status( ( $expires + 9999 ) . '.' . $signature ) );
check( 'an old session does not', 401 === status( ( time() - 1 ) . '.' . call( 'sign', time() - 1 ) ) );
$_SERVER['HTTP_ORIGIN'] = 'https://partner.example';
check( 'a session from another allowed site does not', 401 === status( $session ) );
$_SERVER['HTTP_ORIGIN'] = 'https://other.example';
check( 'a site that is not listed cannot start one', 403 === AGWP_Proxy::may_start()->status );
check( 'a site that is not listed cannot use one', 403 === status( $session ) );
unset( $_SERVER['HTTP_ORIGIN'] );
check( 'a call with no Origin is refused', 403 === status( $session ) );
$_SERVER['HTTP_ORIGIN'] = 'https://shop.example';
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
check( 'a session on another network does not', 401 === status( $session ) );
$_SERVER['REMOTE_ADDR']            = '203.0.113.9';
AGWP_Settings::$values['paid_ai'] = false;
check( 'nothing opens while the shop does not pay', 404 === status( $session ) );
AGWP_Settings::$values['paid_ai'] = true;

// The caps: 3 calls a visitor, 5 for the site.
$allowed = array();
foreach ( array( '203.0.113.9', '203.0.113.9', '203.0.113.9', '203.0.113.9', '198.51.100.7', '198.51.100.7', '198.51.100.7' ) as $address ) {
	$_SERVER['REMOTE_ADDR'] = $address;
	$allowed[]              = call( 'count_call' ) ? 1 : 0;
}
check( 'the fourth call of a visitor is refused', array( 1, 1, 1, 0 ) === array_slice( $allowed, 0, 4 ) );
check( 'the sixth call of the site is refused', array( 1, 1, 0 ) === array_slice( $allowed, 4 ) );
check( 'the first call of a day clears earlier days once', 1 === count( $wpdb->deleted ) );
check( 'no address is stored', false === strpos( implode( ' ', array_keys( $wpdb->counts ) ), '203.0' ) );

exit( $failed ? 1 : 0 );
