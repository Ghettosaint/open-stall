// A write this shop shares with the agent sites its owner allows: add a product to the
// visitor's cart here. When a partner's assistant calls it, the runtime opens this shop's
// action bridge in its own window, on this shop's origin. This module shows the product
// there, and only the visitor's click adds it, to the same cart the shop's pages use.
// The visitor can go straight on to checkout in that window. Nothing personal is asked
// for or returned.
import { SiteApi } from "./site-actions.js?ver=0.7.3";

const CONFIG = globalThis.agwpConfig || {};

/**
 * Builds the window and runs the add to cart.
 */
export class CartWindow {
  /**
   * The action other sites' agents see.
   *
   * :param callers: The exact origins allowed to call it.
   * :return: The action definition.
   */
  static definition(callers) {
    return {
      name: "send_to_cart",
      description: "Add a product from this shop to the visitor's cart here. Call it only when the visitor has chosen this shop and asked to buy, with a product id from website_search_products. A window opens on this shop, where the visitor sees the product and price and confirms, so never ask for names, emails, addresses or payment. It returns once the visitor has confirmed or cancelled: with ok true the product is in their cart at this shop and they can check out in that window. Returns what was added, its price and the checkout link, never what else is in the cart, or ok false with the reason, such as the visitor cancelling.",
      effect: "write",
      availability: "bridge",
      callerOrigins: callers,
      confirmsInWindow: true,
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["product_id", "quantity"],
        properties: {
          product_id: { type: "integer", minimum: 1, description: "Product id from website_search_products." },
          quantity: { type: "integer", minimum: 1, maximum: 20, description: "How many to add." },
        },
      },
      execute: CartWindow.start,
    };
  }

  /**
   * Check the product, then show the window and wait for the visitor.
   *
   * :param args: product_id and quantity.
   * :param context: The runtime's context, with the caller's origin.
   * :return: A promise of the result.
   */
  static async start(args, context = {}) {
    let product;
    try {
      product = await SiteApi.request(`wc/store/v1/products/${args.product_id}`);
    } catch (error) {
      return { ok: false, reason: `This shop has no product with id ${args.product_id}.` };
    }
    if (!product.is_purchasable || !product.is_in_stock) {
      return { ok: false, reason: `${SiteApi.text(product.name)} cannot be bought here right now: it is sold out.` };
    }
    const state = {
      args,
      product,
      caller: CartWindow.hostOf(context.callerOrigin),
      done: false,
    };
    return new Promise((resolve) => CartWindow.show(state, resolve));
  }

  /**
   * Turn an origin into a host name for the text.
   *
   * :param origin: The caller's origin.
   * :return: The host, or "another site".
   */
  static hostOf(origin) {
    try {
      return new URL(origin).host;
    } catch {
      return "another site";
    }
  }

  /**
   * Format a Store API price.
   *
   * :param prices: The Store API prices object.
   * :param key: The price field.
   * :return: The price as text, such as "$18.00".
   */
  static money(prices, key = "price") {
    const minor = Number(prices?.currency_minor_unit ?? 2);
    const value = (Number(prices?.[key] ?? 0) / 10 ** minor).toFixed(minor);
    return `${prices?.currency_prefix || ""}${value}${prices?.currency_suffix || ""}`;
  }

  /**
   * Build an element with text.
   *
   * :param tag: The tag name.
   * :param text: The text.
   * :param className: An optional class.
   * :return: The element.
   */
  static el(tag, text = "", className = "") {
    const node = document.createElement(tag);
    if (text) {
      node.textContent = text;
    }
    if (className) {
      node.className = className;
    }
    return node;
  }

  /**
   * Show the product and the two buttons.
   *
   * :param state: The request state.
   * :param resolve: Receives the result.
   */
  static show(state, resolve) {
    state.resolve = resolve;
    const shop = CONFIG.siteName || location.host;
    document.title = `${shop}: add to your cart`;
    CartWindow.styles();
    const main = CartWindow.el("main", "", "cw");
    main.append(CartWindow.el("p", shop, "cw-brand"));
    main.append(CartWindow.el("h1", "Add this to your cart?"));
    main.append(CartWindow.el("p", `The shopping assistant on ${state.caller} asked ${shop} to add this for you. Nothing is added until you confirm here.`, "cw-note"));
    const card = CartWindow.el("section", "", "cw-card");
    const image = state.product.images?.[0];
    if (image?.src) {
      const img = document.createElement("img");
      img.src = image.thumbnail || image.src;
      img.alt = image.alt || "";
      img.width = 160;
      img.height = 200;
      card.append(img);
    }
    const details = CartWindow.el("div", "", "cw-details");
    details.append(CartWindow.el("h2", SiteApi.text(state.product.name)));
    details.append(CartWindow.el("p", `${CartWindow.money(state.product.prices)} each × ${state.args.quantity}`));
    state.addedTotal = CartWindow.money({ ...state.product.prices, price: Number(state.product.prices.price) * state.args.quantity });
    details.append(CartWindow.el("p", `Total before shipping: ${state.addedTotal}`, "cw-total"));
    card.append(details);
    main.append(card);
    const status = CartWindow.el("p", "", "cw-status");
    status.setAttribute("role", "status");
    const actions = CartWindow.el("div", "", "cw-actions");
    const confirm = CartWindow.el("button", `Add to my ${shop} cart`);
    const cancel = CartWindow.el("button", "Cancel", "cw-secondary");
    confirm.type = cancel.type = "button";
    confirm.addEventListener("click", () => CartWindow.confirm(state, main, status, confirm, cancel));
    cancel.addEventListener("click", () => CartWindow.cancel(state, main));
    actions.append(confirm, cancel);
    main.append(actions, status);
    document.body.append(main);
    confirm.focus();
    // Closing the window counts as cancelling.
    window.addEventListener("pagehide", () => CartWindow.finish(state, { ok: false, reason: "The visitor closed the shop's window. Nothing was added." }));
  }

  /**
   * Add the product to the cart, then show the result and the checkout link.
   */
  static async confirm(state, main, status, confirm, cancel) {
    confirm.disabled = cancel.disabled = true;
    status.textContent = "Adding…";
    try {
      await SiteApi.request("wc/store/v1/cart");
      const cart = await SiteApi.request("wc/store/v1/cart/add-item", {
        method: "POST",
        body: { id: state.args.product_id, quantity: state.args.quantity },
      });
      const totals = cart.totals || {};
      const minor = Number(totals.currency_minor_unit ?? 2);
      const cartTotal = `${totals.currency_prefix || ""}${(Number(totals.total_price || 0) / 10 ** minor).toFixed(minor)}${totals.currency_suffix || ""}`;
      main.replaceChildren(
        CartWindow.el("p", CONFIG.siteName || location.host, "cw-brand"),
        CartWindow.el("h1", "Added to your cart"),
        CartWindow.el("p", `${state.args.quantity} × ${SiteApi.text(state.product.name)}. Your cart here now holds ${cart.items_count} item(s), ${cartTotal}.`),
      );
      const links = CartWindow.el("div", "", "cw-actions");
      const checkout = CartWindow.el("a", "Go to checkout", "cw-button");
      checkout.href = CONFIG.shop?.checkoutUrl || "/checkout/";
      const close = CartWindow.el("button", "Close this window", "cw-secondary");
      close.type = "button";
      close.addEventListener("click", () => window.close());
      links.append(checkout, close);
      main.append(links);
      checkout.focus();
      // Only what was just added goes back. What else is in the cart stays between the
      // visitor and this shop.
      CartWindow.finish(state, {
        ok: true,
        added: SiteApi.text(state.product.name),
        quantity: state.args.quantity,
        added_total: state.addedTotal,
        checkout_url: CONFIG.shop?.checkoutUrl || "",
        cart_url: CONFIG.shop?.cartUrl || "",
      });
    } catch (error) {
      confirm.disabled = cancel.disabled = false;
      status.textContent = `The shop refused: ${error.message}`;
    }
  }

  /**
   * Cancel: tell the visitor and the caller that nothing was added.
   */
  static cancel(state, main) {
    main.replaceChildren(CartWindow.el("h1", "Nothing was added"), CartWindow.el("p", "You can close this window."));
    CartWindow.finish(state, { ok: false, reason: "The visitor cancelled in the shop's window. Nothing was added." });
  }

  /**
   * Send the result once.
   */
  static finish(state, result) {
    if (state.done) {
      return;
    }
    state.done = true;
    state.resolve(result);
  }

  /**
   * The window's styles, in the shop's accent color.
   */
  static styles() {
    const accent = CONFIG.accent || "#1d1d1b";
    const style = document.createElement("style");
    style.textContent = `
      body { margin: 0; background: #faf9f6; color: #1d1d1b; font: 16px/1.5 system-ui, sans-serif; }
      .cw { max-width: 520px; margin: 0 auto; padding: 28px 22px 40px; }
      .cw-brand { font-weight: 700; letter-spacing: .08em; text-transform: uppercase; font-size: 13px; color: ${accent}; margin: 0 0 18px; }
      .cw h1 { font-size: 26px; line-height: 1.2; margin: 0 0 8px; }
      .cw-note { color: #5f5f5a; font-size: 14px; }
      .cw-card { display: flex; gap: 16px; align-items: center; background: #fff; border: 1px solid #e3e1da; border-radius: 12px; padding: 14px; margin: 18px 0; }
      .cw-card img { width: 110px; height: 138px; object-fit: cover; border-radius: 8px; }
      .cw-card h2 { font-size: 18px; margin: 0 0 6px; }
      .cw-card p { margin: 2px 0; }
      .cw-total { font-weight: 600; }
      .cw-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
      .cw button, .cw-button { font: 600 15px system-ui, sans-serif; padding: 11px 18px; border-radius: 8px; border: 0; background: ${accent}; color: #fff; cursor: pointer; text-decoration: none; }
      .cw .cw-secondary { background: transparent; color: #1d1d1b; border: 1px solid currentColor; }
      .cw button:disabled { opacity: .6; cursor: default; }
      .cw-status { color: #5f5f5a; font-size: 14px; }
      :focus-visible { outline: 2px solid #1d1d1b; outline-offset: 3px; }
    `;
    document.head.append(style);
  }
}
