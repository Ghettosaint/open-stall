<?php
/**
 * Removes the plugin's settings, the saved AI key and the last results when the plugin is
 * deleted. The daily counts expire by themselves within a day.
 *
 * @package OpenStall
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'agwp_settings' );
delete_option( 'agwp_paid_ai_key' );
delete_option( 'agwp_paid_ai_last_error' );
delete_transient( 'agwp_last_check' );
