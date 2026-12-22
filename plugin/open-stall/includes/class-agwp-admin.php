<?php
/**
 * The plugin's page in wp-admin: what the site publishes, a check of the public files,
 * and the settings.
 *
 * @package OpenStall
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds Settings > Open Stall.
 */
class AGWP_Admin {

	/**
	 * The page's slug.
	 */
	const PAGE = 'open-stall';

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
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_agwp_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'update_option_' . AGWP_Settings::OPTION, array( __CLASS__, 'purge_caches' ) );
		add_action( 'add_option_' . AGWP_Settings::OPTION, array( __CLASS__, 'purge_caches' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AGWP_DIR . 'open-stall.php' ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the page under Settings.
	 */
	public static function menu() {
		add_options_page( __( 'Open Stall', 'open-stall' ), __( 'Open Stall', 'open-stall' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Load the page's stylesheet.
	 *
	 * @param string $hook The admin page being shown.
	 */
	public static function enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			wp_enqueue_style( 'agwp-admin', AGWP_URL . 'assets/admin.css', array(), AGWP_VERSION );
		}
	}

	/**
	 * Suggest a paragraph for the site's privacy policy, under Settings > Privacy.
	 */
	public static function privacy_text() {
		wp_add_privacy_policy_content(
			'Open Stall',
			wp_kses_post(
				'<p>' . __( 'This site has an AI assistant. When you use it, your messages and the public pages and products it reads are sent to an AI provider. If you add your own AI key, they go from your browser straight to the provider you chose, and the key stays in your browser. If this site pays for the AI, they go through this site to its AI provider, and the site keeps a daily count for your IP address, stored as a hash, for one day. The site does not store your messages.', 'open-stall' ) . '</p>'
			)
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param string[] $links The plugin's links.
	 * @return string[] The links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'open-stall' ) . '</a>' );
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
		// The provider key lives in its own option and is never printed back.
		if ( is_array( $input ) && ! empty( $input['paid_ai_key_remove'] ) ) {
			delete_option( 'agwp_paid_ai_key' );
		} elseif ( is_array( $input ) && ! empty( $input['paid_ai_key_new'] ) ) {
			update_option( 'agwp_paid_ai_key', trim( sanitize_text_field( wp_unslash( $input['paid_ai_key_new'] ) ) ), false );
		}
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
			wp_die( esc_html__( 'You cannot run this check.', 'open-stall' ), 403 );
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
	<h1><?php esc_html_e( 'Open Stall', 'open-stall' ); ?></h1>
	<?php // WordPress prints the settings messages itself on pages under Settings. ?>

	<p class="agwp-lead"><?php esc_html_e( 'This site is an open agentic website. Visitors can ask its assistant, and AI agents of other sites can search its public pages and products, the way search engines read your pages.', 'open-stall' ); ?></p>

	<h2><?php esc_html_e( 'What this site publishes', 'open-stall' ); ?></h2>
	<table class="widefat striped agwp-facts">
		<tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Agent network address', 'open-stall' ); ?></th>
				<td><code><?php echo esc_html( $home . $network ); ?></code><br><span class="description"><?php esc_html_e( 'Other agent sites call your assistant by this address.', 'open-stall' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Public files', 'open-stall' ); ?></th>
				<td>
					<a href="<?php echo esc_url( $home . 'agent-manifest.json' ); ?>" target="_blank" rel="noopener">agent-manifest.json</a>,
					<a href="<?php echo esc_url( $home . $network . '.network.json' ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $network . '.network.json' ); ?></a>,
					<a href="<?php echo esc_url( $home . 'links.json' ); ?>" target="_blank" rel="noopener">links.json</a>,
					<a href="<?php echo esc_url( $home . 'bridge/agent-manifest.json' ); ?>" target="_blank" rel="noopener">bridge/agent-manifest.json</a>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Visitors on this site can', 'open-stall' ); ?></th>
				<td><?php echo esc_html( self::describe_tools( AGWP_Network::agent_tools() ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Other agents can', 'open-stall' ); ?></th>
				<td>
					<?php
					if ( $settings['share_reads'] ) {
						echo esc_html( self::describe_tools( AGWP_Network::shared_tools() ) );
						$note = empty( $settings['cart_callers'] )
							? __( 'Only what your public pages already show. They never see a visitor\'s cart, and they cannot change anything here.', 'open-stall' )
							: __( 'They read only what your public pages already show and never see a visitor\'s cart. The sites you listed under "Advanced" can ask to add a product, and only the visitor\'s own click in your shop\'s window adds it.', 'open-stall' );
						echo '<br><span class="description">' . esc_html( $note ) . '</span>';
					} else {
						esc_html_e( 'Nothing. Sharing is off, so other agents can only read your assistant\'s description.', 'open-stall' );
					}
					?>
				</td>
			</tr>
		</tbody>
	</table>

	<h2 id="agwp-check"><?php esc_html_e( 'Check', 'open-stall' ); ?></h2>
	<p><?php esc_html_e( 'Reads your public files the way another agent site does, and says what to fix. Run it after you change hosting, caching or security plugins.', 'open-stall' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="agwp_check">
		<?php wp_nonce_field( 'agwp_check' ); ?>
		<?php submit_button( __( 'Run the check', 'open-stall' ), 'secondary', 'submit', false ); ?>
	</form>
		<?php
		if ( is_array( $results ) ) {
			self::render_results( $results );
		}
		?>

	<h2><?php esc_html_e( 'Settings', 'open-stall' ); ?></h2>
	<form method="post" action="options.php">
		<?php settings_fields( 'agwp' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="agwp-site-name"><?php esc_html_e( 'Name agents use', 'open-stall' ); ?></label></th>
				<td><input type="text" id="agwp-site-name" class="regular-text" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[site_name]" value="<?php echo esc_attr( $settings['site_name'] ); ?>" maxlength="80"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Assistant button', 'open-stall' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[show_launcher]" value="1" <?php checked( $settings['show_launcher'] ); ?>> <?php esc_html_e( 'Show the "Ask" button on the site\'s pages', 'open-stall' ); ?></label>
				<p class="description"><?php esc_html_e( 'When it is off, other agents can still reach your site.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Share with other agents', 'open-stall' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[share_reads]" value="1" <?php checked( $settings['share_reads'] ); ?>> <?php esc_html_e( 'Let any agent site search my public articles, pages and products', 'open-stall' ); ?></label>
				<p class="description"><?php esc_html_e( 'Turn it off and shopping agents cannot find or compare your products.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-queries"><?php esc_html_e( 'Sample questions', 'open-stall' ); ?></label></th>
				<td><textarea id="agwp-queries" class="large-text" rows="5" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[sample_queries]" placeholder="<?php echo esc_attr( implode( "\n", AGWP_Network::default_sample_queries() ) ); ?>"><?php echo esc_textarea( implode( "\n", $settings['sample_queries'] ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, up to 8. Visitors and other agents see them. Leave empty to use the ones shown.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-color"><?php esc_html_e( 'Button color', 'open-stall' ); ?></label></th>
				<td><input type="color" id="agwp-color" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[theme_primary]" value="<?php echo esc_attr( $settings['theme_primary'] ); ?>"></td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Pay for visitors\' AI (optional)', 'open-stall' ); ?></h2>
		<p class="description" style="max-width:760px"><?php esc_html_e( 'Most shoppers have no AI key of their own. Turn this on and your shop pays for their chats through its own server, with the daily limits below, so anyone can ask your assistant. Shoppers who add their own key use it instead.', 'open-stall' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Shop pays for AI', 'open-stall' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai]" value="1" <?php checked( $settings['paid_ai'] ); ?>> <?php esc_html_e( 'Visitors can chat without a key', 'open-stall' ); ?></label>
				<p class="description"><?php echo esc_html( AGWP_Proxy::enabled() ? __( 'On: the manifest points to this site\'s AI proxy.', 'open-stall' ) : __( 'Off, or the provider or the model below is not set yet.', 'open-stall' ) ); ?></p>
				<?php if ( AGWP_Proxy::enabled() && '' !== AGWP_Proxy::last_error() ) : ?>
				<p class="agwp-error"><?php echo esc_html( AGWP_Proxy::last_error() ); ?></p>
				<?php endif; ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'AI provider', 'open-stall' ); ?></th>
				<td><fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'AI provider', 'open-stall' ); ?></legend>
				<label><input type="radio" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_source]" value="wordpress" <?php checked( AGWP_Proxy::source(), 'wordpress' ); ?> <?php disabled( ! AGWP_WP_AI::available() ); ?>> <?php esc_html_e( 'The one connected in WordPress', 'open-stall' ); ?></label>
				<p class="description">
				<?php
				if ( ! AGWP_WP_AI::available() ) {
					esc_html_e( 'Needs WordPress 7.0 or newer, with AI allowed on this site.', 'open-stall' );
				} else {
					echo esc_html( AGWP_WP_AI::ready() ? __( 'A provider is connected. WordPress keeps its key.', 'open-stall' ) : __( 'No provider is connected yet.', 'open-stall' ) );
					?>
					<a href="<?php echo esc_url( admin_url( 'options-connectors.php' ) ); ?>"><?php esc_html_e( 'Open Settings > Connectors', 'open-stall' ); ?></a>
					<?php
				}
				?>
				</p>
				<label><input type="radio" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_source]" value="address" <?php checked( AGWP_Proxy::source(), 'address' ); ?>> <?php esc_html_e( 'Another one, by address and key', 'open-stall' ); ?></label>
				<p class="description"><?php esc_html_e( 'For a provider WordPress has no connector for, and for answers that appear word by word.', 'open-stall' ); ?></p>
				</fieldset></td>
			</tr>
			<tr class="agwp-own-provider">
				<th scope="row"><label for="agwp-paid-key"><?php esc_html_e( 'Provider API key', 'open-stall' ); ?></label></th>
				<td><input type="password" id="agwp-paid-key" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_key_new]" value="" placeholder="<?php echo esc_attr( AGWP_Proxy::key() ? __( 'A key is saved. Type a new one to replace it.', 'open-stall' ) : __( 'Paste a key with a spending limit', 'open-stall' ) ); ?>">
				<?php if ( AGWP_Proxy::key() ) : ?>
				<label style="margin-left:8px"><input type="checkbox" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_key_remove]" value="1"> <?php esc_html_e( 'Remove the saved key', 'open-stall' ); ?></label>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Kept on your server only, never shown to visitors. Set a spending limit on the key at your provider too.', 'open-stall' ); ?></p></td>
			</tr>
			<tr class="agwp-own-provider">
				<th scope="row"><label for="agwp-paid-router"><?php esc_html_e( 'Provider address', 'open-stall' ); ?></label></th>
				<td><input type="url" id="agwp-paid-router" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_router]" value="<?php echo esc_attr( $settings['paid_ai_router'] ); ?>">
				<p class="description"><?php esc_html_e( 'The base address of any provider that takes the OpenAI format. Your provider\'s documentation gives it.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-paid-model"><?php esc_html_e( 'Model', 'open-stall' ); ?></label></th>
				<td><input type="text" id="agwp-paid-model" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_model]" value="<?php echo esc_attr( $settings['paid_ai_model'] ); ?>" placeholder="<?php echo esc_attr( $settings['model'] ); ?>">
				<p class="description"><?php esc_html_e( 'The only model the proxy calls, by the name your provider uses. Pick a small, cheap one that supports tool calls, such as claude-haiku-5-5 from Anthropic.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Daily limits', 'open-stall' ); ?></th>
				<td><label><input type="number" min="0" max="100000" class="small-text" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_daily]" value="<?php echo esc_attr( $settings['paid_ai_daily'] ); ?>"> <?php esc_html_e( 'model calls a day for the whole site', 'open-stall' ); ?></label><br>
				<label><input type="number" min="0" max="10000" class="small-text" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_per_visitor]" value="<?php echo esc_attr( $settings['paid_ai_per_visitor'] ); ?>"> <?php esc_html_e( 'model calls a day per visitor (by IP address)', 'open-stall' ); ?></label>
				<p class="description"><?php esc_html_e( 'One question uses several calls. When a limit is reached, visitors see a short message and can add their own key.', 'open-stall' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="agwp-paid-origins"><?php esc_html_e( 'Other sites that may use it', 'open-stall' ); ?></label></th>
				<td><textarea id="agwp-paid-origins" class="large-text code" rows="2" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[paid_ai_origins]" placeholder="https://partner.example"><?php echo esc_textarea( implode( "\n", (array) $settings['paid_ai_origins'] ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Usually empty: only your own pages use it. List a site here only if you also pay for its visitors.', 'open-stall' ); ?></p></td>
			</tr>
		</table>

		<details class="agwp-advanced">
			<summary><?php esc_html_e( 'Advanced', 'open-stall' ); ?></summary>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="agwp-network"><?php esc_html_e( 'Network name', 'open-stall' ); ?></label></th>
					<td><input type="text" id="agwp-network" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[network_name]" value="<?php echo esc_attr( $settings['network_name'] ); ?>" pattern="[a-z][a-z0-9_]{2,63}">
					<p class="description"><?php esc_html_e( 'Part of your agent network address. If you change it, sites that already call you must update their link.', 'open-stall' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-model"><?php esc_html_e( 'Default AI model', 'open-stall' ); ?></label></th>
					<td><input type="text" id="agwp-model" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[model]" value="<?php echo esc_attr( $settings['model'] ); ?>">
					<p class="description"><?php esc_html_e( 'Used when a visitor does not pick one. Visitors use their own AI key, so this site pays nothing for the AI.', 'open-stall' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-router"><?php esc_html_e( 'AI router address', 'open-stall' ); ?></label></th>
					<td><input type="url" id="agwp-router" class="regular-text code" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[router]" value="<?php echo esc_attr( $settings['router'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-cart-callers"><?php esc_html_e( 'Agent sites that may fill a cart here', 'open-stall' ); ?></label></th>
					<td><textarea id="agwp-cart-callers" class="large-text code" rows="3" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[cart_callers]" placeholder="https://shoparound.example"><?php echo esc_textarea( implode( "\n", (array) $settings['cart_callers'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One site address per line. Their assistants may put a product in a visitor\'s cart here: a window opens on your shop, and only the visitor\'s click adds it. Leave empty to share only reads.', 'open-stall' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="agwp-peers"><?php esc_html_e( 'Agent sites this site may call', 'open-stall' ); ?></label></th>
					<td><textarea id="agwp-peers" class="large-text code" rows="3" name="<?php echo esc_attr( AGWP_Settings::OPTION ); ?>[allowed_peers]" placeholder="https://partner.example"><?php echo esc_textarea( implode( "\n", $settings['allowed_peers'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One site address per line. Your assistant asks the visitor before it contacts any of them. Leave empty if you call no other sites.', 'open-stall' ); ?></p></td>
				</tr>
			</table>
		</details>
		<?php submit_button(); ?>
	</form>
</div>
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
			'get_site_info'     => __( 'read the site\'s name and main pages', 'open-stall' ),
			'search_content'    => __( 'search articles and pages', 'open-stall' ),
			'read_content'      => __( 'read an article or page', 'open-stall' ),
			'search_products'   => __( 'search products, prices and stock', 'open-stall' ),
			'get_cart'          => __( 'see their own cart', 'open-stall' ),
			'add_to_cart'       => __( 'add to their cart (they confirm first)', 'open-stall' ),
			'set_cart_quantity' => __( 'change their cart (they confirm first)', 'open-stall' ),
			'send_to_cart'      => __( 'put a product in a visitor\'s cart here, only after the visitor confirms in your shop\'s window', 'open-stall' ),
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
			'ok'   => array( '✓', 'agwp-ok', __( 'Passed', 'open-stall' ) ),
			'warn' => array( '!', 'agwp-warn', __( 'Warning', 'open-stall' ) ),
			'fail' => array( '✗', 'agwp-fail', __( 'Failed', 'open-stall' ) ),
		);
		$failed = count( wp_list_filter( $results['items'], array( 'status' => 'fail' ) ) );
		?>
	<p>
		<?php
		/* translators: %s: date and time of the check */
		echo esc_html( sprintf( __( 'Last check: %s.', 'open-stall' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $results['time'] ) ) );
		echo ' ';
		echo esc_html( $failed ? __( 'Other agent sites cannot use this site until the failed items are fixed.', 'open-stall' ) : __( 'Other agent sites can call this site.', 'open-stall' ) );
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
