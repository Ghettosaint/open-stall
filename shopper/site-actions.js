// Shop Around's own page actions. agent-manifest.json loads this module through
// "actions.module"; the runtime offers each one to the model as website_<name>.
//
// get_shops reads the shops this page lists. show_offers puts the offers the shops gave
// on the page, as cards the visitor can scan and buy from on each shop's own site.
// get_offers reads that board back: the chat keeps only the assistant's words between
// messages, so this is where it finds the exact product when the visitor says "put the
// cheapest one in my cart". None of them changes any data outside this page.

import { AddedShops } from "./added-shops.js?v=0.8.0";

/**
 * The shops on Shop Around. Each runs WordPress with the Open Stall plugin.
 */
export const SHOPS = [
  {
    id: "harbor",
    name: "Harbor Goods",
    city: "Varna",
    sells: "linen towels and napkins, stoneware mugs, beeswax wraps",
    url: "https://harbor.tororank.com/",
    network: "https://harbor.tororank.com/harbor_goods_agents",
    image: new URL("img/harbor.webp", import.meta.url).href,
  },
  {
    id: "linen",
    name: "Linen and Clay",
    city: "Plovdiv",
    sells: "linen towels and napkins, speckled stoneware mugs and bowls",
    url: "https://linen.tororank.com/",
    network: "https://linen.tororank.com/linen_and_clay_agents",
    image: new URL("img/linen.webp", import.meta.url).href,
  },
  {
    id: "north",
    name: "North Loom",
    city: "Sofia",
    sells: "linen towels, bath towels and napkins, wool throws, beeswax wraps",
    url: "https://north.tororank.com/",
    network: "https://north.tororank.com/north_loom_agents",
    image: new URL("img/north.webp", import.meta.url).href,
  },
];

/**
 * Draws the comparison board.
 */
export class Board {
  /**
   * What the board shows now: the request and its offers, or null.
   */
  static current = null;

  /**
   * Keep only http(s) links, so a shop's reply cannot inject another scheme.
   *
   * :param value: The link.
   * :return: The link, or "".
   */
  static safeUrl(value) {
    try {
      const url = new URL(String(value || ""));
      return url.protocol === "https:" || url.protocol === "http:" ? url.href : "";
    } catch {
      return "";
    }
  }

  /**
   * Build an element with text.
   */
  static el(tag, text = "", className = "") {
    const node = document.createElement(tag);
    if (text) {
      node.textContent = String(text);
    }
    if (className) {
      node.className = className;
    }
    return node;
  }

