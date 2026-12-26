=== BuildbySuyog AI Connections Hub ===
Contributors: suyog
Tags: ai, mcp, openai, claude, chatgpt
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect AI services and AI agents to your site in one place, see which plugins they can work with, and give each one view, read or write access.

== Description ==

BuildbySuyog AI Connections Hub connects your WordPress site to AI in both directions: your site can use AI services, and AI agents can work on your content with only the access you give them.

https://youtu.be/b5O99l02AiI

* **Connect AI agents.** Claude, ChatGPT, Cursor, n8n, Zapier, Make and other tools connect over MCP, OpenAPI or REST. MCP apps such as Claude and ChatGPT connect in one click: you approve them in your dashboard.
* **Choose the access.** Set View, Read or Write for each kind of content, separately for every connection.
* **Drafts only.** Agents prepare the content and a person publishes it. On for new connections.
* **Connect AI services.** Add your API keys for OpenAI, Claude, Gemini, Mistral, Ollama and more, then test them with one click. Keys are encrypted before they are saved.
* **See what works.** The compatibility list shows which of your installed plugins agents can work with, including WooCommerce, Yoast SEO, Rank Math, ACF and Elementor.
* **Undo changes.** Compare an item before and after an agent edited it, and undo the edit.
* **Stay in control.** Every request an agent makes is logged. Pause, expire, sign out or delete a connection at any time.
* **Build on it.** Themes and plugins can use a connected service with `aichub_chat()`, without handling keys.

= Safe by design =

Agents work with content only. Each one acts as an Editor, Author or Contributor, never as an administrator. They cannot delete anything, change settings or files, or manage plugins, themes or users.

== Installation ==

1. Upload the `buildbysuyog-ai-connections-hub` folder to `/wp-content/plugins/`, or install it from Plugins > Add New.
2. Activate the plugin.
3. Go to **AI Connections** in the admin menu.
4. Under **AI services**, add the API keys of the services you use and click **Test connection**.
5. Under **Agent access**, click **Add to Claude**, or paste the address shown there into your AI app. The app opens your site, where you choose its access and approve it. For tools that need a token, use **Add a connection with a token** instead.

== Frequently Asked Questions ==

= What do View, Read and Write mean? =

* **View**: see that items exist (titles, status, dates, links).
* **Read**: View, plus the full content.
* **Write**: Read, plus create and update.

= How does one-click connect work? =

Give your AI app the address shown under Agent access. The app opens your site, where an administrator chooses its access and approves. The app then gets a token for the MCP endpoint only, which lasts one hour and renews itself. It is signed out after 60 days without use, when you sign it out or delete the connection, or when the administrator who approved it is deleted or loses administrator rights.

Your site needs https and any permalink structure except Plain. You can turn this off under Settings.

= What does Drafts only do? =

The agent can create drafts and edit drafts and pending items. It cannot publish, schedule, or change anything that is already live. Its comments wait for approval, and categories and tags are read-only. It is off for connections made before 1.1.

= Can I undo what an agent changed? =

Yes. AI Connections > Changes shows the old and new version of each item an agent edited, and an administrator can undo the edit unless the same fields were changed again later. History stays in your database for 90 days. Change that or turn it off under Settings.

= Which AI tools can I connect? =

* **MCP** (Model Context Protocol): Claude, ChatGPT, Claude Code, Cursor and other MCP clients.
* **OpenAPI**: ChatGPT custom GPT Actions and other OpenAPI tools.
* **REST**: n8n, Zapier, Make and your own scripts.

= Which AI services can my site use? =

Those under External services below, your own Ollama server, or any OpenAI-compatible API.

= Which plugins can agents work with? =

WooCommerce, Yoast SEO, Rank Math, Advanced Custom Fields, Contact Form 7, WPForms, Elementor, The Events Calendar, LearnDash, Tutor LMS, LifterLMS, bbPress, MemberPress, GiveWP, Easy Digital Downloads. Other plugins' post types are detected automatically. The Compatibility screen shows how far each one goes.

= Where are my API keys stored? =

In your WordPress database, encrypted with AES-256. Keys are never stored unencrypted: if your server lacks the OpenSSL PHP extension, the hub refuses to save them. The encryption key is derived from your site's salts. To use your own key, add `define( 'AICHUB_ENCRYPTION_KEY', 'a-long-random-string' );` to wp-config.php before you add keys.

= Which WordPress user does an agent act as? =

