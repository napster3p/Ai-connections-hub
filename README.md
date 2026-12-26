<p align="center">
  <a href="https://wordpress.org/plugins/buildbysuyog-ai-connections-hub/"><img src=".github/images/banner.png" alt="AI Connections Hub by BuildbySuyog: connect AI services and AI agents to WordPress, with view, read or write access you control" width="100%"></a>
</p>

<p align="center">
  <a href="https://wordpress.org/plugins/buildbysuyog-ai-connections-hub/"><img src=".github/images/badge-wordpress-org.svg" alt="Free on WordPress.org"></a>
  <img src=".github/images/badge-wordpress.svg" alt="Requires WordPress 6.2 or later">
  <img src=".github/images/badge-php.svg" alt="Requires PHP 7.4 or later">
  <img src=".github/images/badge-license.svg" alt="Licensed under GPLv2 or later">
</p>

<h3 align="center">Connect Claude, ChatGPT and other AI tools to WordPress, and decide exactly what each one may do.</h3>

<p align="center">
  <a href="https://wordpress.org/plugins/buildbysuyog-ai-connections-hub/"><b>⬇️ Get the plugin</b></a> &nbsp;·&nbsp;
  <a href="https://youtu.be/b5O99l02AiI"><b>🎬 Watch the demo</b></a> &nbsp;·&nbsp;
  <a href="#-screenshots"><b>📸 Screenshots</b></a> &nbsp;·&nbsp;
  <a href="#-quick-start"><b>🚀 Quick start</b></a> &nbsp;·&nbsp;
  <a href="#-for-developers"><b>🧩 For developers</b></a>
</p>

---

AI Connections Hub is a free WordPress plugin that works in both directions. AI agents can work on your content with only the access you give them, and your site can use AI services through your own API keys. Agents connect straight to your site, with no relay service in between.

## 🎬 See it in action

<a href="https://youtu.be/b5O99l02AiI"><img src=".github/images/demo-video.jpg" alt="Play the demo video on YouTube: AI drafts, you publish" width="100%"></a>

One-click connect, Drafts only, and undoing a change an agent made. The video opens on YouTube, and its screens are simulated for clarity.

## ✨ What it does

| | Feature | What you get |
|:-:|---|---|
| 🔌 | **One-click connect** | Add Claude, ChatGPT and other MCP apps by approving them in your dashboard. There is no token to copy. |
| 🎚️ | **Access per connection** | Set View, Read or Write for each kind of content, separately for every AI tool. |
| 📝 | **Drafts only** | Agents prepare the content and a person publishes it. This is on for new connections. |
| ↩️ | **Change history and undo** | Compare an item before and after an agent edited it, then undo the edit. |
| 🧭 | **Compatibility list** | See which of your installed plugins agents can work with, and how far each one goes. |
| 🔑 | **AI services** | Connect OpenAI, Claude, Gemini, Mistral, Ollama and more. Keys are encrypted before they are saved. |
| 📋 | **Activity log** | Every request an agent makes is logged. Pause, expire, sign out or delete a connection at any time. |

## 📸 Screenshots

### 🔌 Connect Claude or ChatGPT in one click

Press **Add to Claude**, or paste the address into your AI app. Your site opens, you choose the access, and you approve it.

<img src=".github/images/one-click-connect.png" alt="Agent access screen with the site's MCP address, an Add to Claude button, a ChatGPT button and one active Claude connection" width="100%">

### 🎚️ Choose the access, content type by content type

Each connection has its own levels for posts, pages, media, products, forms and more. **Drafts only** keeps publishing in human hands.

<img src=".github/images/access-levels.png" alt="Access table with No access, View, Read and Write choices for each content type, and the Drafts only checkbox switched on" width="100%">

### ↩️ See what changed, and undo it

Every edit is shown before and after, with the differences highlighted.

<img src=".github/images/change-history.png" alt="Before and after comparison of a page edited by Claude, with an Undo this change button" width="100%">

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>🧭 Know what works</h3>
      <p>Each installed plugin, and what agents can do with it.</p>
      <img src=".github/images/compatibility.png" alt="Compatibility screen listing installed plugins such as WooCommerce, Contact Form 7 and Yoast SEO with their highest access level">
    </td>
    <td width="50%" valign="top">
      <h3>🔑 Bring your own AI</h3>
      <p>Add an API key and test it with one click.</p>
      <img src=".github/images/ai-services.png" alt="AI services screen listing OpenAI, Anthropic, Google Gemini, Mistral AI, Groq and other services">
    </td>
  </tr>
