// A very small stand-in for the browser's DOM: enough to build the cart window and the
// comparison board, read their text and click their buttons. Not a general DOM.

/**
 * One element.
 */
export class FakeElement {
  constructor(tag) {
    this.tagName = tag.toUpperCase();
    this.children = [];
    this.listeners = {};
    this.attributes = {};
    this.text = "";
  }

  set textContent(value) {
    this.text = String(value);
    this.children = [];
  }

  get textContent() {
    return this.text + this.children.map((child) => (typeof child === "string" ? child : child.textContent)).join("\n");
  }

  append(...nodes) {
    this.children.push(...nodes);
  }

  replaceChildren(...nodes) {
    this.text = "";
    this.children = nodes;
  }

  setAttribute(name, value) {
    this.attributes[name] = value;
  }

  addEventListener(type, listener) {
    this.listeners[type] = listener;
  }

  focus() {}

  scrollIntoView() {}

  click() {
    return this.listeners.click?.();
  }

  /**
   * Find every element under this one that passes a test.
   */
  all(test) {
    const found = [];
    for (const child of this.children) {
      if (typeof child !== "string") {
        if (test(child)) {
          found.push(child);
        }
        found.push(...child.all(test));
      }
    }
    return found;
  }
}

/**
 * Install the globals the page code uses.
 *
 * :param ids: Elements to create for document.querySelector, by "#id".
 * :return: The elements by "#id", and the body.
 */
export function installDom(ids = []) {
  const elements = Object.fromEntries(ids.map((id) => [id, new FakeElement("div")]));
  const body = new FakeElement("body");
  const head = new FakeElement("head");
  globalThis.document = {
    title: "",
    body,
    head,
    documentElement: new FakeElement("html"),
    createElement: (tag) => new FakeElement(tag),
    querySelector: (selector) => elements[selector] || null,
  };
  globalThis.window = { addEventListener() {}, close() {} };
  globalThis.location = new URL("https://shop.example/bridge/action-bridge.html");
  globalThis.matchMedia = () => ({ matches: true });
  // Product names in the tests have no markup, so plain text is enough.
  globalThis.DOMParser = class {
    parseFromString(html) {
      return { querySelectorAll: () => [], body: { textContent: html.replace(/<[^>]+>/g, "") } };
    }
  };
  return { ...elements, body };
}
