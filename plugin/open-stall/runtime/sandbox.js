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
