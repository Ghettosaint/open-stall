// Boots the browser runtime in the page's assistant section. The manifest, network and
// runtime are in this folder.
import { ChatFollow } from "./chat-follow.js";

/**
 * Mounts the Shop Around assistant.
 */
class ShopAround {
  /**
   * The first chat message once the visitor has a key.
   */
  static GREETING = "Tell me what you are looking for, with a price limit if you have one. I will ask the shops' own assistants and compare their answers. You buy on the shop's site.";

  /**
   * Boot the runtime and report in the status line.
   *
   * :return: The engine, or null when boot failed.
   */
  static async start() {
    const status = document.querySelector("#assistant-status");
    const base = new URL("./", import.meta.url).href;
    try {
      const { boot } = await import("./runtime/index.js");
      const booted = await boot("#agent-app", {
        originUrl: base,
        sandboxWorkerUrl: new URL("runtime/sandbox-worker.js", base).href,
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
  await ShopAround.start();
}
