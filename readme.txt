=== TACA AI Agent ===
Contributors: tootsolutions
Tags: ai chatbot, chatbot, live chat, arabic, customer support
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI agent that answers your website visitors in Arabic, English and more, day and night, using your own website's content.

== Description ==

TACA puts an AI agent on your website. It learns from your website's pages and answers visitors' questions about your business, products and services, day and night. Serious enquiries are passed to you.

* Ready in about a minute: create your TACA account from the plugin, name your agent, and the chat appears on your website.
* Arabic and English, plus many other languages. Right-to-left layouts are supported.
* Learns your website's pages from your sitemap and links visitors to the right page.
* Add your prices, opening hours and common questions in your TACA dashboard.
* Show or hide the chat at any time.

**This plugin requires a TACA account.** The plugin is free. TACA itself has a 7-day free trial (no card needed), then a paid plan from $29 a month per agent. See [plans and prices](https://tootms.com/#pricing).

Building websites for clients? See [TACA for agencies](https://tootms.com/resellers).

== External services ==

This plugin connects your website to **TACA**, an AI agent service run by TooT Media Solutions FZ LLC (trading as TOOT Solutions), at tootms.com. TACA is needed for the plugin to work: the AI agent and the chat run on TACA.

What is sent, and when:

* **When you click "Start free 7-day trial" or "Sign in to TACA"** in Settings → TACA, your browser goes to tootms.com with: your site address, site name and tagline, your WordPress language, your sitemap address, the address of this settings page, and your email address (only to fill in the sign-up form). Nothing is sent before you click.
* **When you come back to WordPress**, your website sends TACA a one-time code to finish connecting, with your site address, the plugin version and the WordPress version.
* **When you open Settings → TACA, and once a day**, your website asks TACA for your agent's state (setting up, free trial, plan, paused). This uses a private connection key; no visitor data is sent.
* **On your website's pages**, while the chat is shown, visitors' browsers load the chat from https://tootms.com/api/widget.js. Messages that visitors type in the chat are sent to TACA to be answered.
* **When you disconnect or delete the plugin**, your website tells TACA to stop the connection.

TACA [Terms](https://tootms.com/terms) · TACA [Privacy policy](https://tootms.com/privacy)

== Screenshots ==

1. Settings → TACA: start a free trial or sign in. Nothing is sent to TACA before you click.
2. On tootms.com: create your account or sign in, and name your agent.
3. Connected: your agent's state and plan, with buttons to teach it, hide the chat or disconnect.
4. The chat on your website, here an Arabic agent (right to left).

== Installation ==

1. Install and activate the plugin.
2. Go to **Settings → TACA**.
3. Click **Start free 7-day trial** (or **Sign in to TACA** if you already have an account).
4. Create your account on tootms.com and name your agent. You come back to WordPress automatically.
5. The chat appears on your website as soon as your agent is ready (about a minute).

== Frequently Asked Questions ==

= Is the plugin free? =

Yes. The plugin is free and fully working. TACA, the service it connects to, has a 7-day free trial and then a paid plan.

= What happens when the free trial ends? =

Your agent pauses and the chat is removed from your website until you choose a plan. Nothing is deleted.

= Can I use an agent I already have in TACA? =

Yes. Click **Sign in to TACA** and choose the agent.

= Which languages does it speak? =

Arabic, English and many other languages. The first agent uses your WordPress language; you can change it in TACA.

= What happens if I disconnect? =

The chat is removed from your website. Your TACA account, agent and conversations are kept, and you can connect again at any time.

== Changelog ==

= 1.0.0 =
* First public release on WordPress.org.

= 0.2.0 =
* Arabic translation of the settings page.
* The chat window follows the agent's language (Arabic agents read right to left).

= 0.1.1 =
* English text keeps its direction on Arabic (right-to-left) WordPress admin screens.

= 0.1.0 =
* First version: connect from WordPress, agent state, choose a plan, show or hide the chat, disconnect.
