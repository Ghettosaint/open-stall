// Registers the WordPress site's operations with the agent runtime.
// agent-manifest.json loads this module through "actions.module". Only the names in
// "actions.agentTools" become model tools, called website_<name>. The plugin lists
// the shop actions there only when WooCommerce is active.
//
// Every action calls the site's own REST API on this origin: the WordPress REST API for
// articles and pages, and the WooCommerce Store API for products and the cart. The
// visitor's cart is the same one the shop's pages show.

/**
 * The longest text read_content returns, in characters, so one long article does not
 * fill the model's context.
 */
const MAX_TEXT = 8000;

/**
 * The page config the plugin prints as window.agwpConfig.
 */
const CONFIG = globalThis.agwpConfig || {};

/**
 * Calls the site's REST API and the Store API.
 */
export class SiteApi {
  /**
   * The Store API nonce, read from the last Store API reply. Cart changes need it.
   */
  static storeNonce = "";

  /**
   * Build a REST URL from a route such as "wp/v2/search".
   *
   * :param route: The route, without a leading slash.
   * :param query: Query parameters.
   * :return: The full URL.
   */
  static url(route, query = {}) {
    const root = CONFIG.restRoot || new URL("/wp-json/", location.href).href;
    // Sites without pretty permalinks use ?rest_route=, and rest_url() then ends in "=/".
    const url = root.includes("rest_route=")
      ? new URL(root + route)
      : new URL(route, root.endsWith("/") ? root : root + "/");
    for (const [key, value] of Object.entries(query)) {
      if (value !== undefined && value !== null && value !== "") {
        url.searchParams.set(key, String(value));
      }
    }
    return url.href;
  }

  /**
   * Send a request and return the JSON reply.
   *
   * :param route: The REST route.
   * :param options: query, method, body and signal.
   * :return: The parsed JSON.
   * :raises Error: When the reply is not 2xx, with the site's message.
   */
  static async request(route, { query = {}, method = "GET", body, signal } = {}) {
    const headers = { "Accept": "application/json" };
    if (body !== undefined) {
      headers["Content-Type"] = "application/json";
    }
    if (route.startsWith("wc/store/") && SiteApi.storeNonce) {
      headers["Nonce"] = SiteApi.storeNonce;
    }
    const response = await fetch(SiteApi.url(route, query), {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      credentials: "same-origin",
      signal,
    });
    const nonce = response.headers.get("Nonce");
    if (nonce) {
      SiteApi.storeNonce = nonce;
    }
    const data = await response.json().catch(() => null);
    if (!response.ok) {
      // WordPress escapes HTML in its messages, such as &quot; around a product name.
      const message = data && data.message ? SiteApi.text(data.message) : `HTTP ${response.status}`;
      const error = new Error(message);
      error.status = response.status;
      throw error;
    }
    return data;
  }

  /**
   * Turn HTML into plain text.
   *
   * :param html: The HTML.
   * :return: The text, with blocks on separate lines.
   */
  static text(html) {
    const doc = new DOMParser().parseFromString(`<body>${html || ""}</body>`, "text/html");
    doc.querySelectorAll("script, style, noscript").forEach((node) => node.remove());
    doc.querySelectorAll("p, li, h1, h2, h3, h4, h5, h6, br, tr, div").forEach((node) => node.append("\n"));
    return (doc.body.textContent || "").replace(/[ \t]+/g, " ").replace(/\n\s*\n+/g, "\n").trim();
  }
}

/**
 * On a site with several languages (Polylang), keeps answers in the page's language.
 */
export class SiteLanguages {
  /**
   * Find an address's language: the one whose home is the longest match, since the main
   * language's home, such as https://site.example/, starts every address.
   *
   * :param url: The address.
   * :return: The language's slug, or "".
   */
  static of(url) {
    let best = { slug: "", home: "" };
    for (const language of CONFIG.languages || []) {
      if (String(url).startsWith(language.home) && language.home.length > best.home.length) {
        best = language;
      }
    }
    return best.slug;
  }

  /**
   * Keep only the items in the page's language. All of them when there is one language, or
   * when another site asks through the bridge and the page has no language.
   *
   * :param items: The items.
   * :param url: Returns an item's address.
   * :return: The items to use.
   */
  static only(items, url) {
    return CONFIG.language && CONFIG.languages?.length
      ? items.filter((item) => SiteLanguages.of(url(item)) === CONFIG.language)
      : items;
  }

