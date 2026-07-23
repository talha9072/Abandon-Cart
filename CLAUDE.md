# Cart Rescue — Working Notes

## Conventions
- Namespace `CartRescue\`, PSR-4 mapped to `includes/`
- Files named `class-{kebab-name}.php`, one class per file
- All hooks/options/tables/CSS/JS prefixed `cr_` / `cr-`
- Text domain `cart-rescue` on every translatable string
- WordPress Coding Standards, tabs for indentation
- Yoda conditions, no `else` after `return`

## Hard rules
- Every query uses $wpdb->prepare()
- Every AJAX handler: nonce + capability check
- Every output escaped at the point of output
- Order meta via WC CRUD ($order->update_meta_data), never update_post_meta
- Action Scheduler for all recurring work, never wp_cron directly
- No PII in URLs or log messages

## Product positioning (read section 2.5 of the brief)
We are matching Abandoned Cart Lite for WooCommerce feature-for-feature, giving away
what they charge for, and beating them on three things:
1. Bot filtering — their worst reviews are about thousands of fake carts
2. Security — recovery links must NEVER authenticate a user
3. Zero telemetry — no phone-home of any kind

## Autoloader mapping
`CartRescue\Sub\Namespace\ClassName` → `includes/Sub/Namespace/class-class-name.php`
(CamelCase → kebab-case, one class per file, `class-` prefix)

## Current phase
Full build in progress. See ABANDONED_CART_BRIEF.md section 10.

## Commands
- Lint: composer run lint
- Fix: composer run lint:fix
- Analyse: composer run analyse
