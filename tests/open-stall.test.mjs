// Checks the plugin's browser code: what it shares with other sites, and the cart window.
// Run from the repository root: node --test "tests/*.test.mjs"
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import { FakeElement, installDom } from "./fake-dom.mjs";

const PLUGIN = new URL("../plugin/open-stall/", import.meta.url);
const VERSION = readFileSync(new URL("open-stall.php", PLUGIN), "utf8").match(/Version:\s+(\S+)/)[1];
const CALLER = "https://shoparound.example";

installDom();
globalThis.agwpConfig = {
  siteName: "Test Shop",
  restRoot: "https://shop.example/wp-json/",
  cartCallers: [CALLER],
  shop: { cartUrl: "https://shop.example/cart/", checkoutUrl: "https://shop.example/checkout/" },
};
// The same ?ver= as the plugin's own imports, so the tests and the plugin share one module.
const { SiteApi, SiteActions } = await import(new URL(`assets/site-actions.js?ver=${VERSION}`, PLUGIN));
const { CartWindow } = await import(new URL(`assets/cart-window.js?ver=${VERSION}`, PLUGIN));
const { registerActions } = await import(new URL(`assets/bridge-actions.js?ver=${VERSION}`, PLUGIN));

/**
 * List the actions another site can call.
 */
function sharedActions() {
  const found = {};
  registerActions({ register: (action) => { found[action.name] = action; } });
  return found;
}

/**
 * Stand in for the shop's Store API.
 *
 * :param product: Fields to change on the product.
 * :return: The requests made.
 */
function fakeStore(product = {}) {
  const calls = [];
  const prices = { price: "1500", currency_minor_unit: 2, currency_prefix: "$", currency_suffix: "" };
  SiteApi.request = async (route, options = {}) => {
    calls.push({ route, ...options });
    if (route.startsWith("wc/store/v1/products/")) {
      return { name: "Linen hand towel, oat", prices, is_purchasable: true, is_in_stock: true, images: [], ...product };
    }
    // The visitor already had other things in the cart: 7 items, $199.00.
    return { items_count: 7, totals: { total_price: "19900", currency_minor_unit: 2, currency_prefix: "$" } };
  };
  return calls;
}

/**
 * Open the cart window and return it with the pending result.
 */
async function openWindow(args = { product_id: 18, quantity: 2 }) {
  document.body.children = [];
  const result = CartWindow.start(args, { callerOrigin: CALLER });
  for (let i = 0; i < 20 && !document.body.children.length; i += 1) {
    await new Promise((resolve) => setTimeout(resolve, 1));
  }
  const main = document.body.children.find((node) => node instanceof FakeElement);
  const button = (label) => main.all((node) => node.tagName === "BUTTON").find((node) => node.textContent.startsWith(label));
  return { main, button, result };
}

test("other sites get reads of public data, and nothing that reads or changes the cart", () => {
  const found = sharedActions();
  for (const name of ["get_cart", "add_to_cart", "set_cart_quantity"]) {
    assert.equal(found[name], undefined, name);
  }
  for (const [name, action] of Object.entries(found)) {
    if (name !== "send_to_cart") {
      assert.equal(action.effect, "read", name);
      assert.deepEqual(action.callerOrigins, ["*"], name);
    }
  }
});

test("only the sites the owner listed can ask for the cart, in the shop's own window", () => {
  const action = sharedActions().send_to_cart;
  assert.deepEqual(action.callerOrigins, [CALLER]);
  assert.equal(action.effect, "write");
  assert.equal(action.confirmsInWindow, true);
});

test("no site can ask for the cart until the owner lists one", () => {
  const before = globalThis.agwpConfig.cartCallers;
  globalThis.agwpConfig.cartCallers = [];
  assert.equal(sharedActions().send_to_cart, undefined);
  globalThis.agwpConfig.cartCallers = before;
});

test("nothing is added before the visitor's click", async () => {
  const calls = fakeStore();
  const { main, button, result } = await openWindow();
  assert.match(main.textContent, /asked Test Shop to add this for you/);
  assert.match(main.textContent, /Total before shipping: \$30\.00/);
  assert.deepEqual(calls.filter((call) => call.method === "POST"), []);
  button("Cancel").click();
  assert.equal((await result).ok, false);
  assert.deepEqual(calls.filter((call) => call.method === "POST"), []);
});

