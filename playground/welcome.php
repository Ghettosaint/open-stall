<?php
/**
 * Plugin Name: Open Stall demo guide
 * Description: Shows what to try on the Open Stall page of the one-click demo. Only
 * playground/blueprint.json installs it.
 */

defined( 'ABSPATH' ) || exit;

// Open on the Open Stall page, not on WooCommerce's welcome page.
add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );

/**
 * "Run the check" reads the site's own public files. Inside WordPress Playground PHP cannot
 * reach the site's address, but the browser can. So here the browser reads the files and
 * sends what it got with the form, and the plugin's check judges those replies as usual.
 */
add_filter(
	'pre_http_request',
	function ( $reply, $args, $url ) {
		if ( ! isset( $_POST['open_stall_replies'], $_POST['action'] ) || 'agwp_check' !== $_POST['action'] || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- handle_check() verifies the nonce first.
			return $reply;
		}
		$replies = json_decode( wp_unslash( $_POST['open_stall_replies'] ), true ); // phpcs:ignore WordPress.Security
		$address = remove_query_arg( 'agwp_check', $url );
		if ( ! isset( $replies[ $address ] ) ) {
			return $reply;
		}
		$got = $replies[ $address ];
		// The check times each reply, so take as long as the browser did.
		usleep( (int) min( 10000000, 1000 * (int) $got['ms'] ) );
		return array(
			'headers'  => (array) $got['headers'],
			'body'     => (string) $got['body'],
			'response' => array(
				'code'    => (int) $got['status'],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

/**
 * Return the addresses the check reads, as AGWP_Check::run() builds them.
 *
 * @return string[] The addresses.
 */
function open_stall_demo_addresses() {
	$home = home_url( '/' );
	return array(
		$home . 'agent-manifest.json',
		$home . AGWP_Network::name() . '.network.json',
		$home . 'links.json',
		$home . 'bridge/action-bridge.html',
		$home . 'bridge/agent-manifest.json',
		AGWP_URL . 'runtime/index.js',
		AGWP_URL . 'runtime/generated/graph.gen.js',
		AGWP_URL . 'assets/site-actions.js?ver=' . AGWP_VERSION,
	);
}

add_action(
	'admin_footer-settings_page_open-stall',
	function () {
		?>
<script>
(() => {
	const addresses = <?php echo wp_json_encode( open_stall_demo_addresses() ); ?>;
	const form = document.querySelector('form input[name="action"][value="agwp_check"]')?.form;
	if (!form) return;
	form.addEventListener("submit", async (event) => {
		event.preventDefault();
		const replies = {};
		for (const address of addresses) {
			const start = performance.now();
			try {
				const response = await fetch(address, { cache: "no-store", credentials: "omit" });
				const body = await response.text();
				replies[address] = {
					status: response.status,
					headers: Object.fromEntries(response.headers),
					// Scripts are only checked for their type, so their text stays here.
					body: /javascript/.test(response.headers.get("content-type") || "") ? "" : body,
					ms: Math.round(performance.now() - start),
				};
			} catch {
				// Not sent: the check then reports that the file could not be read.
			}
		}
		const field = document.createElement("input");
		field.type = "hidden";
		field.name = "open_stall_replies";
		field.value = JSON.stringify(replies);
		form.append(field);
		HTMLFormElement.prototype.submit.call(form);
	}, { once: true });
})();
</script>
		<?php
	}
);

add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_open-stall' !== $screen->id ) {
			return;
		}
		$product = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'title'       => 'Linen hand towel, natural',
				'numberposts' => 1,
			)
		);
		$edit = $product ? get_edit_post_link( $product[0]->ID ) : admin_url( 'edit.php?post_type=product' );
		?>
<div class="notice notice-info">
	<p><strong>You are the owner of this shop.</strong> This is a private copy of the demo shop Harbor Goods. It runs only in your browser, so change anything you like.</p>
	<ol>
		<li>See "What this site publishes" below. The plugin made all of it. Nobody wrote code for this shop.</li>
		<li>Press "Run the check". It reads the public files and says what to fix. In this copy your browser reads them.</li>
		<li><a href="<?php echo esc_url( $edit ); ?>">Change a price</a>. Agents read the live catalog, so they get the new price at once.</li>
		<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Open the shop</a>. To chat with its assistant, use the <a href="https://harbor.tororank.com/" target="_blank" rel="noopener">live Harbor Goods</a>. It needs no AI key. Do not paste a key into this copy: all Playground sites share one web address.</li>
	</ol>
</div>
		<?php
	}
);