  /**
   * Put the items in the page's language first, in the order they came.
   *
   * :param items: The items.
   * :param url: Returns an item's address.
   * :return: All the items.
   */
  static first(items, url) {
    const own = SiteLanguages.only(items, url);
    return own.length === items.length ? items : [...own, ...items.filter((item) => !own.includes(item))];
  }
}

/**
 * The site actions. Each method returns plain JSON data, or {ok: false, reason} when
 * the site refuses and nothing changed.
 */
export class SiteActions {
  /**
   * Register every action with the runtime. The runtime offers only those the manifest
   * lists in actions.agentTools.
   *
   * :param actions: The runtime registry facade with a register(definition) method.
   */
  static registerActions(actions) {
    actions.register(SiteActions.siteInfoAction());
    actions.register(SiteActions.searchContentAction());
    actions.register(SiteActions.readContentAction());
    if (CONFIG.shop) {
      actions.register(SiteActions.searchProductsAction());
      actions.register(SiteActions.getCartAction());
      actions.register(SiteActions.addToCartAction());
      actions.register(SiteActions.setCartQuantityAction());
    }
  }

  // ---- Site info ----

  /**
   * Page titles that hold the shop's policies.
   */
  static POLICY = /shipping|delivery|return|refund|exchange|доставк|връщан/i;

  static siteInfoAction() {
    return {
      name: "get_site_info",
      description: "Read the site's name, tagline, language, today's date, the main pages with links, the text of its shipping, delivery and returns pages, and, for a shop, the shop, cart and checkout links. Changes nothing.",
      effect: "read",
      inputSchema: { type: "object", properties: {}, additionalProperties: false },
      execute: SiteActions.siteInfo,
    };
  }

  /**
   * The most pages get_site_info lists. The rest are found with search_content.
   */
  static MAX_PAGES = 60;

  static async siteInfo(args, { signal } = {}) {
    const [index, all] = await Promise.all([
      SiteApi.request("", { query: { _fields: "name,description,url,home" }, signal }),
      // Titles and links only: the texts of all pages can be more than a megabyte.
      SiteApi.request("wp/v2/pages", { query: { per_page: 100, orderby: "menu_order", order: "asc", _fields: "id,title,link,parent" }, signal }).catch(() => []),
    ]);
    const pages = SiteLanguages.only(all, (page) => page.link);
    // The policies a shopper asks about most, in the same answer, so an agent needs no
    // second call for them.
    const ids = pages.filter((page) => SiteActions.POLICY.test(SiteApi.text(page.title?.rendered))).slice(0, 3).map((page) => page.id);
    const texts = ids.length
      ? await SiteApi.request("wp/v2/pages", { query: { include: ids.join(","), orderby: "include", _fields: "id,title,link,content" }, signal }).catch(() => [])
      : [];
    return {
      ok: true,
      name: index.name,
      tagline: index.description,
      url: index.home || index.url,
      language: document.documentElement.lang || "",
      today: new Date().toISOString().slice(0, 10),
      pages: pages.slice(0, SiteActions.MAX_PAGES).map((page) => ({ id: page.id, title: SiteApi.text(page.title?.rendered), url: page.link })),
      // True when the list is cut: search_content finds the others.
      more_pages: pages.length > SiteActions.MAX_PAGES || all.length === 100,
      policies: texts.map((page) => ({ title: SiteApi.text(page.title?.rendered), url: page.link, text: SiteApi.text(page.content?.rendered).slice(0, 1500) })),
      shop: CONFIG.shop || null,
    };
  }

  // ---- Articles and pages ----

