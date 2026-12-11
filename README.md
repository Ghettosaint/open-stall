# Agentic WP

A WordPress plugin that turns a WordPress or WooCommerce site into an open agentic
website, as defined by the [Worldwide Agentic Web MVP spec](https://github.com/cognizant-ai-labs/agentic-web/blob/main/docs/worldwide_agentic_web_mvp_spec.md).
Working name; built for the Open Agentic Web Challenge.

## What it does now (0.4.0)

- Publishes `agent-manifest.json`, `<network>.network.json`, `links.json`, `agent-mcp.json`,
  `.well-known/nsdeploy.json`, `.well-known/nsdeploy-agent.json` and `bridge/` at the
  site's root, with `Access-Control-Allow-Origin: *` on the JSON files.
- Adds an "Ask <site>" button and panel to every front-end page. The runtime loads on the
  first open. The visitor connects their own AI provider (Otari, OpenRouter or any
  OpenAI-compatible router).
- Two agents: `site_assistant` (front) and `content_librarian`, which searches and reads
  articles and pages.
- Site actions, through the site's own REST API on the same origin:
  `get_site_info`, `search_content`, `read_content`, and with WooCommerce
  `search_products`, `get_cart`, `add_to_cart`, `set_cart_quantity`.
- Asks the visitor before every cart change (spec §3.1), with a dialog that shows the
  product, price and quantity. The runtime is changed for this; see `runtime/CHANGES.txt`.
- Shares its public reads (site info, articles, pages, product search) with every other
  agent site through `bridge/`. Product results carry a `cart_link` that opens the shop's
  own cart with the product added.
- Settings > Agentic WP: what the site publishes, what visitors and other agents can do,
  the settings, and a check that reads the public files the way another agent site does
  and says what to fix.
- Passes `check_partner.mjs` from the agentic-web repo.

## Shop Around

`shopper/` is a static demo site that works for the buyer. Its agent asks every shop
that runs the plugin, after a consent card for each, and compares price and stock in one
table. The buyer follows a cart link and buys on the shop's own site.

## Demo Shop helper

`demo-shop/agwp-demo-shop/` is a small plugin that fills a WooCommerce site with one of
three made-up test shops (Tools > Demo shop). The local blueprints use the same data.

## Install ZIPs

`python dev/build-zips.py` writes `dist/agentic-wp-<version>.zip` and
`dist/agwp-demo-shop-<version>.zip`. Steps for a real host are in `INSTALL.md` (Bulgarian).

## Layout

- `plugin/agentic-wp/` is the plugin. `runtime/` in it comes from the agentic-web repo
  (Apache 2.0); refresh it with `dev/sync-runtime.sh <path to agentic-web checkout>`.
- `dev/` runs a local WordPress with WooCommerce and test content in WordPress Playground.

## Run it locally

Needs Node 22. Playground is pinned to 3.1.52, the last version that runs on Node 22.

```shell
cd dev
npm install
npm run wp
```

Then open http://localhost:9400. Two more test shops and the buyer site:

```shell
npm run wp:linen-clay   # http://localhost:9402
npm run wp:north-loom   # http://localhost:9403
npm run shopper         # http://localhost:8090
``` The site is rebuilt from `dev/blueprint.json` and
`dev/seed.php` on every start, so changes made in wp-admin are lost. Plugin code is
mounted live from `plugin/agentic-wp/`.

Check the published files the way a calling site does:

```shell
node ../upstream-agentic-web/skills/agentify-website/scripts/check_partner.mjs http://localhost:9400/harbor_goods_agents
```
