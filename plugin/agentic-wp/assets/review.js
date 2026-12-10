// The confirmation dialog for the site's own cart changes. The runtime asks before every
// write (runtime/runner.js, changed by Agentic WP). For add_to_cart and
// set_cart_quantity this dialog shows the product, price and quantity in plain words,
// with the exact call under "Technical details". Any other action, such as a partner
// site's, gets the runtime's own dialog.

/**
 * Builds and opens the cart dialogs.
 */
export class CartReview {
  /**
   * The dialog's words for each cart action. Each button says what it does.
   */
  static DIALOGS = {
    add_to_cart: {
      title: "Add this to your cart?",
      sentence: "The assistant wants to add this product to your cart. Nothing is ordered or paid.",
      confirm: "Add to cart",
      decline: "Don't add",
    },
    set_cart_quantity: {
      title: "Change your cart?",
      sentence: "The assistant wants to change this line in your cart. Nothing is ordered or paid.",
      confirm: "Change the cart",
      decline: "Keep it as it is",
    },
  };

  /**
   * Make the engine's confirm step use these dialogs for the site's cart actions.
   *
   * :param engine: The runtime's engine.
   * :param siteApi: The SiteApi class from site-actions.js, to read products and the cart.
   */
  static install(engine, siteApi) {
    const fallback = engine.onActionConfirm;
    engine.onActionConfirm = (items) => CartReview.review(items, fallback, siteApi);
  }

  /**
   * Ask the visitor to confirm actions before they run.
   *
   * :param items: The actions waiting, each with action, origin, effect and arguments.
   * :param fallback: The runtime's own dialog.
   * :param siteApi: The SiteApi class.
   * :return: True when the visitor confirms.
   */
  static async review(items, fallback, siteApi) {
    const own = items.length === 1
      && items[0].origin === location.origin
      && Object.hasOwn(CartReview.DIALOGS, items[0].action);
    if (!own) {
      return fallback(items);
    }
    const item = items[0];
    let details = {};
    try {
      details = await CartReview.details(item, siteApi);
    } catch (error) {
      // The dialog then opens the exact call, and the visitor decides.
      console.warn("Could not read the cart details for the dialog", error);
    }
    const content = {
      ...CartReview.DIALOGS[item.action],
      details,
      exact: `${item.action} on ${item.origin} (${item.effect})\n${JSON.stringify(item.arguments, null, 2)}`,
    };
    if (item.action === "set_cart_quantity" && item.arguments.quantity === 0) {
      content.title = "Remove this from your cart?";
      content.confirm = "Remove from cart";
    }
    const confirmed = await new Promise((resolve) => CartReview.open(content, resolve));
    document.querySelector("#ns-input")?.focus();
    return confirmed;
  }

  /**
   * Read what the dialog shows: the product's name and price, and the quantities.
   *
   * :param item: The action waiting.
   * :param siteApi: The SiteApi class.
   * :return: Details by label.
   */
  static async details(item, siteApi) {
    const money = (prices, key) => {
      const minor = Number(prices?.currency_minor_unit ?? 2);
      return `${(Number(prices?.[key] ?? 0) / 10 ** minor).toFixed(minor)} ${prices?.currency_code || ""}`.trim();
    };
    if (item.action === "add_to_cart") {
      const product = await siteApi.request(`wc/store/v1/products/${item.arguments.product_id}`);
      return {
        "Product": siteApi.text(product.name),
        "Price each": money(product.prices, "price"),
        "Quantity to add": item.arguments.quantity,
      };
    }
    const cart = await siteApi.request("wc/store/v1/cart");
    const line = (cart.items || []).find((l) => l.key === item.arguments.key);
    if (!line) {
      return { "Cart line": "Not in your cart any more" };
    }
    return {
      "Product": siteApi.text(line.name),
      "Quantity now": line.quantity,
      "New quantity": item.arguments.quantity === 0 ? "0 (removed)" : item.arguments.quantity,
    };
  }

  /**
   * Open the dialog: a question, a sentence, the details, the exact call, two buttons.
   *
   * :param content: What the dialog says.
   * :param resolve: Receives true when the visitor confirms.
   */
  static open(content, resolve) {
    const dialog = document.createElement("dialog");
    dialog.className = "agwp-review";
    dialog.setAttribute("aria-labelledby", "agwp-review-title");
    const heading = document.createElement("h2");
    heading.id = "agwp-review-title";
    heading.textContent = content.title;
    // Start on the heading, which Enter cannot press, so a stray Enter confirms nothing.
    heading.tabIndex = -1;
    heading.autofocus = true;
    const sentence = document.createElement("p");
    sentence.textContent = content.sentence;
    dialog.append(heading, sentence);
    const exact = document.createElement("details");
    const exactLabel = document.createElement("summary");
    exactLabel.textContent = "Technical details";
    const exactText = document.createElement("pre");
    exactText.textContent = content.exact;
    exact.append(exactLabel, exactText);
    const entries = Object.entries(content.details || {});
    if (entries.length) {
      const list = document.createElement("dl");
      for (const [label, value] of entries) {
        const term = document.createElement("dt");
        term.textContent = label;
        const description = document.createElement("dd");
        description.textContent = String(value);
        list.append(term, description);
      }
      dialog.append(list);
    } else {
      exact.open = true;
    }
    const buttons = document.createElement("div");
    buttons.className = "agwp-review-buttons";
    const confirmButton = document.createElement("button");
    confirmButton.type = "button";
    confirmButton.className = "agwp-confirm";
    confirmButton.textContent = content.confirm;
    confirmButton.addEventListener("click", () => dialog.close("confirm"));
    const declineButton = document.createElement("button");
    declineButton.type = "button";
    declineButton.className = "agwp-decline";
    declineButton.textContent = content.decline;
    declineButton.addEventListener("click", () => dialog.close("decline"));
    buttons.append(confirmButton, declineButton);
    // Escape also closes the dialog, without "confirm".
    dialog.addEventListener("close", () => {
      dialog.remove();
      resolve(dialog.returnValue === "confirm");
    });
    dialog.append(exact, buttons);
    document.body.append(dialog);
    dialog.showModal();
  }
}
