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
const { SiteApi } = await import(new URL(`assets/site-actions.js?ver=${VERSION}`, PLUGIN));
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
  for (const file of ["../plugin/open-stall/runtime/runner.js", "../shopper/runtime-0fcb116-2/runner.js"]) {
    const text = readFileSync(new URL(file, import.meta.url), "utf8");
    assert.equal(text.match(/effect !== "read".*Changed by Open Stall/g)?.length, 2, file);
  }
});
