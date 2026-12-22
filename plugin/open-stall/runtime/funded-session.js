// funded-session.js — Added by Open Stall.
//
// A shop that pays for its visitors' AI gives each visitor a short session. This gets the
// session, sends it with every model call and starts a new one when it runs out.

/** Calls a site-paid router with a session. */
export class FundedSession {
  static HEADER = "X-Open-Stall-Session";

  /** The session of each router, as a promise, so calls at the same moment share one. */
  static sessions = new Map();

  /**
   * Fetch from a router, with a session when the site pays for it.
   *
   * :param router: The router's base URL when the site pays, or "" for a visitor's own key.
   * :param url: The address to call.
   * :param init: The fetch options.
   * :return: The response.
   */
  static async fetch(router, url, init) {
    if (!router) return fetch(url, init);
    const held = FundedSession.first(router);
    const response = await FundedSession.send(await held, url, init);
    if (response.status !== 401) return response;
    // The session ran out, or the visitor changed networks. Another call may have renewed it.
    if (FundedSession.sessions.get(router) === held) FundedSession.sessions.delete(router);
    const renewed = await FundedSession.current(router);
    return renewed ? FundedSession.send(renewed, url, init) : response;
  }

  /**
   * Call with a session, or without one when the router gives none.
   */
  static send(session, url, init) {
    const headers = session ? { ...init.headers, [FundedSession.HEADER]: session } : init.headers;
    return fetch(url, { ...init, headers });
  }

  /**
   * Return the session for a first try. A page starts one with its own site at once. When
   * another site pays, the page calls that site's AI and nothing else there, so it starts
   * a session only after the AI asks for one with a 401.
   *
   * :param router: The router's base URL.
   * :return: The session, as current() gives it, or "" to try without one.
   */
  static first(router) {
    const own = new URL(router).origin === globalThis.location?.origin;
    return own || FundedSession.sessions.has(router) ? FundedSession.current(router) : "";
  }

  /**
   * Return the router's session, starting one when there is none.
   *
   * :param router: The router's base URL.
   * :return: The session, "" when the router does not use sessions, or null when it did
   *     not answer.
   */
  static current(router) {
    if (!FundedSession.sessions.has(router)) {
      const started = FundedSession.start(router);
      FundedSession.sessions.set(router, started);
      // Ask again next time after a failure, so one lost request does not end the chat.
      started.then((session) => {
        if (session === null && FundedSession.sessions.get(router) === started) FundedSession.sessions.delete(router);
      });
    }
    return FundedSession.sessions.get(router);
  }

  static async start(router) {
    try {
      const response = await fetch(`${router}/session`, { method: "POST" });
      if (response.status === 404) return "";
      return response.ok ? String((await response.json()).session || "") : null;
    } catch {
      return null;
    }
  }
}