</table>

## 🎨 Access levels

| Level | What the agent can do |
|---|---|
| ⚪ **No access** | Nothing. |
| 🔵 **View** | See that items exist: titles, status, dates and links. |
| 🟣 **Read** | Everything in View, plus the full content. |
| 🟠 **Write** | Everything in Read, plus create and update. |

There is no delete level, because the plugin has no delete or trash action.

## 🛡️ Safe by design

> [!IMPORTANT]
> Agents work with content only. Each one acts as an Editor, Author or Contributor, never as an administrator. They cannot delete anything, change settings or files, or manage plugins, themes or users.

> [!NOTE]
> Agents never see user email addresses, logins, roles or passwords, and never see WooCommerce orders or customer data.

> [!TIP]
> Only connect AI tools you trust. Content an agent reads is sent to the company that runs that agent.

## 🚀 Quick start

1. In WordPress, go to **Plugins › Add New**, search for **BuildbySuyog AI Connections Hub**, then install and activate it.
2. Open **AI Connections › Agent access** and press **Add to Claude**, or copy the address into your AI app.
3. Choose what the app may do, and approve it.

One-click connect needs https and any permalink structure except Plain. Tools that need a token can use **Add a connection with a token** instead.

## 🤝 Works with

| Kind | Names |
|---|---|
| 🤖 **AI agents and tools** | Claude, ChatGPT, Claude Code, Cursor and other MCP apps; n8n, Zapier and Make |
| 🧠 **AI services** | WordPress AI (Settings › Connectors), OpenAI, Anthropic, Google Gemini, Mistral AI, Groq, xAI, DeepSeek, Cohere, OpenRouter, Together AI, Hugging Face, Ollama, or any OpenAI-compatible API |
| 🧱 **WordPress plugins** | WooCommerce, Yoast SEO, Rank Math, Advanced Custom Fields, Contact Form 7, WPForms, Elementor, The Events Calendar, LearnDash, Tutor LMS, LifterLMS, bbPress, MemberPress, GiveWP and Easy Digital Downloads. Other plugins' own post types are detected automatically. |

## 🧩 For developers

**Connect Claude Code**, then type `/mcp` to sign in:

```bash
claude mcp add --transport http my-site https://example.com/wp-json/buildbysuyog-ai-connections-hub/v1/mcp
```

**Use a connected AI service in your own theme or plugin**, without handling keys:

```php
$reply = aichub_chat( 'openai', array(
	array( 'role' => 'user', 'content' => 'Hello' ),
) );
// Returns the reply text, or a WP_Error.
```

**Endpoints**, all under `/wp-json/buildbysuyog-ai-connections-hub/v1`:

| Endpoint | For |
|---|---|
| `/mcp` | MCP apps |
| `/openapi` | The OpenAPI description, for custom GPT Actions and similar tools |
| REST routes | n8n, Zapier, Make and your own scripts |

**Filters:** `aichub_resources` adds a resource, and `aichub_known_plugins` maps your plugin to it.

<details>
<summary><b>📦 Building the zip and rolling back</b></summary>

Build an installable zip from the current code:

```bash
git archive --format=zip --prefix=buildbysuyog-ai-connections-hub/ -o buildbysuyog-ai-connections-hub.zip HEAD
```

To roll back a site, download an earlier version from [WordPress.org](https://wordpress.org/plugins/buildbysuyog-ai-connections-hub/advanced/) and upload it under **Plugins › Add New › Upload Plugin**, choosing **Replace current with uploaded**.

</details>

## 📄 More

The [readme.txt](readme.txt) has the full FAQ, the changelog and the list of external services with their terms and privacy policies. Questions are welcome in the [support forum](https://wordpress.org/support/plugin/buildbysuyog-ai-connections-hub/).

<p align="center">
  Made by <a href="https://buildbysuyog.com"><b>BuildbySuyog</b></a> · GPLv2 or later
</p>
