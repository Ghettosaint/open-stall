<?php
/**
 * Removes the plugin's settings, the saved AI key and the last results when the plugin is
 * deleted, with the daily counts of the AI proxy.
 *
 * @package OpenStall
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'agwp_settings' );
delete_option( 'agwp_paid_ai_key' );
delete_option( 'agwp_paid_ai_last_error' );
delete_transient( 'agwp_last_check' );

require_once __DIR__ . '/includes/class-agwp-proxy.php';
AGWP_Proxy::delete_counts();