test("after the click the other site learns what was added, not what else is in the cart", async () => {
  const calls = fakeStore();
  const { button, result } = await openWindow();
  await button("Add to my Test Shop cart").click();
  const reply = await result;
  assert.equal(reply.ok, true);
  assert.equal(reply.added_total, "$30.00");
  assert.deepEqual(calls.find((call) => call.method === "POST").body, { id: 18, quantity: 2 });
  assert.doesNotMatch(JSON.stringify(reply), /199|items_count|cart_total/);
});

test("a sold-out product opens no window", async () => {
  fakeStore({ is_in_stock: false });
  document.body.children = [];
  const reply = await CartWindow.start({ product_id: 18, quantity: 1 }, { callerOrigin: CALLER });
  assert.equal(reply.ok, false);
  assert.match(reply.reason, /sold out/);
  assert.equal(document.body.children.length, 0);
});

test("the runtime copies ask the visitor before every write", () => {
  for (const file of ["../plugin/open-stall/runtime/runner.js", "../shopper/runtime-0fcb116-3/runner.js"]) {
    const text = readFileSync(new URL(file, import.meta.url), "utf8");
    assert.equal(text.match(/effect !== "read".*Changed by Open Stall/g)?.length, 2, file);
  }
});

/**
 * Stand in for a site with Bulgarian pages at its root and English ones under /en/.
 *
 * :param language: The page's language, or "" for the bridge.
 * :return: The requests made.
 */
function fakeBilingualSite(language) {
  Object.assign(globalThis.agwpConfig, {
    language,
    languages: [
      { slug: "bg", name: "Български", home: "https://shop.example/" },
      { slug: "en", name: "English", home: "https://shop.example/en/" },
    ],
  });
  const calls = [];
  const rows = [
    { id: 1, title: "Цени", path: "pricing/" },
    { id: 2, title: "Prices", path: "en/prices/" },
    { id: 3, title: "Доставка", path: "dostavka/" },
    { id: 4, title: "Delivery", path: "en/delivery/" },
  ];
  SiteApi.request = async (route, options = {}) => {
    calls.push({ route, ...options });
    if (route === "wp/v2/search") {
      return rows.map((row) => ({ id: row.id, title: row.title, url: `https://shop.example/${row.path}`, subtype: "page" }));
    }
    if (route === "wp/v2/pages") {
      const wanted = options.query.include?.split(",").map(Number);
      return rows.filter((row) => !wanted || wanted.includes(row.id)).map((row) => ({
        id: row.id, title: { rendered: row.title }, link: `https://shop.example/${row.path}`, content: { rendered: `<p>Text ${row.id}</p>` },
      }));
    }
    return { name: "Test", description: "", home: "https://shop.example" };
  };
  return calls;
}

test("a page in one language gets that language's pages and policies", async () => {
  for (const [language, ids, policy] of [["bg", [1, 3], "Доставка"], ["en", [2, 4], "Delivery"]]) {
    fakeBilingualSite(language);
    const info = await SiteActions.siteInfo({});
    assert.deepEqual(info.pages.map((page) => page.id), ids);
    assert.deepEqual(info.policies.map((page) => page.title), [policy]);
  }
});

test("search puts the page's language first and still shows the other", async () => {
  fakeBilingualSite("en");
  const { results } = await SiteActions.searchContent({ query: "price" });
  assert.deepEqual(results.map((item) => item.id), [2, 4, 1, 3]);
});

test("another site's agent sees every language", async () => {
  fakeBilingualSite("");
  assert.equal((await SiteActions.siteInfo({})).pages.length, 4);
});

test("the site info never downloads the text of every page", async () => {
  const calls = fakeBilingualSite("bg");
  await SiteActions.siteInfo({});
  for (const call of calls.filter((item) => /content/.test(item.query?._fields || ""))) {
    assert.equal(call.query.include, "3");
  }
});

