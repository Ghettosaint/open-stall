// The actions this site shares with other agent sites, through its action bridge.
// bridge/agent-manifest.json names this module. When another site's assistant calls this
// site's network, the bridge loads it on this site's origin: in a hidden frame for reads,
// in its own window for the cart write.
//
// The reads return only what the public pages show (articles, pages, products, prices,
// stock and policies) and are shared with every site. The cart write is shared only with
// the sites the owner lists in Settings > Open Stall, and the visitor confirms it in the
// shop's window.
import { SiteActions } from "./site-actions.js?ver=0.7.0";
import { CartWindow } from "./cart-window.js?ver=0.7.0";

/**
 * Every site on the web may call these reads: they return only public data.
 */
const EVERY_SITE = ["*"];

/**
 * Turn one of the page's read actions into a shared one, with the same name and input,
 * so the network's instructions fit both.
 *
 * :param definition: The page's action definition.
 * :return: The shared definition.
 */
function shared(definition) {
  return { ...definition, availability: "bridge", callerOrigins: EVERY_SITE };
}

/**
 * Register the shared reads, and the cart write when the owner allows some sites.
 *
 * :param actions: The runtime registry facade with a register(definition) method.
 */
export function registerActions(actions) {
  actions.register(shared(SiteActions.siteInfoAction()));
  actions.register(shared(SiteActions.searchContentAction()));
  actions.register(shared(SiteActions.readContentAction()));
  const config = globalThis.agwpConfig || {};
  if (config.shop) {
    actions.register(shared(SiteActions.searchProductsAction()));
    if (Array.isArray(config.cartCallers) && config.cartCallers.length) {
      actions.register(CartWindow.definition(config.cartCallers));
    }
  }
}
