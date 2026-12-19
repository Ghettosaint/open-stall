# Install Open Stall and the demo

## Open Stall on your own shop

1. Download the ZIPs from the
   [latest release](https://github.com/Ghettosaint/open-stall/releases/latest), or build
   them with `python dev/build-zips.py`. They go to `dist/`.
2. In Settings > General, check that both addresses are the same `https://` address.
   If one has `www` and the other does not, other sites cannot find your agent.
3. In Settings > Permalinks, choose "Post name".
4. With WooCommerce, open WooCommerce > Settings > Site visibility and choose "Live".
   Agents cannot read a shop in "Coming soon" mode.
5. Upload and activate `open-stall-<version>.zip` in Plugins > Add New > Upload Plugin.
6. In Settings > Open Stall, press "Run the check" and fix what it lists.

Visitors now see an "Ask" button. They connect their own AI provider, or you pay for them.

### Pay for your visitors' AI

1. Make a key at your provider, only for this, with a spending limit.
2. In Settings > Open Stall, under "Pay for visitors' AI", paste the key and turn it on.
3. Fill in the provider's address and a small model that can call tools, such as
   `https://api.anthropic.com/v1` with `claude-haiku-5-5`.
4. Set the daily limits. One question to the shop's own assistant uses a few model calls.
   One comparison on Shop Around uses about nine.

If the provider refuses a call, the reason shows in red on the same page.

### Let another site fill the cart

In Settings > Open Stall > Advanced, add the site's address to the list of sites that may
ask. The visitor still confirms every product in your shop's window.

## The three demo shops

Each shop needs its own WordPress with WooCommerce.

1. Upload and activate the parent theme `agwp-shop`, then one of `agwp-harbor`,
   `agwp-linen` and `agwp-north`.
2. Upload and activate `agwp-demo-shop-<version>.zip`.
3. In Tools > Demo shop, choose the shop and press "Create the demo content".
4. Install Open Stall as above.

You can delete the helper plugin afterwards. The products and pages stay.

## Shop Around

Shop Around is a static site. Extract `shop-around.zip` into the folder of a site with
HTTPS. The `.htaccess` file sets the headers on Apache. On another server, send
`Access-Control-Allow-Origin: *` with the JSON files.

To try one more shop, use "Add another shop" on the page. It is kept only in your browser.
To list your own shops for everyone, change three files:

- `site-actions.js`: the list of shops on the page.
- `shop_around.network.json`: the shops' network addresses in the front agent's `tools`,
  and their names in `link_labels`.
- `agent-manifest.json`: the shops' addresses in `allowed_peers`, and the AI address in
  `llm_router`.

A cache such as Cloudflare keeps `.js` and `.css` files for a day. After a change, raise
`?v=` in `index.html`, `site.js` and `agent-manifest.json`. A test checks that they match.
