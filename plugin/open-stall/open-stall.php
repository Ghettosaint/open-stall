<?php
/**
 * Plugin Name:       Open Stall
 * Description:       Makes your WordPress or WooCommerce shop an open stall on the agentic web: shoppers' AI agents can find your products, prices and stock, visitors can ask your own assistant, and every cart change waits for the visitor's yes.
 * Version:           0.6.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       open-stall
 *
 * The browser runtime in runtime/ is from github.com/cognizant-ai-labs/agentic-web,
 * under the Apache License 2.0 (runtime/LICENSE.txt).
 */

defined( 'ABSPATH' ) || exit;

define( 'AGWP_VERSION', '0.6.1' );
define( 'AGWP_DIR', plugin_dir_path( __FILE__ ) );
define( 'AGWP_URL', plugin_dir_url( __FILE__ ) );

require_once AGWP_DIR . 'includes/class-agwp-settings.php';
require_once AGWP_DIR . 'includes/class-agwp-network.php';
require_once AGWP_DIR . 'includes/class-agwp-router.php';
require_once AGWP_DIR . 'includes/class-agwp-mount.php';
require_once AGWP_DIR . 'includes/class-agwp-check.php';
require_once AGWP_DIR . 'includes/class-agwp-proxy.php';
require_once AGWP_DIR . 'includes/class-agwp-admin.php';

AGWP_Router::init();
AGWP_Mount::init();
AGWP_Proxy::init();
if ( is_admin() ) {
	AGWP_Admin::init();
}