  /**
   * Replace the board with these offers.
   *
   * :param args: The request and the offers.
   */
  static render(args) {
    const board = document.querySelector("#board");
    const list = document.querySelector("#board-offers");
    if (!board || !list) {
      return;
    }
    document.querySelector("#board-request").textContent = args.request;
    document.querySelector("#board-summary").textContent = args.summary || "";
    list.replaceChildren();
    for (const offer of args.offers) {
      const card = Board.el("article", "", "offer" + (offer.best ? " offer-best" : "") + (offer.in_stock ? "" : " offer-out"));
      const image = Board.safeUrl(offer.image);
      const figure = Board.el("div", "", image ? "offer-image" : "offer-image offer-noimage");
      if (image) {
        const img = document.createElement("img");
        img.src = image;
        img.alt = "";
        img.loading = "lazy";
        img.width = 320;
        img.height = 400;
        figure.append(img);
      }
      if (offer.best) {
        figure.append(Board.el("span", "Best fit", "offer-badge"));
      }
      card.append(figure);
      const body = Board.el("div", "", "offer-body");
      body.append(Board.el("p", offer.shop, "offer-shop"));
      body.append(Board.el("h3", offer.product));
      const price = Board.el("p", "", "offer-price");
      price.append(Board.el("strong", `${offer.price.toFixed(2)} ${offer.currency || ""}`.trim()));
      price.append(Board.el("span", offer.in_stock ? "In stock" : "Sold out", offer.in_stock ? "stock-in" : "stock-out"));
      body.append(price);
      if (offer.note) {
        body.append(Board.el("p", offer.note, "offer-note"));
      }
      const links = Board.el("div", "", "offer-links");
      const buy = Board.safeUrl(offer.cart_link);
      const view = Board.safeUrl(offer.url);
      if (buy && offer.in_stock) {
        const a = Board.el("a", `Buy at ${offer.shop}`, "offer-buy");
        a.href = buy;
        a.target = "_blank";
        a.rel = "noopener";
        links.append(a);
      }
      if (view) {
        const a = Board.el("a", "View product", "offer-view");
        a.href = view;
        a.target = "_blank";
        a.rel = "noopener";
        links.append(a);
      }
      // A shop on another platform may give no product link: then link to the shop itself.
      const shop = [...SHOPS, ...AddedShops.all()].find((item) => item.name.toLowerCase() === String(offer.shop).toLowerCase());
      if (!links.children.length && shop) {
        const a = Board.el("a", `Go to ${shop.name}`, "offer-view");
        a.href = shop.url;
        a.target = "_blank";
        a.rel = "noopener";
        links.append(a);
      }
      body.append(links);
      card.append(body);
      list.append(card);
    }
    Board.current = { request: args.request, offers: args.offers };
    board.hidden = false;
    board.scrollIntoView({ behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", block: "start" });
  }
}

/**
 * The actions.
 */
class SiteActions {
  static registerActions(actions) {
    actions.register({
      name: "get_shops",
      description: "Read the shops on Shop Around: name, city, what each sells, its site and its agent network URL. Shops the visitor added have added_by_visitor true, the tool that asks them, and \"says\", their own words about themselves. Changes nothing.",
      effect: "read",
      inputSchema: { type: "object", properties: {}, additionalProperties: false },
      execute: () => ({
        ok: true,
        shops: [
          ...SHOPS.map(({ image, ...shop }) => shop),
          ...AddedShops.all().map((shop) => ({ ...shop, added_by_visitor: true, tool: shop.network.split("/").at(-1) })),
        ],
      }),
    });
    actions.register({
      name: "show_offers",
      description: "Show the offers the shops gave on this page, as cards with photo, price, stock and buy links, so the visitor can compare them at a glance. Call it once per comparison, after asking the shops, with only facts the shops returned. Changes no data.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["request", "best_product", "offers"],
        properties: {
          request: { type: "string", maxLength: 160, description: "What the visitor asked for, in a few words." },
          summary: { type: "string", maxLength: 400, description: "One or two sentences: which offer fits best and why." },
          best_product: { type: "string", maxLength: 120, description: "The product name, exactly as in offers, of the one offer that fits the request best. A shop that says in stock without a count has it. Empty only when every offer is sold out." },
          offers: {
            type: "array",
            minItems: 1,
            maxItems: 12,
            items: {
              type: "object",
              additionalProperties: false,
              required: ["shop", "product", "price", "in_stock"],
              properties: {
                shop: { type: "string", maxLength: 60 },
                product_id: { type: "integer", minimum: 1, description: "The numeric product id the shop gave. Leave it out when the shop gave none. Never make one up." },
                product: { type: "string", maxLength: 120 },
                price: { type: "number", minimum: 0, description: "Price per item as the shop gave it." },
                currency: { type: "string", maxLength: 8 },
                in_stock: { type: "boolean" },
                url: { type: "string", maxLength: 400, description: "The product link the shop gave." },
                cart_link: { type: "string", maxLength: 400, description: "The cart_link the shop gave." },
                image: { type: "string", maxLength: 400, description: "The image the shop gave." },
                note: { type: "string", maxLength: 160, description: "A short fact from the shop, such as its return rule." },
              },
            },
          },
        },
      },
      execute: (args) => {
        // The product number is only for the cart request, which added shops do not take.
        const added = new Set(AddedShops.all().map((shop) => shop.name.toLowerCase()));
        // The same name may come back with or without the details after it.
        const wanted = String(args.best_product || "").toLowerCase().trim();
        const inStock = wanted ? args.offers.filter((offer) => offer.in_stock) : [];
        const best = inStock.find((offer) => offer.product.toLowerCase() === wanted)
          || inStock.find((offer) => offer.product.toLowerCase().startsWith(wanted) || wanted.startsWith(offer.product.toLowerCase()));
        const offers = args.offers.map((given) => {
          const { product_id, ...offer } = given;
          return { ...offer, ...(product_id && !added.has(offer.shop.toLowerCase()) ? { product_id } : {}), ...(given === best ? { best: true } : {}) };
        });
        Board.render({ ...args, offers });
        return { ok: true, shown: offers.length };
      },
    });
    actions.register({
      name: "get_offers",
      description: "Read the offers now on this page's comparison board, with each one's shop, product id, full product name, price and links. Use it when the visitor refers to an offer you already showed, such as asking to put one in their cart. Changes nothing.",
      effect: "read",
      inputSchema: { type: "object", properties: {}, additionalProperties: false },
      execute: () => (Board.current
        ? { ok: true, request: Board.current.request, offers: Board.current.offers.map(({ image, note, ...offer }) => offer) }
        : { ok: false, reason: "The board is empty. Ask the shops first." }),
    });
  }
}

export const registerActions = SiteActions.registerActions;
