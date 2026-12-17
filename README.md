# WooCommerce New Order Popup

Full-screen order alert for the WordPress admin. When a new WooCommerce order arrives while someone is logged in to wp-admin, the plugin shows the order number, total, and date and plays a sound.

**Contributors:** Muhammad Omman  
**Tags:** woocommerce, order notification, popup, sound alert  
**Requires at least:** WordPress 5.0  
**Requires PHP:** 7.0  
**License:** GPLv2 or later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html

## Requirements

- WordPress 5.0 or newer
- PHP 7.0 or newer
- WooCommerce active on the site

Order lookups go through `wc_get_orders()`, which reads High-Performance Order Storage (HPOS) tables when that feature is on and the legacy `shop_order` posts when it is not. The plugin declares `custom_order_tables` compatibility.

## Installation

1. Copy this directory into `wp-content/plugins/woocommerce-new-order-popup`, or upload a zip of the plugin from **Plugins → Add New → Upload Plugin**.
2. Activate **WooCommerce** if it is not already active.
3. Activate **WooCommerce New Order Popup**.
4. Open **Order Popup** in the WordPress admin menu.

## Configuration

| Setting | What it does |
| --- | --- |
| Enable Popup and Sound | Turns alerts on or off. |
| User Roles | Chooses which roles receive the alert. The default is Administrator and Shop manager. |
| Custom Sound (Base64) | Optional `data:audio/...;base64,...` clip. When a value is saved, that clip is played instead of the built-in alert. |

Save the form after changing any of those options. The settings page requires the `manage_options` capability.

### Custom sound

Paste a full data URI, including the prefix:

```text
data:audio/mpeg;base64,SUQz...
```

A short clip is enough. The browser decodes it with the Web Audio API. Browsers will not play the sound until the person has clicked or typed somewhere in wp-admin at least once; after that, later orders can play without another click.

## What happens when an order arrives

While a selected user has a wp-admin screen open, the plugin asks WordPress every few seconds whether any matching orders were created since the previous check. Matching orders open a full-screen popup. **Accept Orders** closes the popup, stops the sound, and opens the WooCommerce orders screen (`edit.php?post_type=shop_order`). When HPOS is the active order store, WooCommerce sends that legacy address to the HPOS orders screen.

Alerts only run in the browser. Closing wp-admin stops the checks. This is not a phone push notification.

## Troubleshooting

- **No popup.** Confirm WooCommerce is active, alerts are enabled, the signed-in user has a selected role, and the order is in a status the check looks for (processing or on-hold).
- **Popup appears but there is no sound.** Click or type anywhere in wp-admin once so the browser allows audio, then place a test order. A custom sound must be an `audio/*` base64 data URI.
- **The popup is behind the admin bar or the order text is not centered.** Hard-refresh wp-admin so the browser drops an older copy of `assets/css/style.css` or `assets/js/script.js`.
- **Orders list did not open.** Use **WooCommerce → Orders**. With HPOS enabled, that screen is `admin.php?page=wc-orders`.

## Development

GitHub Actions lints every PHP file with `php -l` on PHP 7.4, 8.2, 8.3, 8.4, and 8.5, and runs `node --check` on the admin script. The workflow is `.github/workflows/ci.yml`.

Locally:

```bash
find . -path './.git' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/js/script.js
```

Plugin layout:

```text
woocommerce-new-order-popup.php   Bootstrap, settings, and the order check
assets/js/script.js               Admin polling, popup, and alert sound
assets/css/style.css              Full-screen popup layout
```

## Changelog

### 1.0

- Initial release.

## License

GPLv2 or later. See https://www.gnu.org/licenses/gpl-2.0.html.
