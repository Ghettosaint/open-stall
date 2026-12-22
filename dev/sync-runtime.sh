#!/usr/bin/env bash
# Copies the browser runtime from a checkout of github.com/cognizant-ai-labs/agentic-web
# into the plugin, with two changes so any web server can serve it as static files:
#   1. generated/*.gen.mjs become *.gen.js, and the imports that name them follow.
#      Many hosts send .mjs with a type browsers refuse for modules.
#   2. generated/agent-runner.bundle.js (1.5 MB) is left out. The runtime loads it only
#      for a non-static deployment with ?runner=langchain, which this plugin never uses.
#
# Usage: dev/sync-runtime.sh <path to the agentic-web checkout>
set -euo pipefail

UPSTREAM="${1:?path to the agentic-web checkout}"
HERE="$(cd "$(dirname "$0")" && pwd)"
DEST="$HERE/../plugin/open-stall/runtime"
SRC="$UPSTREAM/skills/agentify-website/runtime"

# Empty the folder and keep it: a running local WordPress may have it mounted.
mkdir -p "$DEST"
find "$DEST" -mindepth 1 -delete
cp -R "$SRC"/. "$DEST"/
rm -f "$DEST/generated/agent-runner.bundle.js"
for f in "$DEST"/generated/*.gen.mjs; do
  mv "$f" "${f%.mjs}.js"
done
grep -rl '\.gen\.mjs' "$DEST" | while read -r f; do
  sed -i 's/\.gen\.mjs"/.gen.js"/g' "$f"
done
# 3. Ask the visitor before every write, not only before irreversible actions. Spec §3.1:
#    the runtime MUST show the destination and arguments before a write or irreversible
#    operation.
patch_line() {
  local file="$1" old="$2" new="$3"
  grep -qF "$old" "$file" || { echo "sync-runtime: patch target not found in $file: $old" >&2; exit 1; }
  OLD="$old" NEW="$new" python - "$file" <<'PY'
import os, sys
path = sys.argv[1]
text = open(path, encoding="utf-8").read()
text = text.replace(os.environ["OLD"], os.environ["NEW"], 1)
open(path, "w", encoding="utf-8", newline="").write(text)
PY
}
patch_line "$DEST/runner.js" \
  'if (action.effect === "irreversible" && typeof ctx.confirmWebsiteActions !== "function") {' \
  'if (action.effect !== "read" && typeof ctx.confirmWebsiteActions !== "function") { // Changed by Open Stall: writes ask too.'
patch_line "$DEST/runner.js" \
  'const confirm = registered.effect === "irreversible" && ctx.isTop' \
  'const confirm = registered.effect !== "read" && ctx.isTop // Changed by Open Stall: writes ask too.'
patch_line "$DEST/index.js" \
  'names.push(directTools && action.effect === "irreversible" ? `${name} (asks you first)` : name);' \
  'names.push(directTools && action.effect !== "read" ? `${name} (asks you first)` : name); // Changed by Open Stall: writes ask too.'

# 4. Let an agent ask the same site twice in one visitor message: once to compare, once to
#    ask the chosen shop to put the product in the cart. Upstream allows one call, so
#    "put the cheapest one in my cart" could never finish. Each call still has its own
#    consent card, and the totals stay bounded (spec section 3.1, "Bound execution").
patch_line "$DEST/engine.js" 'maxRemoteCalls: 4,' 'maxRemoteCalls: 6, // Changed by Open Stall: was 4.'
patch_line "$DEST/engine.js" 'maxCallsPerPeer: 1,' 'maxCallsPerPeer: 2, // Changed by Open Stall: was 1. Compare, then ask for the cart.'
patch_line "$DEST/engine.js" 'deadline: Date.now() + 90_000,' 'deadline: Date.now() + 180_000, // Changed by Open Stall: was 90 s. Visitors read the cards.'

# 5. Never run code from another site. Upstream's sandbox downloads a partner's coded tools
#    and runs them in a worker; the stand-in refuses. The LangChain runner is unused.
rm -f "$DEST/sandbox-worker.js" "$DEST/langchain-runner.mjs"
cat > "$DEST/sandbox.js" <<'EOF'
// sandbox.js — Changed by Open Stall: replaces the upstream file of the same name.
//
// Upstream can download a partner network's "coded tools" and run them in a worker. Open
// Stall never runs code from another site: its own agents use the site actions in
// assets/, and a partner's coded tool is refused here.

export class ToolSandbox {
  async invoke({ className }) {
    throw new Error(`The tool '${className}' is code from another site. This site does not run it.`);
  }

  dispose() {}
}
EOF

# 6. Start a session before calling a router the site pays for (class-agwp-proxy.php). The
#    server signs it, so another program cannot use the shop's AI by making up an Origin.
cat > "$DEST/funded-session.js" <<'EOF'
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
EOF
patch_line "$DEST/llm.js" \
  'import { ProviderHttpError } from "./provider-http-error.js";' \
  'import { ProviderHttpError } from "./provider-http-error.js";
import { FundedSession } from "./funded-session.js"; // Changed by Open Stall.'
patch_line "$DEST/llm.js" \
  'const resp = await fetch(`${this.baseUrl}/chat/completions`, {' \
  'const resp = await FundedSession.fetch(this.publisherFunded ? this.baseUrl : "", `${this.baseUrl}/chat/completions`, { // Changed by Open Stall: was fetch().'

git -C "$UPSTREAM" rev-parse HEAD > "$DEST/UPSTREAM_COMMIT.txt"
cat > "$DEST/CHANGES.txt" <<'EOF'
This folder is the browser runtime from github.com/cognizant-ai-labs/agentic-web
(skills/agentify-website/runtime), at the commit in UPSTREAM_COMMIT.txt, under the
Apache License 2.0 (LICENSE.txt). Changed by the Open Stall plugin's dev/sync-runtime.sh:
- generated/*.gen.mjs were renamed to *.gen.js, and the imports that name them changed.
- generated/agent-runner.bundle.js was left out.
- runner.js and index.js ask the visitor before every write, not only before
  irreversible actions (lines marked "Changed by Open Stall").
- engine.js lets an agent ask the same site twice per visitor message, 6 calls in all and
  within 180 seconds. Upstream: once, 4 calls, 90 seconds.
- sandbox.js was replaced, and sandbox-worker.js removed: code from other sites never runs.
- langchain-runner.mjs was left out.
- funded-session.js was added, and llm.js uses it: a call to an AI the site pays for
  carries a short session from the site's server.
EOF
# The Shop Around demo site uses the same runtime.
SHOPPER="$HERE/../shopper/runtime"
mkdir -p "$SHOPPER"
find "$SHOPPER" -mindepth 1 -delete
cp -R "$DEST"/. "$SHOPPER"/

echo "Runtime synced from $(cat "$DEST/UPSTREAM_COMMIT.txt")"
