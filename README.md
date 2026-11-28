# Quiet Forms for Telegram

A small WordPress plugin with three things:

- **Contact form** `[quiet_form]`: name, phone, message and one optional field of your own. Requests arrive in Telegram.
- **Floating "Message us" button** on every page with a short version of the same form.
- **Review form** `[quiet_review_form]`: reviews wait for your approval in the admin and appear on the site only after you publish them. Show them with `[quiet_reviews]`.

All forms are protected from spam **without captcha and without third-party services**.

Translations included: Ukrainian, Russian. English is the source language.

## Spam protection

Every form has the same protection, all of it on your own server:

| Layer | What it stops |
|---|---|
| Signed one-time token (HMAC with your site salt), fetched only when a person starts typing | Bots that post straight to the endpoint, replayed requests |
| Minimum fill-in time (3 s) and token lifetime (2 h) | Instant bot submissions, stale pages |
| Honeypot field | Bots that fill in every field |
| Rate limits per visitor and for the whole site, with a Telegram alert on a flood | Floods, someone sending the form 100 times |
| Strict link filter: schemes, any domain, "site dot com", IP addresses, e-mails, @usernames, HTML and BBCode links | Link spam. The visitor is asked to remove the link |
| Optional alphabet check for Cyrillic sites | Latin-only spam on Ukrainian or Russian sites |
| Duplicate check: same phone in 30 min, same review in a week | Double clicks, repeated spam |

Bots that are stopped silently get the same "Thank you, sent" answer as people, so they do not learn what stopped them.

## Install

1. Download the repository as ZIP, or `git clone` it into `wp-content/plugins/quiet-forms-for-telegram`.
2. Activate **Quiet Forms for Telegram** in **Plugins**.
3. Open **Settings → Quiet Forms**.

Requirements: WordPress 6.0+, PHP 7.4+.

## Connect Telegram

1. In Telegram, open [@BotFather](https://t.me/BotFather), send `/newbot` and choose a name. BotFather sends you a key like `123456:ABC…`.
2. Paste the key in **Settings → Quiet Forms** and save. The key is stored in the database, never in the code, and is not shown again.
3. Everyone who should receive requests opens the bot in Telegram and presses **Start**.
4. Press **Find who wrote to the bot**, tick the people, save, then press **Send a test**.

Up to 10 recipients. A Telegram group works too: add the bot to it and press **Find** within a day. Afterwards send `/setjoingroups` → **Disable** to BotFather, so nobody can add your bot to other groups.

The bot only sends messages to the recipients you ticked. It never answers other people.

If Telegram is unreachable, the request goes to the fallback e-mail. Every request is also saved in **Requests** in the admin.

## Shortcodes

| Shortcode | What it shows |
|---|---|
| `[quiet_form]` | Contact form |
| `[quiet_review_form]` | Review form |
| `[quiet_reviews count="6"]` | Approved reviews, newest first |

In the block editor, use the **Shortcode** block.

> **Block theme templates.** Inside a template (Site Editor), WordPress runs shortcodes before blocks, so a Shortcode block passes the finished form through `wpautop` and adds stray `<p>` tags. Put the shortcode in a **Custom HTML** block instead. In pages and posts the Shortcode block is fine.

## Settings

- **Contact form:** an optional extra field (for example "Company" or "Order number") with a hint, phone placeholder, note under the button.
- **Floating button:** on/off, title, text, your phone number and which messengers (Viber, Telegram, WhatsApp) to link under the form.
- **Review form:** an optional extra field (for example "City" or "Company") and an optional drop-down (for example "Service") with your choices.
- **Spam and look:** alphabet check, button colour, button text colour.

## For developers

Filters:

| Filter | Use |
|---|---|
| `qft_locale` | Language of the visitor's page, when a multilingual plugin keeps the WordPress locale unchanged. |
| `qft_setting` | Translate or change any setting, for example form texts per language: `( $value, $key )`. Translate the review drop-down in the same order: reviews always store the choice as written in the settings. |
| `qft_client_ip` | Real visitor address behind a proxy or Cloudflare. Only trust a header your proxy sets. |
| `qft_limits` | Rate limits per form. |
| `qft_has_link` | Add your own link patterns: `( $found, $text )`. |
| `qft_reviews` | Change the list of approved reviews. |

Actions: `qft_lead_sent ( $lead, $post_id, $sent )`, `qft_review_submitted ( $post_id )`.

Function for themes: `qft_get_reviews( $count )` returns approved reviews (author, details, safe HTML, date).

CSS variables: `--qft-accent`, `--qft-accent-text`, `--qft-ink`, `--qft-muted`, `--qft-line`, `--qft-radius`, `--qft-font`.

Behind Cloudflare, for example:

```php
add_filter( 'qft_client_ip', function ( $ip ) {
	// Only if the server accepts traffic from Cloudflare only.
	return isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : $ip;
} );
```

### Translations

Source strings: `languages/quiet-forms-for-telegram.pot`. To update after changing strings:

```sh
wp i18n make-pot . languages/quiet-forms-for-telegram.pot --exclude=languages
wp i18n update-po languages/quiet-forms-for-telegram.pot languages/
wp i18n make-mo languages/
```

## Privacy

The plugin stores requests and reviews in your WordPress database and sends requests to Telegram (Telegram's servers). It adds a suggested paragraph to **Settings → Privacy → Policy Guide**. No cookies, no tracking, no external scripts or fonts.

Deleting the plugin removes its settings. Requests and reviews stay in the database until you delete them.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
