=== Cart Rescue for WooCommerce ===
Contributors: cartrescue
Tags: woocommerce, abandoned cart, cart recovery, email, coupons
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 10.9
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Recover abandoned WooCommerce carts with automated email sequences. Coupons, dashboard, exit-intent, and bot filtering that stops fake carts — all free. No telemetry.

== Description ==

Cart Rescue captures the email and cart of shoppers who start checkout but don't finish, then sends a scheduled sequence of recovery emails with one-click links that restore the exact cart and pre-fill checkout.

Everything most plugins charge for is free here — coupon generation, an analytics dashboard, an exit-intent popup, and **bot filtering that stops fake carts inflating your numbers**. No telemetry, no phone-home, and recovery links that can't be used to hijack an account.

**Free features**

* Capture on classic checkout, block checkout, and add-to-cart
* Bot & junk-cart filtering (on by default) — the headline feature
* Unlimited email templates with a full drag-to-reorder sequence
* 22 merge tags with click-to-insert
* One-click recovery links that restore the cart and pre-fill checkout — and never log anyone in
* Coupon generation, per-recipient restriction, and usage tracking
* Exit-intent popup
* Analytics dashboard, open/click tracking, and a per-template performance table
* Product report — abandoned vs recovered per product
* Admin notifications with instant / hourly / daily digest
* Outbound webhooks with HMAC signing and a delivery log
* Unsubscribe, GDPR export / erase / consent, configurable retention
* Importer for switching from another abandoned-cart plugin
* CSV export
* Zero telemetry

== Security ==

Recovery links restore a cart and pre-fill the checkout form — nothing more. They never authenticate anyone, so a forged or leaked link cannot be used to access an account. Every admin action is nonce- and capability-checked, every query is prepared, and template bodies are stored with wp_kses_post().

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` and activate it.
2. WooCommerce must be active.
3. Visit Cart Rescue → Settings to configure sender details and email templates.

== Frequently Asked Questions ==

= Do recovery links log the shopper in? =
No. This is deliberate. The link restores the cart and pre-fills the form only. Shoppers log in normally if they need their account.

= Will bots create fake carts? =
No. A cart row is only created when a real email is captured, and add-to-cart hits from bots are filtered by default. Strict mode silently discards them.

= Does it phone home? =
No. There is no telemetry, tracking server, or deactivation survey.

= Can I import from another abandoned-cart plugin? =
Yes. Tools → Import detects a compatible source plugin and imports carts, templates, and unsubscribes without ever modifying the source data. The merge-tag parser also accepts the other plugin's merge-code syntax as aliases.

== Changelog ==

= 1.0.0 =
* Initial release.
