// The actions this site shares with other agent sites, through its action bridge.
// bridge/agent-manifest.json names this module. When another site's assistant calls this
// site's network, the bridge loads it in a hidden frame on this site's origin. Each read
// runs here, with this site's own code and REST API, and returns only what the public
// pages show: articles, pages, products, prices and stock. Nothing here can see a
// visitor's cart, and nothing here changes anything.
import { SiteActions } from "./site-actions.js";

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
 * Register the shared reads with the bridge's registry.
 *
 * :param actions: The runtime registry facade with a register(definition) method.
 */
export function registerActions(actions) {
  actions.register(shared(SiteActions.siteInfoAction()));
  actions.register(shared(SiteActions.searchContentAction()));
  actions.register(shared(SiteActions.readContentAction()));
  if (globalThis.agwpConfig?.shop) {
    actions.register(shared(SiteActions.searchProductsAction()));
  }
}
