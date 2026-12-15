// Boots the browser runtime in the page's assistant section. The manifest, network and
// runtime are in this folder.
//
// Cloudflare keeps .js and .css for a day, so every changed file needs a new address:
// raise ?v= here, in index.html and in agent-manifest.json, and name the runtime folder
// after the runtime's commit.
import { ChatFollow } from "./chat-follow.js?v=0.7.3";
import { SHOPS } from "./site-actions.js?v=0.7.3";

/**
 * Mounts the Shop Around assistant.
 */
class ShopAround {
  /**
   * The first chat message once the visitor has a key.
   */
  static GREETING = "Tell me what you are looking for, with a price limit if you have one. I will ask the shops' own assistants, put their offers side by side below, and you buy on the shop's own site.";

  /**
   * Draw the shop cards from the shop list the agent also reads.
   */
  static renderShops() {
    const box = document.querySelector("#shop-cards");
    if (!box) {
      return;
    }
    for (const shop of SHOPS) {
      const card = document.createElement("article");
      card.className = "shop-card";
      const img = document.createElement("img");
      img.src = shop.image;
      img.alt = "";
      img.loading = "lazy";
      img.width = 960;
      img.height = 540;
      const body = document.createElement("div");
      const title = document.createElement("h3");
      const link = document.createElement("a");
      link.href = shop.url;
      link.textContent = shop.name;
      link.style.color = "inherit";
      link.style.textDecoration = "none";
      title.append(link);
      const city = document.createElement("p");
      city.className = "city";
      city.textContent = shop.city;
      const sells = document.createElement("p");
      sells.className = "sells";
      sells.textContent = shop.sells.charAt(0).toUpperCase() + shop.sells.slice(1) + ".";
      const tag = document.createElement("span");
      tag.className = "tag";
      tag.textContent = "Runs Open Stall";
      body.append(title, city, sells, tag);
      card.append(img, body);
      box.append(card);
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
  await ShopAround.start();
}
