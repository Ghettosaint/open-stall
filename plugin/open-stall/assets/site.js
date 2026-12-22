// Opens the assistant panel and boots the browser runtime inside it.
// The plugin prints the panel's markup in the footer and loads this file as a module
// from its own folder. The runtime loads on the first open, so pages stay light for
// visitors who never use the assistant.
import { ChatFollow } from "./chat-follow.js?ver=0.8.0";
import { CartReview } from "./review.js?ver=0.8.0";

/**
 * Boots the runtime in #agent-app and wires the launcher button.
 */
export class AssistantPanel {
  /**
   * The first chat message once the visitor has a key.
   */
  static greeting() {
    return AssistantPanel.text("greeting");
  }

  /**
   * Return one of the panel's texts in the page's language (class-agwp-mount.php).
   *
   * :param key: The text's name.
   * :return: The text.
   */
  static text(key) {
    return globalThis.agwpConfig?.text?.[key] || "";
  }

  /**
   * Show the chat's own few words in the page's language. The runtime has them in English
   * and sets some again on every message, so this watches them.
   *
   * :param app: The chat's root element.
   */
  static translate(app) {
    const words = globalThis.agwpConfig?.text?.words || {};
    const apply = () => {
      const input = app.querySelector("#ns-input");
      if (input && words[input.placeholder] && words[input.placeholder] !== input.placeholder) {
        input.placeholder = words[input.placeholder];
      }
      for (const button of app.querySelectorAll("#ns-send, #ns-newchat")) {
        const word = words[button.textContent];
        if (word && word !== button.textContent) {
          button.textContent = word;
        }
      }
    };
    apply();
    const bar = app.querySelector("#ns-input")?.parentElement;
    if (bar) {
      new MutationObserver(apply).observe(bar, { subtree: true, childList: true, characterData: true, attributeFilter: ["placeholder"] });
    }
  }

  /**
   * The runtime's engine, once booted.
   */
  static engine = null;

  /**
   * The boot in progress, so two clicks boot once.
   */
  static booting = null;

  /**
   * Wire the launcher and the close button. Open at once when the address ends in
   * #assistant.
   */
  static wire() {
    const launcher = document.querySelector(".agwp-launcher");
    const panel = document.querySelector("#agwp-panel");
    const close = panel?.querySelector(".agwp-close");
    if (!launcher || !panel) {
      return;
    }
    launcher.addEventListener("click", () => AssistantPanel.open());
    close?.addEventListener("click", () => AssistantPanel.close());
    panel.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && !event.target.closest("dialog")) {
        AssistantPanel.close();
      }
    });
    if (location.hash === "#assistant") {
      AssistantPanel.open();
    }
    // Links to #assistant anywhere on the page, such as a theme's "Ask" button, open it too.
    document.addEventListener("click", (event) => {
      const link = event.target.closest?.('a[href$="#assistant"]');
      if (link && new URL(link.href, location.href).pathname === location.pathname) {
        event.preventDefault();
        AssistantPanel.open();
      }
    });
    window.addEventListener("hashchange", () => {
      if (location.hash === "#assistant") {
        AssistantPanel.open();
      }
    });
  }

  /**
   * Show the panel and boot the runtime on the first open.
   */
  static async open() {
    const launcher = document.querySelector(".agwp-launcher");
    const panel = document.querySelector("#agwp-panel");
    panel.hidden = false;
    launcher.setAttribute("aria-expanded", "true");
    await AssistantPanel.boot();
    (document.querySelector("#ns-input") || panel.querySelector("h2")).focus?.();
  }

  /**
   * Hide the panel and give focus back to the launcher. The chat stays as it is.
   */
  static close() {
    const launcher = document.querySelector(".agwp-launcher");
    document.querySelector("#agwp-panel").hidden = true;
    launcher.setAttribute("aria-expanded", "false");
    launcher.focus();
  }

  /**
   * Boot the runtime once.
   *
   * :return: The engine, or null when boot failed.
   */
  static boot() {
    if (!AssistantPanel.booting) {
      AssistantPanel.booting = AssistantPanel.start();
    }
    return AssistantPanel.booting;
  }

  /**
   * Load the runtime from the site's root and mount it, then report in the status line.
   *
   * :return: The engine, or null when boot failed.
   */
  static async start() {
    const status = document.querySelector("#assistant-status");
    // The manifest, network and actions are published at the site's root. The runtime
    // is served as static files from the plugin's folder.
    const siteBase = globalThis.agwpConfig?.home || new URL("/", location.href).href;
    const runtimeBase = globalThis.agwpConfig?.runtime || new URL("runtime/", siteBase).href;
    status.textContent = AssistantPanel.text("loading");
    try {
      const { boot } = await import(new URL("index.js", runtimeBase).href);
      const booted = await boot("#agent-app", {
        originUrl: siteBase,
      });
      AssistantPanel.engine = booted.engine;
      if (globalThis.agwpConfig?.shop) {
        // The same module instance the runtime loaded through the manifest.
        const { SiteApi } = await import("./site-actions.js?ver=0.8.0");
        CartReview.install(booted.engine, SiteApi);
      }
      ChatFollow.start(document.querySelector("#agent-app"));
      AssistantPanel.translate(document.querySelector("#agent-app"));
      const needsKey = AssistantPanel.needsKey(booted.engine);
      status.textContent = AssistantPanel.text(needsKey ? "needsKey" : "ready");
      if (needsKey) {
        document.querySelector(".agwp-settings")?.setAttribute("open", "");
      } else {
        AssistantPanel.greet();
      }
      return booted.engine;
    } catch (error) {
      // The page must keep working without the assistant.
      status.textContent = AssistantPanel.text("failed");
      console.error("Assistant startup failed", error);
      return null;
    }
  }

  /**
   * Tell whether the chat needs the visitor's key before it can answer. Same test as the
   * runtime's "API key required" badge (runtime/ui.js).
   *
   * :param engine: The runtime's engine.
   * :return: True when the site neither mocks nor pays for the model and has no key.
   */
  static needsKey(engine) {
    return !engine.mockLLM
      && !engine.publisherFundedLLM
      && (!engine.byokKey || engine.byokKey === "demo");
  }

  /**
   * Replace the runtime's general first message with this site's greeting.
   */
  static greet() {
    const first = document.querySelector("#ns-msgs .ns-msg.bot");
    if (first) {
      first.textContent = AssistantPanel.greeting();
    }
  }
}

AssistantPanel.wire();
