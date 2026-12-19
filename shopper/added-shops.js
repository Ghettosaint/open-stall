// The shops a visitor adds by address, next to the ones Shop Around lists.
//
// The agentic web spec leaves this to the caller: a partner the visitor names belongs to
// the visitor, stays in their browser, and never changes the files this site publishes.
// Adding a shop reads its public agent files once, to check them. After that nothing
// contacts the shop until the visitor allows it on a card, like any other shop.

/**
 * Says in plain words why an address cannot be added.
 */
export class AddShopError extends Error {}

/**
 * Checks an address, keeps the added shops and gives them to the assistant.
 */
export class AddedShops {
  /**
   * The most added shops. The runtime allows 6 calls to other sites for each message:
   * three listed shops, two added ones, and one more to fill a cart.
   */
  static MAX = 2;

  /**
   * Where the browser keeps them.
   */
  static KEY = "shop-around-added-shops";

  /**
   * How long to wait for each of the shop's files, in milliseconds.
   */
  static TIMEOUT = 10_000;

  /**
   * The runtime's engine, once the assistant is ready.
   */
  static engine = null;

  /**
   * Return the added shops. Anything in storage that is not one is left out.
   *
   * :return: Each shop's name, url, network and says.
   */
  static all() {
    try {
      const saved = JSON.parse(localStorage.getItem(AddedShops.KEY) || "[]");
      return saved
        .filter((shop) => shop && AddedShops.allowed(shop.url) && AddedShops.allowed(shop.network))
        .slice(0, AddedShops.MAX)
        .map(({ name, url, network, says }) => ({ name: AddedShops.plain(name) || new URL(url).host, url, network, says: String(says || "").slice(0, 160) }));
    } catch {
      return [];
    }
  }

  /**
   * Keep the list in the browser.
   *
   * :param shops: The shops.
   */
  static save(shops) {
    try {
      localStorage.setItem(AddedShops.KEY, JSON.stringify(shops));
    } catch {
      throw new AddShopError("Your browser does not let this page save anything, so the shop was not added.");
    }
  }

  /**
   * Tell whether an address may be used: https, or http on this computer while this page
   * is on this computer too.
   *
   * :param value: The address.
   * :return: True when it may.
   */
  static allowed(value) {
    try {
      const url = new URL(value);
      const local = (name) => ["localhost", "127.0.0.1", "[::1]"].includes(name);
      return url.protocol === "https:" || (url.protocol === "http:" && local(url.hostname) && local(location.hostname));
    } catch {
      return false;
    }
  }

