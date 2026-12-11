<?php
/**
 * The plugin's page in wp-admin: what the site publishes, a check of the public files,
 * and the settings.
 *
 * @package AgenticWP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds Settings > Agentic WP.
 */
class AGWP_Admin {

	/**
	 * The page's slug.
	 */
	const PAGE = 'agentic-wp';

	/**
	 * The transient that keeps the last check's results for the next page load.
	 */
	const CHECK_TRANSIENT = 'agwp_last_check';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_agwp_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'update_option_' . AGWP_Settings::OPTION, array( __CLASS__, 'purge_caches' ) );
		add_action( 'add_option_' . AGWP_Settings::OPTION, array( __CLASS__, 'purge_caches' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AGWP_DIR . 'agentic-wp.php' ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the page under Settings.
	 */
	public static function menu() {
		add_options_page( __( 'Agentic WP', 'agentic-wp' ), __( 'Agentic WP', 'agentic-wp' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links The plugin's links.
	 * @return string[] The links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'agentic-wp' ) . '</a>' );
		return $links;
	}

	/**
	 * Return the page's address.
	 *
	 * @param array $args Extra query arguments.
	 * @return string The address.
	 */
	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Register the option, so options.php saves it through sanitize().
	 */
	public static function register() {
		register_setting(
			'agwp',
			AGWP_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Clean the posted settings and report refused values on the page.
	 *
	 * @param mixed $input The posted values.
	 * @return array The clean settings.
	 */
	public static function sanitize( $input ) {
		static $reported = array();
		$errors = array();
		$clean  = AGWP_Settings::sanitize( $input, $errors );
		foreach ( $errors as $message ) {
			// WordPress may run this twice on the first save; report each message once.
			if ( isset( $reported[ $message ] ) ) {
				continue;
			}
			$reported[ $message ] = true;
			add_settings_error( AGWP_Settings::OPTION, 'agwp_' . md5( $message ), $message, 'warning' );
		}
		return $clean;
	}

	/**
	 * Empty the page caches of common caching plugins, so other sites get the new
	 * manifest and network at once.
	 */
	public static function purge_caches() {
		wp_cache_flush();
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'sg_cachepress_purge_cache' );
	}

	/**
	 * Run the check from the page's button, keep the results, and go back to the page.
	 */
	public static function handle_check() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot run this check.', 'agentic-wp' ), 403 );
		}
		check_admin_referer( 'agwp_check' );
		set_transient( self::CHECK_TRANSIENT, AGWP_Check::run(), HOUR_IN_SECONDS );
		wp_safe_redirect( self::url( array( 'checked' => 1 ) ) . '#agwp-check' );
		exit;
	}

	/**
	 * Print the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = AGWP_Settings::all();
		$home     = home_url( '/' );
		$network  = AGWP_Network::name();
		$results  = get_transient( self::CHECK_TRANSIENT );
		?>
<div class="wrap agwp-admin">
	<h1><?php esc_html_e( 'Agentic WP', 'agentic-wp' ); ?></h1>
	<?php // WordPress prints the settings messages itself on pages under Settings. ?>

	<p class="agwp-lead"><?php esc_html_e( 'This site is an open agentic website. Visitors can ask its assistant, and AI agents of other sites can search its public pages and products, the way search engines read your pages.', 'agentic-wp' ); ?></p>

	<h2><?php esc_html_e( 'What this site publishes', 'agentic-wp' ); ?></h2>
	<table class="widefat striped agwp-facts">
		<tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Agent network address', 'agentic-wp' ); ?></th>
				<td><code><?php echo esc_html( $home . $network ); ?></code><br><span class="description"><?php esc_html_e( 'Other agent sites call your assistant by this address.', 'agentic-wp' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Public files', 'agentic-wp' ); ?></th>
				<td>
					<a href="<?php echo esc_url( $home . 'agent-manifest.json' ); ?>" target="_blank" rel="noopener">agent-manifest.json</a>,
					<a href="<?php echo esc_url( $home . $network . '.network.json' ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $network . '.network.json' ); ?></a>,
					<a href="<?php echo esc_url( $home . 'links.json' ); ?>" target="_blank" rel="noopener">links.json</a>,
					<a href="<?php echo esc_url( $home . 'bridge/agent-manifest.json' ); ?>" target="_blank" rel="noopener">bridge/agent-manifest.json</a>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Visitors on this site can', 'agentic-wp' ); ?></th>
				<td><?php echo esc_html( self::describe_tools( AGWP_Network::agent_tools() ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Other agents can', 'agentic-wp' ); ?></th>
				<td>
					<?php
					if ( $settings['share_reads'] ) {
						echo esc_html( self::describe_tools( AGWP_Network::shared_tools() ) );
						echo '<br><span class="description">' . esc_html__( 'Only what your public pages already show. They never see a visitor\'s cart, and they cannot change anything here.', 'agentic-wp' ) . '</span>';
					} else {
						esc_html_e( 'Nothing. Sharing is off, so other agents can only read your assistant\'s description.', 'agentic-wp' );
					}
					?>
				</td>
			</tr>
		</tbody>
	</table>

	<h2 id="agwp-check"><?php esc_html_e( 'Check', 'agentic-wp' ); ?></h2>
	<p><?php esc_html_e( 'Reads your public files the way another agent site does, and says what to fix. Run it after you change hosting, caching or security plugins.', 'agentic-wp' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="agwp_check">
		<?php wp_nonce_field( 'agwp_check' ); ?>
		<?php submit_button( __( 'Run the check', 'agentic-wp' ), 'secondary', 'submit', false ); ?>
	</form>
		<?php
		if ( is_array( $results ) ) {
			self::render_results( $results );
		}
		?>

	<h2><?php esc_html_e( 'Settings', 'agentic-wp' ); ?></h2>
	<form method="post" action="options.php">
		<?php settings_fields( 'agwp' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="agwp-site-name"><?php esc_html_e( 'Name agents use', 'agentic-wp' ); ?></label></th>
				<td><input type="text" id="agwp-site-name" class="regular-text" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[site_name]" value="<?php echo esc_attr( $settings['site_name'] ); ?>" maxlength="80"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Assistant button', 'agentic-wp' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[show_launcher]" value="1" <?php checked( $settings['show_launcher'] ); ?>> <?php esc_html_e( 'Show the "Ask" button on the site\'s pages', 'agentic-wp' ); ?></label>
				<p class="description"><?php esc_html_e( 'When it is off, other agents can still reach your site.', 'agentic-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Share with other agents', 'agentic-wp' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[share_reads]" value="1" <?php checked( $settings['share_reads'] ); ?>> <?php esc_html_e( 'Let any agent site search my public articles, pages and products', 'agentic-wp' ); ?></label>
				<p class="description"><?php esc_html_e( 'Turn it off and shopping agents cannot find or compare your products.', 'agentic-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-queries"><?php esc_html_e( 'Sample questions', 'agentic-wp' ); ?></label></th>
				<td><textarea id="agwp-queries" class="large-text" rows="5" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[sample_queries]" placeholder="<?php echo esc_attr( implode( "\n", AGWP_Network::default_sample_queries() ) ); ?>"><?php echo esc_textarea( implode( "\n", $settings['sample_queries'] ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, up to 8. Visitors and other agents see them. Leave empty to use the ones shown.', 'agentic-wp' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-color"><?php esc_html_e( 'Button color', 'agentic-wp' ); ?></label></th>
				<td><input type="color" id="agwp-color" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[theme_primary]" value="<?php echo esc_attr( $settings['theme_primary'] ); ?>"></td>
			</tr>
		</table>

		<details class="agwp-advanced">
			<summary><?php esc_html_e( 'Advanced', 'agentic-wp' ); ?></summary>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="agwp-network"><?php esc_html_e( 'Network name', 'agentic-wp' ); ?></label></th>
					<td><input type="text" id="agwp-network" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[network_name]" value="<?php echo esc_attr( $settings['network_name'] ); ?>" pattern="[a-z][a-z0-9_]{2,63}">
					<p class="description"><?php esc_html_e( 'Part of your agent network address. If you change it, sites that already call you must update their link.', 'agentic-wp' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-model"><?php esc_html_e( 'Default AI model', 'agentic-wp' ); ?></label></th>
					<td><input type="text" id="agwp-model" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[model]" value="<?php echo esc_attr( $settings['model'] ); ?>">
					<p class="description"><?php esc_html_e( 'Used when a visitor does not pick one. Visitors use their own AI key, so this site pays nothing for the AI.', 'agentic-wp' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-router"><?php esc_html_e( 'AI router address', 'agentic-wp' ); ?></label></th>
					<td><input type="url" id="agwp-router" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[router]" value="<?php echo esc_attr( $settings['router'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-peers"><?php esc_html_e( 'Agent sites this site may call', 'agentic-wp' ); ?></label></th>
					<td><textarea id="agwp-peers" class="large-text code" rows="3" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[allowed_peers]" placeholder="https://partner.example"><?php echo esc_textarea( implode( "\n", $settings['allowed_peers'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One site address per line. Your assistant asks the visitor before it contacts any of them. Leave empty if you call no other sites.', 'agentic-wp' ); ?></p></td>
				</tr>
			</table>
		</details>
		<?php submit_button(); ?>
	</form>
</div>
<style>
.agwp-admin .agwp-lead { max-width: 760px; font-size: 14px; }
.agwp-admin .agwp-facts { max-width: 960px; }
.agwp-admin .agwp-facts th { width: 220px; font-weight: 600; }
.agwp-admin .agwp-results { max-width: 960px; margin-top: 12px; }
.agwp-admin .agwp-results td:first-child { width: 28px; text-align: center; font-weight: 700; }
.agwp-admin .agwp-ok { color: #00733b; }
.agwp-admin .agwp-warn { color: #996800; }
.agwp-admin .agwp-fail { color: #b32d2e; }
.agwp-admin .agwp-advanced { max-width: 960px; margin-top: 8px; }
.agwp-admin .agwp-advanced summary { cursor: pointer; font-weight: 600; }
</style>
		<?php
	}

	/**
	 * Turn action names into a short plain list.
	 *
	 * @param string[] $tools The action names.
	 * @return string The list.
	 */
	private static function describe_tools( $tools ) {
		$labels = array(
			'get_site_info'     => __( 'read the site\'s name and main pages', 'agentic-wp' ),
			'search_content'    => __( 'search articles and pages', 'agentic-wp' ),
			'read_content'      => __( 'read an article or page', 'agentic-wp' ),
			'search_products'   => __( 'search products, prices and stock', 'agentic-wp' ),
			'get_cart'          => __( 'see their own cart', 'agentic-wp' ),
			'add_to_cart'       => __( 'add to their cart (they confirm first)', 'agentic-wp' ),
			'set_cart_quantity' => __( 'change their cart (they confirm first)', 'agentic-wp' ),
		);
		$out = array();
		foreach ( $tools as $tool ) {
			$out[] = isset( $labels[ $tool ] ) ? $labels[ $tool ] : $tool;
		}
		return ucfirst( implode( ', ', $out ) ) . '.';
	}

	/**
	 * Print the check's results.
	 *
	 * @param array $results The results from AGWP_Check::run().
	 */
	private static function render_results( $results ) {
		$marks = array(
			'ok'   => array( '✓', 'agwp-ok', __( 'Passed', 'agentic-wp' ) ),
			'warn' => array( '!', 'agwp-warn', __( 'Warning', 'agentic-wp' ) ),
			'fail' => array( '✗', 'agwp-fail', __( 'Failed', 'agentic-wp' ) ),
		);
		$failed = count( wp_list_filter( $results['items'], array( 'status' => 'fail' ) ) );
		?>
	<p>
		<?php
		/* translators: %s: date and time of the check */
		echo esc_html( sprintf( __( 'Last check: %s.', 'agentic-wp' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $results['time'] ) ) );
		echo ' ';
		echo esc_html( $failed ? __( 'Other agent sites cannot use this site until the failed items are fixed.', 'agentic-wp' ) : __( 'Other agent sites can call this site.', 'agentic-wp' ) );
		?>
	</p>
	<table class="widefat striped agwp-results">
		<tbody>
		<?php foreach ( $results['items'] as $item ) : ?>
			<?php $mark = $marks[ $item['status'] ]; ?>
			<tr>
				<td class="<?php echo esc_attr( $mark[1] ); ?>"><span aria-hidden="true"><?php echo esc_html( $mark[0] ); ?></span><span class="screen-reader-text"><?php echo esc_html( $mark[2] ); ?></span></td>
				<td><strong><?php echo esc_html( $item['label'] ); ?></strong><br><?php echo esc_html( $item['message'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
		<?php
	}
}
