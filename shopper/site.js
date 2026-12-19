// Boots the browser runtime in the page's assistant section. The manifest, network and
// runtime are in this folder.
//
// Cloudflare keeps .js and .css for a day, so every changed file needs a new address:
// raise ?v= here, in index.html and in agent-manifest.json, and name the runtime folder
// after the runtime's commit.
import { ChatFollow } from "./chat-follow.js?v=0.8.0";
import { SHOPS } from "./site-actions.js?v=0.8.0";
import { AddedShops, AddShopError } from "./added-shops.js?v=0.8.0";

/**
 * Mounts the Shop Around assistant.
 */
class ShopAround {
  /**
   * The first chat message once the visitor has a key.
   */
  static GREETING = "Tell me what you are looking for, with a price limit if you have one. I will ask the shops' own assistants, put their offers side by side below, and you buy on the shop's own site.";

  /**
   * Draw a card for each listed shop and each one the visitor added.
   */
  static renderShops() {
    const box = document.querySelector("#shop-cards");
    if (!box) {
      return;
    }
    box.replaceChildren(
      ...SHOPS.map((shop) => ShopAround.card(shop, shop.city, `${shop.sells.charAt(0).toUpperCase()}${shop.sells.slice(1)}.`, "Runs Open Stall")),
      ...AddedShops.all().map((shop) => ShopAround.card(shop, new URL(shop.url).host, shop.says, "Added by you")),
    );
  }

  /**
   * Build one shop's card. An added shop has no photo and gets a Remove button.
   *
   * :param shop: The shop.
   * :param place: The line under its name.
   * :param text: What it sells, or says about itself.
   * :param label: The tag's text.
   * :return: The card.
   */
  static card(shop, place, text, label) {
    const card = document.createElement("article");
    card.className = "shop-card";
    if (shop.image) {
      const img = document.createElement("img");
      img.src = shop.image;
      img.alt = "";
      img.loading = "lazy";
      img.width = 960;
      img.height = 540;
      card.append(img);
    } else {
      const initial = document.createElement("div");
      initial.className = "shop-initial";
      initial.setAttribute("aria-hidden", "true");
      initial.textContent = shop.name.charAt(0).toUpperCase();
      card.append(initial);
    }
    const body = document.createElement("div");
    body.className = "shop-body";
    const title = document.createElement("h3");
    const link = document.createElement("a");
    link.href = shop.url;
    link.textContent = shop.name;
    link.style.color = "inherit";
    link.style.textDecoration = "none";
    title.append(link);
    const city = document.createElement("p");
    city.className = "city";
    city.textContent = place;
    const sells = document.createElement("p");
    sells.className = "sells";
    sells.textContent = text;
    const tag = document.createElement("span");
    tag.className = "tag";
    tag.textContent = label;
    body.append(title, city, sells, tag);
    if (!shop.image) {
      const remove = document.createElement("button");
      remove.type = "button";
      remove.className = "shop-remove";
      remove.textContent = `Remove ${shop.name}`;
      remove.addEventListener("click", () => {
        AddedShops.remove(shop.network);
        ShopAround.renderShops();
        document.querySelector("#add-shop-status").textContent = `${shop.name} is removed.`;
        document.querySelector("#add-shop-address").focus();
      });
      body.append(remove);
    }
    card.append(body);
    return card;
  }

  /**
   * Wire the "Add another shop" form. A link such as ?add=shop.example fills the address
   * in; the visitor still presses the button, so a link alone adds nothing.
   */
  static wireAddShop() {
    const form = document.querySelector("#add-shop");
    const input = document.querySelector("#add-shop-address");
    const status = document.querySelector("#add-shop-status");
    const button = form.querySelector("button");
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      button.disabled = true;
      status.className = "";
      status.textContent = "Reading the shop's public agent files…";
      try {
        const shop = await AddedShops.add(input.value, SHOPS);
        input.value = "";
        status.className = "add-ok";
        status.textContent = `${shop.name} is added. The assistant can ask it from your next question on.`;
        ShopAround.renderShops();
      } catch (error) {
        status.className = "add-failed";
        status.textContent = error instanceof AddShopError ? error.message : "This address could not be checked. Try again.";
      } finally {
        button.disabled = false;
      }
    });
    const wanted = new URLSearchParams(location.search).get("add");
    if (wanted) {
      input.value = wanted.slice(0, 200);
      form.scrollIntoView({ block: "center" });
    }
  }

  /**
   * Boot the runtime and report in the status line.
   *
   * :return: The engine, or null when boot failed.
   */
  static async start() {
    const status = document.querySelector("#assistant-status");
    const base = new URL("./", import.meta.url).href;
    try {
      const { boot } = await import("./runtime-0fcb116-2/index.js");
      const booted = await boot("#agent-app", {
        originUrl: base,
        sandboxWorkerUrl: new URL("runtime-0fcb116-2/sandbox-worker.js", base).href,
      });
      ChatFollow.start(document.querySelector("#agent-app"));
      const engine = booted.engine;
      AddedShops.connect(engine);
      const needsKey = !engine.mockLLM && !engine.publisherFundedLLM && (!engine.byokKey || engine.byokKey === "demo");
      status.textContent = needsKey
        ? "Add your AI provider key in AI model settings to start."
        : "Assistant ready.";
      if (needsKey) {
        document.querySelector(".assistant-settings")?.setAttribute("open", "");
      } else {
        const first = document.querySelector("#ns-msgs .ns-msg.bot");
        if (first) {
          first.textContent = ShopAround.GREETING;
        }
      }
      return engine;
    } catch (error) {
      status.textContent = "The assistant could not load.";
      console.error("Assistant startup failed", error);
      return null;
    }
  }
}

if (typeof window !== "undefined") {
  ShopAround.renderShops();
  ShopAround.wireAddShop();
  await ShopAround.start();
}