  /**
   * Reduce a name to letters, digits and simple signs. The name goes into the assistant's
   * instructions, so it must not be able to carry any of its own.
   *
   * :param value: The name.
   * :return: The plain name, at most 40 characters.
   */
  static plain(value) {
    return String(value || "").replace(/[^\p{L}\p{N} &'.-]/gu, " ").replace(/\s+/g, " ").trim().slice(0, 40).trim();
  }

  /**
   * Return the folders an address may keep its manifest in, the most likely first.
   *
   * :param typed: What the visitor typed.
   * :return: The folder addresses, each without a "/" at the end.
   * :raises AddShopError: When it is not a web address.
   */
  static folders(typed) {
    const text = String(typed || "").trim();
    const full = /^https?:\/\//i.test(text) ? text : `https://${text}`;
    if (!text || !AddedShops.allowed(full) || !/[.:]|^localhost/.test(new URL(full).host)) {
      throw new AddShopError("Type the shop's web address, such as https://shop.example.");
    }
    const url = new URL(full);
    const parts = url.pathname.split("/").filter(Boolean);
    const folders = [];
    for (let count = parts.length; count >= 0; count -= 1) {
      folders.push([url.origin, ...parts.slice(0, count)].join("/"));
    }
    // The typed folder, the one above it (a network address ends in a name), and the root.
    return [...new Set([folders[0], folders[1] ?? folders[0], folders.at(-1)])];
  }

  /**
   * Read one of the shop's public files, as any other site would.
   *
   * :param url: The file's address.
   * :return: The response, or null when it cannot be read.
   */
  static async read(url) {
    try {
      const response = await fetch(url, { credentials: "omit", referrerPolicy: "no-referrer", signal: AbortSignal.timeout(AddedShops.TIMEOUT) });
      return response.ok ? response : null;
    } catch {
      return null;
    }
  }

  /**
   * Check an address and describe the shop behind it.
   *
   * :param typed: What the visitor typed.
   * :param listed: The shops this page lists.
   * :return: The shop's name, url, network and says.
   * :raises AddShopError: With what is wrong, when it cannot be added.
   */
  static async check(typed, listed = []) {
    let found = null;
    for (const folder of AddedShops.folders(typed)) {
      const response = await AddedShops.read(`${folder}/agent-manifest.json`);
      const manifest = await response?.json().catch(() => null);
      if (Array.isArray(manifest?.networks) && manifest.networks[0]?.name) {
        found = { folder, manifest };
        break;
      }
    }
    if (!found) {
      throw new AddShopError("This site has no agent that other sites can read. If it is your WordPress shop, install Open Stall and press \"Run the check\" there.");
    }
    const { folder, manifest } = found;
    const last = decodeURIComponent(new URL(/^https?:/i.test(typed.trim()) ? typed.trim() : `https://${typed.trim()}`).pathname.split("/").filter(Boolean).at(-1) || "");
    const entry = manifest.networks.find((network) => network.name === last) || manifest.networks[0];
    if (!/^[\w.-]{1,64}$/.test(entry.name) || typeof entry.hocon !== "string") {
      throw new AddShopError("This shop's agent file is not complete, so its assistant cannot be asked.");
    }
    const network = `${folder}/${entry.name}`;
    const others = [...listed, ...AddedShops.all()];
    if (others.some((shop) => shop.network === network)) {
      throw new AddShopError("This shop is already here.");
    }
    // The assistant calls each shop by the last part of its address.
    if (others.some((shop) => shop.network.split("/").at(-1) === entry.name)) {
      throw new AddShopError(`Another shop here has an agent with the same name, ${entry.name}. Remove that shop first.`);
    }
    const file = new URL(entry.hocon, `${folder}/`).href;
    if (!AddedShops.allowed(file) || !await AddedShops.read(file)) {
      throw new AddShopError("This shop names an agent, but other sites cannot read its file. Its owner can fix that.");
    }
    return {
      name: AddedShops.plain(String(manifest.brand || "").replace(/\s+(assistant|agent)$/i, "")) || new URL(folder).host,
      url: `${folder}/`,
      network,
      says: String(entry.description || "").replace(/\s+/g, " ").slice(0, 160),
    };
  }

  /**
   * Check an address and add the shop.
   *
   * :param typed: What the visitor typed.
   * :param listed: The shops this page lists.
   * :return: The added shop.
   * :raises AddShopError: With what is wrong, when it cannot be added.
   */
  static async add(typed, listed = []) {
    if (AddedShops.all().length >= AddedShops.MAX) {
      throw new AddShopError(`You can add ${AddedShops.MAX} shops. Remove one first.`);
    }
    const shop = await AddedShops.check(typed, listed);
    AddedShops.save([...AddedShops.all(), shop]);
    AddedShops.give(shop);
    return shop;
  }

  /**
   * Remove an added shop.
   *
   * :param network: The shop's network address.
   */
  static remove(network) {
    AddedShops.save(AddedShops.all().filter((shop) => shop.network !== network));
    const front = AddedShops.front();
    if (front) {
      front.tools = front.tools.filter((tool) => tool !== network);
      delete AddedShops.engine.top.network.linkLabels[network];
      const origin = new URL(network).origin;
      if (!AddedShops.all().some((shop) => new URL(shop.network).origin === origin)) {
        AddedShops.engine.runtimeAllowedPeers.delete(origin);
      }
    }
  }

  /**
   * Give the assistant the shops added earlier. Contacts nobody.
   *
   * :param engine: The runtime's engine, after boot.
   */
  static connect(engine) {
    AddedShops.engine = engine;
    AddedShops.all().forEach(AddedShops.give);
  }

  /**
   * Return the front agent's definition in this browser, or null before boot.
   */
  static front() {
    const network = AddedShops.engine?.top?.network;
    return network ? network.getAgentSpec(network.findFrontMan()) : null;
  }

  /**
   * Let the assistant ask one added shop, in this browser only. The runtime still shows
   * the visitor a card before each call.
   *
   * :param shop: The shop.
   */
  static give(shop) {
    const front = AddedShops.front();
    if (!front || front.tools.includes(shop.network)) {
      return;
    }
    front.tools = [...front.tools, shop.network];
    AddedShops.engine.top.network.linkLabels[shop.network] = shop.name;
    AddedShops.engine.runtimeAllowedPeers.add(new URL(shop.network).origin);
  }
}
