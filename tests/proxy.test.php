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

exit( $failed ? 1 : 0 );
