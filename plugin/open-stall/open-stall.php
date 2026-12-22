<?php
/**
 * Plugin Name:       Open Stall
 * Plugin URI:        https://github.com/Ghettosaint/open-stall
 * Description:       Opens your WooCommerce shop or WordPress site to AI agents, and gives it its own assistant. Every cart change waits for the visitor's yes.
 * Author:            Deyan Georgiev
 * Author URI:        https://tororank.com/
 * Version:           0.8.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       open-stall
 * Domain Path:       /languages
 *
 * The browser runtime in runtime/ is from github.com/cognizant-ai-labs/agentic-web,
 * under the Apache License 2.0 (runtime/LICENSE.txt).
 */

defined( 'ABSPATH' ) || exit;

define( 'AGWP_VERSION', '0.8.0' );
define( 'AGWP_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGWP_URL', plugin_dir_url( __FILE__ ) );

require_once AGWP_DIR . 'includes/class-agwp-settings.php';
require_once AGWP_DIR . 'includes/class-agwp-network.php';
require_once AGWP_DIR . 'includes/class-agwp-router.php';
require_once AGWP_DIR . 'includes/class-agwp-mount.php';
require_once AGWP_DIR . 'includes/class-agwp-check.php';
require_once AGWP_DIR . 'includes/class-agwp-wp-ai.php';
require_once AGWP_DIR . 'includes/class-agwp-proxy.php';
require_once AGWP_DIR . 'includes/class-agwp-admin.php';

AGWP_Router::init();
AGWP_Mount::init();
AGWP_Proxy::init();
if ( is_admin() ) {
	AGWP_Admin::init();
}