  static searchContentAction() {
    return {
      name: "search_content",
      description: "Search the site's published articles and pages for words. Returns up to 8 results with type, id, title and link. Changes nothing.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["query"],
        properties: {
          query: { type: "string", minLength: 2, maxLength: 120, description: "Two to four key words." },
        },
      },
      execute: SiteActions.searchContent,
    };
  }

  static async searchContent(args, { signal } = {}) {
    const results = await SiteApi.request("wp/v2/search", {
      // Articles and pages only: products come from website_search_products.
      query: { search: args.query, per_page: CONFIG.languages?.length ? 30 : 8, type: "post", subtype: "post,page", _fields: "id,title,url,subtype" },
      signal,
    });
    return {
      ok: true,
      query: args.query,
      results: SiteLanguages.first(results, (item) => item.url).slice(0, 8).map((item) => ({
        type: item.subtype === "page" ? "page" : "post",
        id: item.id,
        title: SiteApi.text(item.title),
        url: item.url,
      })),
    };
  }

  static readContentAction() {
    return {
      name: "read_content",
      description: "Read one article or page by type and id from website_search_content: title, link, dates and its text (cut to 8000 characters). Changes nothing.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["type", "id"],
        properties: {
          type: { type: "string", enum: ["post", "page"], description: "\"post\" for an article, \"page\" for a page." },
          id: { type: "integer", minimum: 1, description: "The id from website_search_content." },
        },
      },
      execute: SiteActions.readContent,
    };
  }

  static async readContent(args, { signal } = {}) {
    const route = args.type === "page" ? `wp/v2/pages/${args.id}` : `wp/v2/posts/${args.id}`;
    let item;
    try {
      item = await SiteApi.request(route, { query: { _fields: "id,title,link,date,modified,content" }, signal });
    } catch (error) {
      if (error.status === 404) {
        return { ok: false, reason: `There is no published ${args.type} with id ${args.id}.` };
      }
      throw error;
    }
    const text = SiteApi.text(item.content?.rendered);
    return {
      ok: true,
      type: args.type,
      id: item.id,
      title: SiteApi.text(item.title?.rendered),
      url: item.link,
      published: item.date,
      updated: item.modified,
      text: text.slice(0, MAX_TEXT),
      cut: text.length > MAX_TEXT,
    };
  }

  // ---- Shop (WooCommerce Store API) ----

  static searchProductsAction() {
    return {
      name: "search_products",
      description: "Search the shop's products. Returns up to 10 with id, name, price, sale price, currency, stock, short description, link, image and cart_link (opens this shop's cart with the product added). Leave query empty to list products. Changes nothing.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        properties: {
          query: { type: "string", maxLength: 120, description: "Words to search for, or empty." },
          max_price: { type: "number", minimum: 0, description: "Highest price, in the shop's currency." },
          on_sale: { type: "boolean", description: "Only products on sale." },
        },
      },
      execute: SiteActions.searchProducts,
    };
  }

  /**
   * Turn a Store API price in minor units into a number.
   *
   * :param prices: The Store API prices object.
   * :param key: "price", "regular_price" or "sale_price".
   * :return: The price as a number.
   */
  static money(prices, key) {
    const minor = Number(prices?.currency_minor_unit ?? 2);
    return Number(prices?.[key] ?? 0) / 10 ** minor;
  }

  static async searchProducts(args, { signal } = {}) {
    const query = { per_page: 10, search: args.query || "" };
    if (args.on_sale) {
      query.on_sale = "true";
    }
    if (args.max_price !== undefined) {
      // The Store API filters in minor units.
      query.max_price = Math.round(args.max_price * 100);
    }
    const products = await SiteApi.request("wc/store/v1/products", { query, signal });
    return {
      ok: true,
      products: products.map((p) => ({
        id: p.id,
        name: SiteApi.text(p.name),
        price: SiteActions.money(p.prices, "price"),
        regular_price: SiteActions.money(p.prices, "regular_price"),
        on_sale: p.on_sale,
        currency: p.prices?.currency_code,
        in_stock: p.is_in_stock,
        purchasable: p.is_purchasable,
        type: p.type,
        short_description: SiteApi.text(p.short_description).slice(0, 300),
        url: p.permalink,
        image: p.images?.[0]?.thumbnail || p.images?.[0]?.src || "",
        // Opens this shop's cart with the product added, on the shop's own site.
        cart_link: SiteActions.cartLink(p.id),
      })),
    };
  }

  /**
   * Build a link that adds one product to this shop's cart and opens the cart. It works
   * from any site: the visitor follows it and the shop's own page adds the product.
   *
   * :param id: The product id.
   * :return: The link, or "" when the shop has no cart page.
   */
  static cartLink(id) {
    const cart = CONFIG.shop?.cartUrl;
    if (!cart) {
      return "";
    }
    const url = new URL(cart);
    url.searchParams.set("add-to-cart", String(id));
    return url.href;
  }

  static getCartAction() {
    return {
      name: "get_cart",
      description: "Read the visitor's cart: each line's key, product id, name, quantity and total, and the cart total. Changes nothing.",
      effect: "read",
      inputSchema: { type: "object", properties: {}, additionalProperties: false },
      execute: SiteActions.getCart,
    };
  }

  /**
   * Turn a Store API cart into the shape the agents get.
   *
   * :param cart: The Store API cart.
   * :return: The cart summary.
   */
  static cartSummary(cart) {
    return {
      ok: true,
      items: (cart.items || []).map((line) => ({
        key: line.key,
        product_id: line.id,
        name: SiteApi.text(line.name),
        quantity: line.quantity,
        line_total: SiteActions.money(line.totals, "line_total"),
      })),
      items_count: cart.items_count,
      total: SiteActions.money(cart.totals, "total_price"),
      currency: cart.totals?.currency_code,
      cart_url: CONFIG.shop?.cartUrl || "",
      checkout_url: CONFIG.shop?.checkoutUrl || "",
    };
  }

  static async getCart(args, { signal } = {}) {
    return SiteActions.cartSummary(await SiteApi.request("wc/store/v1/cart", { signal }));
  }

  static addToCartAction() {
    return {
      name: "add_to_cart",
      description: "Call it only when the visitor asks. Adds a quantity of one product, by id from website_search_products, to the visitor's cart. Returns the cart, or ok false with the shop's reason. Does not place an order.",
      effect: "write",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["product_id", "quantity"],
        properties: {
          product_id: { type: "integer", minimum: 1, description: "Product id from website_search_products." },
          quantity: { type: "integer", minimum: 1, maximum: 99, description: "How many to add." },
        },
      },
      execute: SiteActions.addToCart,
    };
  }

  static async addToCart(args, { signal } = {}) {
    if (!SiteApi.storeNonce) {
      await SiteApi.request("wc/store/v1/cart", { signal });
    }
    try {
      const cart = await SiteApi.request("wc/store/v1/cart/add-item", {
        method: "POST",
        body: { id: args.product_id, quantity: args.quantity },
        signal,
      });
      SiteActions.announceCart();
      return SiteActions.cartSummary(cart);
    } catch (error) {
      if (error.status && error.status < 500) {
        return { ok: false, reason: error.message };
      }
      throw error;
    }
  }

  static setCartQuantityAction() {
    return {
      name: "set_cart_quantity",
      description: "Call it only when the visitor asks to change or remove a cart line. Sets the line's quantity by its key from website_get_cart; 0 removes it. Returns the cart, or ok false with the shop's reason.",
      effect: "write",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["key", "quantity"],
        properties: {
          key: { type: "string", minLength: 1, maxLength: 64, description: "The line's key from website_get_cart." },
          quantity: { type: "integer", minimum: 0, maximum: 99, description: "The new quantity; 0 removes the line." },
        },
      },
      execute: SiteActions.setCartQuantity,
    };
  }

  static async setCartQuantity(args, { signal } = {}) {
    if (!SiteApi.storeNonce) {
      await SiteApi.request("wc/store/v1/cart", { signal });
    }
    try {
      const cart = args.quantity === 0
        ? await SiteApi.request("wc/store/v1/cart/remove-item", { method: "POST", body: { key: args.key }, signal })
        : await SiteApi.request("wc/store/v1/cart/update-item", { method: "POST", body: { key: args.key, quantity: args.quantity }, signal });
      SiteActions.announceCart();
      return SiteActions.cartSummary(cart);
    } catch (error) {
      if (error.status && error.status < 500) {
        return { ok: false, reason: error.message };
      }
      throw error;
    }
  }

  /**
   * Tell the theme's mini cart that the cart changed. Classic themes listen for jQuery's
   * wc_fragment_refresh; block themes reload the cart from the Store API.
   */
  static announceCart() {
    try {
      if (globalThis.jQuery) {
        globalThis.jQuery(document.body).trigger("wc_fragment_refresh");
      }
      document.body.dispatchEvent(new CustomEvent("wc-blocks_added_to_cart", { bubbles: true }));
    } catch (error) {
      console.warn("Could not refresh the mini cart", error);
    }
  }
}

/**
 * The module export the runtime calls.
 *
 * :param actions: The runtime registry facade.
 */
export function registerActions(actions) {
  SiteActions.registerActions(actions);
}
