// Checks the Shop Around site: its published files agree with each other, and its board.
// Run from the repository root: node --test "tests/*.test.mjs"
import assert from "node:assert/strict";
import { existsSync, readFileSync, readdirSync } from "node:fs";
import test from "node:test";
import { installDom } from "./fake-dom.mjs";

const SITE = new URL("../shopper/", import.meta.url);
const read = (name) => readFileSync(new URL(name, SITE), "utf8");
const json = (name) => JSON.parse(read(name));
const runtime = readdirSync(SITE).find((name) => name.startsWith("runtime-"));
const { validate_network: validate } = await import(new URL(`${runtime}/generated/validation.gen.js`, SITE));

const page = installDom(["#board", "#board-offers", "#board-request", "#board-summary"]);
const { SHOPS, Board, registerActions } = await import(new URL("site-actions.js", SITE));
const actions = {};
registerActions({ register: (action) => { actions[action.name] = action; } });

const OFFER = { shop: "Linen and Clay", product_id: 18, product: "Linen hand towel, oat", price: 15, currency: "USD", in_stock: true, cart_link: "https://shop.example/cart/?add-to-cart=18", image: "https://shop.example/towel.webp" };

test("the network file is valid", () => {
  assert.deepEqual(validate(json("shop_around.network.json")), []);
});

test("the agent asks every listed shop, and each shop is an allowed peer", () => {
  const tools = json("shop_around.network.json").tools[0].tools;
  const peers = json("agent-manifest.json").allowed_peers;
  for (const shop of SHOPS) {
    assert.ok(tools.includes(shop.network), `${shop.name} is missing from the agent's tools`);
    assert.ok(peers.includes(new URL(shop.network).origin), `${shop.name} is not an allowed peer`);
  }
});

test("every page action is registered, published and given to the agent", () => {
  const network = json("shop_around.network.json");
  const published = json("agent-manifest.json").actions.agentTools;
  assert.deepEqual(Object.keys(actions).sort(), [...published].sort());
  for (const name of published) {
    assert.ok(network.tools[0].tools.includes(`website_${name}`), name);
    assert.ok(network.tools.some((tool) => tool.toolbox === `website_${name}`), name);
  }
});

test("no page action changes data", () => {
  for (const action of Object.values(actions)) {
    assert.equal(action.effect, "read");
  }
});

test("a visitor's own key never goes to the address the site pays for", () => {
  const router = json("agent-manifest.json").llm_router;
  assert.equal(router.publisher_funded, true);
  assert.notEqual(router.byok_router, router.base_url);
});

test("every versioned file has the same version, so a cache never mixes two releases", () => {
  const text = read("index.html") + read("site.js") + read("agent-manifest.json");
  const versions = new Set([...text.matchAll(/\.(?:js|css)\?v=([\d.]+)/g)].map((match) => match[1]));
  assert.equal(versions.size, 1, [...versions].join(", "));
  assert.ok(read("site.js").includes(`./${runtime}/index.js`));
  assert.ok(existsSync(new URL(`${runtime}/index.js`, SITE)));
});

test("get_offers says so when nothing was compared yet", () => {
  Board.current = null;
  assert.equal(actions.get_offers.execute().ok, false);
});

test("get_offers gives back the exact product the board shows", () => {
  assert.deepEqual(actions.show_offers.execute({ request: "hand towels", offers: [OFFER] }), { ok: true, shown: 1 });
  const { ok, offers } = actions.get_offers.execute();
  assert.equal(ok, true);
  assert.equal(offers[0].product, "Linen hand towel, oat");
  assert.equal(offers[0].product_id, 18);
  assert.match(page["#board-offers"].textContent, /15\.00 USD/);
});

test("the board drops links that are not http or https, and the buy link of a sold-out offer", () => {
  assert.equal(Board.safeUrl("javascript:alert(1)"), "");
  assert.equal(Board.safeUrl("data:text/html,x"), "");
  actions.show_offers.execute({ request: "x", offers: [{ ...OFFER, in_stock: false, url: "javascript:alert(1)" }] });
  assert.deepEqual(page["#board-offers"].all((node) => node.tagName === "A"), []);
  assert.match(page["#board-offers"].textContent, /Sold out/);
});
