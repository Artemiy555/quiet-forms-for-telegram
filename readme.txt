=== Quiet Forms for Telegram ===
Contributors: artemiy555
Tags: contact form, telegram, reviews, anti-spam, lead form
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Contact form, floating "Message us" button and review form. Requests arrive in Telegram. Spam protection without captcha.

== Description ==

* Contact form `[quiet_form]`: name, phone, message and one optional field of your own. Requests arrive in Telegram, a copy is kept in the admin, e-mail is the fallback.
* Floating "Message us" button with a short form on every page.
* Review form `[quiet_review_form]`: reviews wait for your approval; show approved ones with `[quiet_reviews]`.

Spam protection without captcha and without third-party services: a signed one-time token, minimum fill-in time, honeypot, rate limits with a flood alert, a strict link filter, an optional alphabet check and duplicate checks. Stopped bots get the same "sent" answer as people.

Translations: Ukrainian, Russian.

= External service =

The plugin sends form requests and review notifications to the Telegram Bot API (api.telegram.org) using the bot key you enter, only to the recipients you choose. Telegram terms: https://telegram.org/tos, privacy: https://telegram.org/privacy

== Installation ==

1. Install and activate the plugin.
2. In Telegram, create a bot with @BotFather and copy its key.
3. Settings → Quiet Forms: paste the key, ask recipients to press Start in the bot, press "Find who wrote to the bot", tick them, save and send a test.
4. Add `[quiet_form]` to a page, or turn on the floating button.

== Frequently Asked Questions ==

= The form shows stray empty lines in a block theme template =

Inside templates WordPress runs shortcodes before blocks. Put the shortcode in a Custom HTML block instead of a Shortcode block.

= My site is behind Cloudflare =

Use the `qft_client_ip` filter to return the visitor address from `CF-Connecting-IP`, so rate limits count visitors and not Cloudflare servers.

== Changelog ==

= 1.0.0 =
* First release.
