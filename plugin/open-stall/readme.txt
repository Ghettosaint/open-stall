=== Open Stall ===
Contributors: deyangeorgiev5
Tags: ai, woocommerce, chatbot, shopping assistant, ai agents
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.8.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Open your WooCommerce shop to AI shopping agents, and give it its own assistant. Every cart change waits for the visitor's click.

== Description ==

People ask AI assistants what to buy. Most small shops never show up in the answer, and a shop's own chatbot only talks to people who already found the site.

Open Stall makes your shop an open agentic website. It follows the [open agentic web spec](https://github.com/cognizant-ai-labs/agentic-web/blob/main/docs/worldwide_agentic_web_mvp_spec.md). Agents on other websites can ask your shop what it sells, what it costs, if it is in stock, and how shipping and returns work. The answers come from your live catalog.

You write no code. The plugin makes the files from your WordPress settings.

= What you get =

* An "Ask" button on your pages. It opens an assistant that searches your products, articles and pages, and can fill the visitor's cart after they confirm.
* Public files that let agents on other sites find and ask your shop: `agent-manifest.json`, an agent network file, `links.json` and a bridge page.
* A check under Settings > Open Stall that reads those files the way another site does and says what to fix.
* An optional AI proxy, so your visitors can chat without a key of their own. You set the daily limits.

It also works without WooCommerce. Then the assistant answers from your articles and pages.

= Who can do what =

* Agents on other sites can only read what your public pages already show. You can turn this off.
* Nobody sees a visitor's cart except that visitor.
* A site can ask to put a product in a visitor's cart only if you add it to a list. Your shop then opens its own window, and only the visitor's click adds the product.
* The assistant asks before every change to the cart. It cannot pay or place orders.

= Try it =

* [Shop Around](https://shoparound.tororank.com/) is a demo site that asks three demo shops with this plugin and compares their offers.
* [Harbor Goods](https://harbor.tororank.com/) is one of those shops. Press "Ask Harbor Goods".

== Installation ==

1. Install and activate the plugin.
2. In Settings > Permalinks, choose any option except "Plain".
3. If you use WooCommerce, set the shop to "Live" under WooCommerce > Settings > Site visibility.
4. Open Settings > Open Stall, press "Run the check" and fix what it lists.

Visitors now see the "Ask" button. They can use their own AI key, or you can pay for their chats under "Pay for visitors' AI", with the AI provider connected in WordPress or another one.

== External services ==

The assistant needs an AI model, and the plugin does not include one. It uses an outside AI provider. Nothing is sent to any provider until a visitor uses the assistant, or until you turn on "Pay for visitors' AI" and a visitor chats.

What is sent: the visitor's messages in that chat, the assistant's instructions, and the public pages, products and cart contents the assistant reads to answer. The plugin has no tracking and sends nothing to its author.

= When the visitor uses their own key =

The visitor opens "AI model settings" and picks a provider. Their browser then talks straight to that provider. The key stays in their browser and is never sent to your site. When a key is saved, the browser also asks the provider for its list of models, to check the key.

The visitor can pick one of these, or type the address of another provider that uses the OpenAI format:

* Otari, which is the default address and has a "Connect" button that signs the visitor in at otari.ai: [terms](https://otari.ai/terms), [privacy](https://otari.ai/privacy)
* OpenRouter, which has a "Connect" button that signs the visitor in at openrouter.ai: [terms](https://openrouter.ai/terms), [privacy](https://openrouter.ai/privacy)
* OpenAI: [terms](https://openai.com/policies/services-agreement/), [privacy](https://openai.com/policies/privacy-policy/)
* Anthropic: [terms](https://www.anthropic.com/legal/commercial-terms), [privacy](https://www.anthropic.com/legal/privacy)
* Google AI Studio: [terms](https://ai.google.dev/gemini-api/terms), [privacy](https://policies.google.com/privacy)
* Groq: [terms](https://groq.com/terms-of-use), [privacy](https://groq.com/privacy-policy)

= When your site pays =

This is off until you turn it on. Then a visitor's chat goes to your own site, and your server sends it to the AI provider you chose. The provider's own terms and privacy policy apply, such as those above. There are two ways to choose one:

* On WordPress 7.0 or newer, the provider connected under Settings > Connectors. The chat goes through the AI Client in WordPress, which keeps the key.
* Another provider that uses the OpenAI format. You type its address and key. Your site's address and name are sent to it too.

= Other agent sites =

If you list other agent sites under Advanced, your assistant can ask them for help. The visitor sees a card with the site and the question, and nothing is sent before they allow it. The list is empty until you fill it in.

== Frequently Asked Questions ==

= Does it cost anything? =

The plugin is free. The AI model is not always free. Visitors can use their own key, or you can pay a provider for their chats and set a daily limit.

= Where is my AI key kept? =

If you use the provider connected in WordPress, WordPress keeps the key and this plugin never stores it. If you type a key for another provider, it is saved in your site's database. It is used only on your server, and it is never shown to visitors or printed on the settings page. It is deleted when you delete the plugin. Set a spending limit at your provider in both cases.

= Can a stranger use up the AI I pay for? =

Only up to the limits you set. Shoppers have no account, so anyone who can chat can use what one visitor may use. Each call needs a short session that your server signs for that visitor and your site. Each visitor has a daily limit, the whole site has one too, and the model and the length of an answer are fixed on your server.

= Do I need WooCommerce? =

No. Without it, the assistant and other agents can search your articles and pages.

= Can an agent buy something without the shopper? =

No. The assistant can only put products in the cart, and only after the visitor confirms. The visitor pays at your normal checkout.

= The check says other sites cannot read my files. Why? =

Most often a cache or security plugin, or your host, blocks or changes them. The check says which file and what to look at. If you use Cloudflare, "Bot fight mode" can also stop agents that run on servers.

= Does it work with products that have options, such as size? =

Agents can find them, but the assistant cannot add them to the cart yet. It gives the visitor the product's link.

= Where is the source code? =

On [GitHub](https://github.com/Ghettosaint/open-stall). The plugin has no minified files. The `runtime` folder comes from [cognizant-ai-labs/agentic-web](https://github.com/cognizant-ai-labs/agentic-web) under the Apache License 2.0. `runtime/CHANGES.txt` lists our changes. The three small files in `runtime/generated` were made by a tool in that project. They are readable and can be edited by hand.

== Changelog ==

= 0.8.0 =
* The AI you pay for can come from the provider connected in WordPress 7.0 or newer (Settings > Connectors).
* Calls to the AI you pay for need a session that your server signs. Calls sent at the same moment can no longer pass the daily limits.
* If your site uses a cache such as Cloudflare, clear it after this update.

= 0.7.4 =
* Works better on sites without WooCommerce and on large sites.
* With Polylang, the assistant answers from the pages in the visitor's language and links to the right contact page.
* The button and the panel are in Bulgarian on Bulgarian pages.

= 0.7.3 =
* First version on WordPress.org.
* The AI proxy uses the WordPress HTTP API.
* Code from other agent sites is never run.
* Deleting the plugin deletes its settings and the saved AI key.
* Adds a suggested text for your privacy policy.