Each connection acts as one Editor, Author or Contributor that you choose, or a new user the hub creates. Administrators cannot be chosen, and a connection stops working if its user is ever given administrative rights. It also stops working if the administrator who made it is deleted or loses administrator rights, until another administrator opens it under Agent access and saves it to take it over. Everything the agent writes is credited to that user. Deleting a connection does not delete its user.

= Can an AI agent delete my content? =

No. The hub has no delete or trash action, for any content type, comments included. Publishing is only possible when Drafts only is off and the user the agent acts as may publish (Contributors may not).

= What private data can agents see? =

Agents never see user email addresses, logins, roles or passwords (only the public profiles of people who have published posts), and never see WooCommerce orders or customer data. Password-protected posts behave as they do for a visitor without the password: agents see the title and link, but not the content, excerpt, custom fields or comments, unless the user the agent acts as can edit that post.

= What other safeguards are there? =

Content written by agents is always filtered for unsafe HTML, and new tags or categories are only created when the connection has Write access to them. Connections, access levels and tokens can only be managed in your WordPress dashboard.

= My server removes the Authorization header. =

Send the token in an `X-AICHUB-Token` header.

= How do I use a connected AI service in my own code? =

`$reply = aichub_chat( 'openai', array( array( 'role' => 'user', 'content' => 'Hello' ) ) );` returns the reply text or a WP_Error.

= Can I add my own plugin to the compatibility list? =

Yes. Use the `aichub_resources` filter to add a resource and the `aichub_known_plugins` filter to map your plugin to it.

== External services ==

This plugin connects to the AI services below **only after you add an API key for that service** in AI Connections > AI services, and only for that service. It sends a request when you click Test connection (to list the models your key can use) and whenever you, your theme or another plugin calls `aichub_chat()` (the messages passed to it, the chosen model and your API key). Nothing is sent to any service you have not connected.

* OpenAI (api.openai.com): [Terms](https://openai.com/policies/terms-of-use/), [Privacy](https://openai.com/policies/privacy-policy/)
* Anthropic (api.anthropic.com): [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy](https://www.anthropic.com/legal/privacy)
* Google Gemini (generativelanguage.googleapis.com): [Terms](https://ai.google.dev/gemini-api/terms), [Privacy](https://policies.google.com/privacy)
* Mistral AI (api.mistral.ai): [Terms](https://legal.mistral.ai/terms/commercial-terms-of-service), [Privacy](https://legal.mistral.ai/terms/privacy-policy)
* Groq (api.groq.com): [Terms](https://groq.com/terms-of-use), [Privacy](https://groq.com/privacy-policy)
* xAI (api.x.ai): [Terms](https://x.ai/legal/terms-of-service-enterprise), [Privacy](https://x.ai/legal/privacy-policy)
* DeepSeek (api.deepseek.com): [Terms](https://cdn.deepseek.com/policies/en-US/deepseek-open-platform-terms-of-service.html), [Privacy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html)
* Cohere (api.cohere.ai): [Terms](https://cohere.com/terms-of-use), [Privacy](https://cohere.com/privacy)
* OpenRouter (openrouter.ai): [Terms](https://openrouter.ai/terms), [Privacy](https://openrouter.ai/privacy)
* Together AI (api.together.xyz): [Terms](https://www.together.ai/terms-of-service), [Privacy](https://www.together.ai/privacy)
* Hugging Face (router.huggingface.co): [Terms](https://huggingface.co/terms-of-service), [Privacy](https://huggingface.co/privacy)
* Ollama and "Other OpenAI-compatible API": requests go only to the address you enter.

The plugin also receives requests from AI agents you connect. When an administrator opens the approval screen, your site may download the app's public description from its website: claude.ai for Claude ([Terms](https://www.anthropic.com/legal/consumer-terms), [Privacy](https://www.anthropic.com/legal/privacy)), chatgpt.com for ChatGPT (OpenAI, linked above). No site content is sent, but that website sees your server's IP address. The **Add to Claude** button opens claude.ai with your site's name and MCP address filled in; the ChatGPT button only opens chatgpt.com.

== Screenshots ==

1. One-click connect for Claude and ChatGPT.
2. Access per connection, with Drafts only.
3. Changes: compare before and after, then undo.
4. Compatibility: what agents can do with each plugin.
5. AI services: connect and test API keys.

== Changelog ==

= 1.1 =
* New: one-click connect. Claude, ChatGPT and other MCP apps connect without a token, after an administrator approves them.
* New: Add to Claude and ChatGPT buttons.
* New: Drafts only, so a person publishes.
* New: change history with undo.
* Fixed: REST requests counted more than once toward the rate limit.
* Connections with a token keep working as before.

= 1.0 =
* First release.
