# Open Stall

Open Stall is a WordPress plugin. It opens a WooCommerce shop to AI shoppers.

Today a shop's chatbot only talks to people who are already on the shop's site. With
Open Stall, any shopping agent on the web can ask the shop what it sells, what it costs,
if it is in stock and how returns work. The shop answers from its own catalog. The
visitor buys on the shop's own site.

We also built Shop Around, a neutral site that works for the buyer. You ask once. It asks
three shops, shows their offers side by side and can have the shop you pick
put the product in your cart.

Both follow the [Worldwide Agentic Web MVP spec](https://github.com/cognizant-ai-labs/agentic-web/blob/main/docs/worldwide_agentic_web_mvp_spec.md).
They were built for the Open Agentic Web Challenge.

Watch it in 100 seconds: [Open Stall on YouTube](https://youtu.be/eNXq696jb2I).

## Try it

No AI key and no account needed. The demo pays for the AI, within a daily limit.

1. Open [shoparound.tororank.com](https://shoparound.tororank.com/).
2. Ask: "I need two linen hand towels under 25 dollars each. Who has them in stock?"
3. Allow each shop on its card. The offers show up on the page.
4. Write: "Put the cheapest one in my cart." The shop opens its own window. Nothing is
   added until you click there.

You can also ask each shop on its own site: [Harbor Goods](https://harbor.tororank.com/),
[Linen and Clay](https://linen.tororank.com/) and [North Loom](https://north.tororank.com/).
Each one is a separate WordPress install. The shops and products are made up, and nothing
is sold or shipped.

To see the shop owner's side, [open a private copy of Harbor Goods](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Ghettosaint/open-stall/main/playground/blueprint.json).
It runs in your browser with [WordPress Playground](https://wordpress.org/playground/) and
needs no sign-up. You can run the plugin's check, change a price and look at the files it
publishes.

![Three offers side by side on Shop Around](docs/screens/shop-around-board.jpg)

## How it works

```mermaid
sequenceDiagram
    actor V as Visitor
    participant A as Shop Around's agent<br>(in the visitor's browser)
    participant S as A shop's agent<br>(loaded from the shop)
    participant W as The shop's own window
    V->>A: Two linen hand towels under $25?
    A->>V: May I contact this shop? (one card for each shop)
    V->>A: Allow
    A->>S: Product, quantity, price limit
    S->>S: Searches the shop's live catalog
    S->>A: Price, stock, photo, returns
    A->>V: Offers side by side
    V->>A: Put the cheapest one in my cart
    A->>S: Add 2 of product 18
    S->>W: Opens on the shop's address
    W->>V: Add this to your cart? $30.00
    V->>W: Yes
    W->>A: Added, $30.00
```

The agents run in the visitor's browser and call an AI model over the web. There is no
central server, no paid ranking and no platform fee. A shop is found by its address, the way a web page is.

### Add any shop

Shop Around is not limited to the three demo shops. Under the shop cards a visitor can type
the address of any shop with an open agent, on any platform. The page reads the shop's
public files once to check them. The shop is kept only in that visitor's browser, up to two
at a time, and each question still waits for a yes on a card. A link such as
`https://shoparound.tororank.com/?add=shop.example` fills the address in.

### Tested with other people's sites

- [Mandate Desk](https://jm-03.github.io/mandate-desk/), another contest entry, asked all
  three demo shops for sealed bids on December 18, 2026. Its agent got their prices through
  the plugin's bridge with no change on our side. The result is in
  [its evidence file](https://github.com/JM-03/mandate-desk/blob/main/EVIDENCE.md) and in
  [issue #1](https://github.com/Ghettosaint/open-stall/issues/1).
- Shop Around asked two shops we did not make, added by address, on December 18 and 19:
  [Rumah Arny](https://kasirku.trade/toko/rumah-arny), a shop in Indonesia, and
  [VoltParts](https://voltparts-agentic.vercel.app/), a demo parts shop. Both answered with
  their own products, prices and stock.

## What the plugin does

- Publishes the files agents look for: `agent-manifest.json`, the shop's agent network,
  `links.json` and the action bridge. They are made from the shop's settings, so the
  owner writes no code.
- Adds an "Ask" button with the shop's own assistant to every page. It can search
  products, read articles and policies, and change the cart after a yes.
- Lets every agent on the web read public data: products, prices, stock, articles and
  policies.
- Lets only the sites the owner lists ask for a product to be added to the cart.
- Can pay for visitors' AI through a small proxy on the shop's server. The AI is the
  provider connected in WordPress 7.0 or newer, or one the owner sets by address and key.
  The key stays on the server. Each call needs a short session the server signs. There is
  a daily limit for the shop and one for each visitor.
- Checks itself. "Run the check" reads the public files the way another site does and
  says what to fix, such as a cache or a security plugin that blocks them.

![The shop's own window asks before anything is added](docs/screens/cart-window.jpg)

## Who can do what

| | Visitor on the shop's site | Any agent site | An agent site the owner lists |
|---|---|---|---|
| Search products, prices, stock, policies | Yes | Yes | Yes |
| See what is in the cart | Yes | No | No |
| Change the cart | After a yes in a dialog | No | Only adds, after the visitor's click in the shop's window |
| Place an order or pay | On the shop's checkout page | No | No |

After a listed site adds a product, it learns what was added and the price of that. It
does not learn what else is in the cart.

## Install it on your shop

You need WordPress 6.5 or newer, PHP 7.4 or newer, HTTPS and "Post name" permalinks.
WooCommerce is optional. Without it the assistant answers from your articles and pages.

1. Download the `open-stall` ZIP from the
   [latest release](https://github.com/Ghettosaint/open-stall/releases/latest).
2. In WordPress, open Plugins > Add New > Upload Plugin, and upload the ZIP.
3. Open Settings > Open Stall and press "Run the check".

The longer guide, with the demo shops and Shop Around, is in [docs/install.md](docs/install.md).

## Call a shop from your own agent site

To try a shop without writing anything, add its address on
[Shop Around](https://shoparound.tororank.com/#add-shop).

Every shop that runs Open Stall has a network address, such as
`https://harbor.tororank.com/harbor_goods_agents`. Add it to your front agent's `tools`
and its origin to `allowed_peers`. Reads work at once. For the cart, ask the shop's owner
to list your site in Settings > Open Stall > Advanced.

[`shopper/`](shopper/) is a full example. It is a static site with no build step.

## What is in this repo

- `plugin/open-stall/` is the plugin.
- `shopper/` is Shop Around.
- `demo-shop/` is a helper plugin that fills a WooCommerce site with one of the three
  demo shops.
- `themes/` has the demo shops' themes.
- `dev/` runs WordPress on your computer and builds the ZIPs.
- `tests/` has the tests.

## Work on it

You need Node 22 and Python 3. WordPress runs in WordPress Playground, so you need no
database and no PHP.

```shell
cd dev
npm install
npm run wp              # Harbor Goods,    http://localhost:9400
npm run wp:linen-clay   # Linen and Clay,  http://localhost:9402
npm run wp:north-loom   # North Loom,      http://localhost:9403
npm run shopper         # Shop Around,     http://localhost:8090
```

`npm run shopper` uses the static server from a checkout of
[agentic-web](https://github.com/cognizant-ai-labs/agentic-web) in `../upstream-agentic-web`.
Each local shop is rebuilt on every start, so changes made in wp-admin are lost.

Run the tests from the repository root:

```shell
node --test "tests/*.test.mjs"
php tests/proxy.test.php
```

To update the browser runtime, run `dev/sync-runtime.sh <path to agentic-web>`. It copies
the runtime and makes the changes listed in `plugin/open-stall/runtime/CHANGES.txt`. The
main one: the visitor is asked before every change, not only before ones that cannot be
undone.

## Known limits

- The browser waits about three minutes for the click in the shop's window. After that
  the visitor has to ask again.
- The limit per visitor goes by IP address, so people in one office share it.
- With the provider connected in WordPress, an answer appears all at once. Its AI Client
  cannot send the words one by one.
- The agent cannot add products with choices, such as size or color. The visitor picks
  those on the product's page.
- We have not tested it with WordPress cache and security plugins yet.

## Licenses

Open Stall, Shop Around, the demo helper and the themes are under the GNU GPL, version 3
or later ([LICENSE](LICENSE)). The browser runtime is from
[cognizant-ai-labs/agentic-web](https://github.com/cognizant-ai-labs/agentic-web), under
the Apache License 2.0, with our changes listed in its folder. The fonts are under the SIL
Open Font License, with the text next to each font. The product and hero photos were made
with AI.