/**
 * Stand in for a shop's AI proxy that gives sessions.
 *
 * :param options: known: the sessions it accepts. status: what /session answers.
 * :return: The requests made and the function that puts fetch back.
 */
function fakeProxy({ known = new Set(), status = 200 } = {}) {
  const calls = [];
  const real = globalThis.fetch;
  let made = 0;
  globalThis.fetch = async (url, init = {}) => {
    const session = init.headers?.["X-Open-Stall-Session"];
    calls.push({ url, session, authorization: init.headers?.Authorization });
    if (url.endsWith("/session")) {
      made += 1;
      known.add(`s${made}`);
      return new Response(JSON.stringify({ session: `s${made}` }), { status });
    }
    const ok = status === 404 || known.has(session);
    return new Response(ok ? "data: [DONE]\n\n" : "This chat has expired.", { status: ok ? 200 : 401 });
  };
  return { calls, known, restore: () => { globalThis.fetch = real; } };
}

test("Site-paid AI: calls at the same moment share one session, and a lapsed one is renewed", async () => {
  const { FundedSession } = await import(new URL("runtime/funded-session.js", PLUGIN));
  const proxy = fakeProxy();
  const router = "https://a.example/llm";
  globalThis.location = { origin: "https://a.example" };
  const ask = () => FundedSession.fetch(router, `${router}/chat/completions`, { method: "POST", headers: { "Content-Type": "application/json" } });
  try {
    await Promise.all([ask(), ask()]);
    assert.deepEqual(proxy.calls.map((call) => call.session), [undefined, "s1", "s1"]);
    proxy.known.clear();
    const answers = await Promise.all([ask(), ask()]);
    assert.deepEqual(answers.map((answer) => answer.status), [200, 200]);
    assert.equal(proxy.calls.filter((call) => call.url.endsWith("/session")).length, 2);
  } finally {
    delete globalThis.location;
    proxy.restore();
  }
});

test("Site-paid AI on another site: a session is started only when that site's AI asks", async () => {
  const { FundedSession } = await import(new URL("runtime/funded-session.js", PLUGIN));
  const router = "https://c.example/llm";
  const ask = () => FundedSession.fetch(router, `${router}/chat/completions`, { method: "POST", headers: {} });
  const proxy = fakeProxy();
  globalThis.location = { origin: "https://page.example" };
  try {
    const answers = await Promise.all([ask(), ask()]);
    assert.deepEqual(answers.map((answer) => answer.status), [200, 200]);
    assert.ok(proxy.calls[0].url.endsWith("/chat/completions"));
    assert.equal(proxy.calls.filter((call) => call.url.endsWith("/session")).length, 1);
    const before = proxy.calls.length;
    assert.equal((await ask()).status, 200);
    assert.equal(proxy.calls.length, before + 1);
  } finally {
    delete globalThis.location;
    proxy.restore();
  }
});

test("Site-paid AI: a router without sessions works as before", async () => {
  const { FundedSession } = await import(new URL("runtime/funded-session.js", PLUGIN));
  const proxy = fakeProxy({ status: 404 });
  const router = "https://b.example/llm";
  try {
    globalThis.location = { origin: "https://b.example" };
    for (let i = 0; i < 2; i += 1) {
      assert.equal((await FundedSession.fetch(router, `${router}/chat/completions`, { headers: {} })).status, 200);
    }
    assert.equal(proxy.calls.filter((call) => call.url.endsWith("/session")).length, 1);
  } finally {
    delete globalThis.location;
    proxy.restore();
  }
});

test("A visitor's own key goes to their provider with no session", async () => {
  const { LlmClient } = await import(new URL("runtime/llm.js", PLUGIN));
  const proxy = fakeProxy({ status: 404 });
  try {
    await new LlmClient({ baseUrl: "https://provider.example/v1", apiKey: "visitor-key" }).chat({ model: "m", messages: [] });
    assert.deepEqual(proxy.calls, [{ url: "https://provider.example/v1/chat/completions", session: undefined, authorization: "Bearer visitor-key" }]);
  } finally {
    proxy.restore();
  }
});
