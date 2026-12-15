// Shop Around's own page actions. agent-manifest.json loads this module through
// "actions.module"; the runtime offers each one to the model as website_<name>.
//
// get_shops reads the shops this page lists. show_offers puts the offers the shops gave
// on the page, as cards the visitor can scan and buy from on each shop's own site.
// get_offers reads that board back: the chat keeps only the assistant's words between
// messages, so this is where it finds the exact product when the visitor says "put the
// cheapest one in my cart". None of them changes any data outside this page.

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
    image: "https://harbor.tororank.com/wp-content/themes/agwp-harbor/assets/images/hero-960.webp",
  },
  {
    id: "linen",
    name: "Linen and Clay",
    city: "Plovdiv",
    sells: "linen towels and napkins, speckled stoneware mugs and bowls",
    url: "https://linen.tororank.com/",
    network: "https://linen.tororank.com/linen_and_clay_agents",
    image: "https://linen.tororank.com/wp-content/themes/agwp-linen/assets/images/hero-960.webp",
  },
  {
    id: "north",
    name: "North Loom",
    city: "Sofia",
    sells: "linen towels, bath towels and napkins, wool throws, beeswax wraps",
    url: "https://north.tororank.com/",
    network: "https://north.tororank.com/north_loom_agents",
    image: "https://north.tororank.com/wp-content/themes/agwp-north/assets/images/hero-960.webp",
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
      const figure = Board.el("div", "", "offer-image");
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
      description: "Read the shops on Shop Around: name, city, what each sells, its site and its agent network URL. Changes nothing.",
      effect: "read",
      inputSchema: { type: "object", properties: {}, additionalProperties: false },
      execute: () => ({ ok: true, shops: SHOPS.map(({ image, ...shop }) => shop) }),
    });
    actions.register({
      name: "show_offers",
      description: "Show the offers the shops gave on this page, as cards with photo, price, stock and buy links, so the visitor can compare them at a glance. Call it once per comparison, after asking the shops, with only facts the shops returned. Changes no data.",
      effect: "read",
      inputSchema: {
        type: "object",
        additionalProperties: false,
        required: ["request", "offers"],
        properties: {
          request: { type: "string", maxLength: 160, description: "What the visitor asked for, in a few words." },
          summary: { type: "string", maxLength: 400, description: "One or two sentences: which offer fits best and why." },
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
                product_id: { type: "integer", minimum: 1, description: "The product id the shop gave." },
                product: { type: "string", maxLength: 120 },
                price: { type: "number", minimum: 0, description: "Price per item as the shop gave it." },
                currency: { type: "string", maxLength: 8 },
                in_stock: { type: "boolean" },
                url: { type: "string", maxLength: 400, description: "The product link the shop gave." },
                cart_link: { type: "string", maxLength: 400, description: "The cart_link the shop gave." },
                image: { type: "string", maxLength: 400, description: "The image the shop gave." },
                note: { type: "string", maxLength: 160, description: "A short fact from the shop, such as its return rule." },
                best: { type: "boolean", description: "True for the one offer that fits the request best." },
              },
            },
          },
        },
      },
      execute: (args) => {
        Board.render(args);
        return { ok: true, shown: args.offers.length };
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
