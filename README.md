# WooCommerce New Order Popup

Version 1.1.5. Full-screen order alert and Dashboard widget for the WordPress admin. While a selected user has wp-admin open, the plugin checks recent WooCommerce orders, plays a sound, and links each order to its edit screen.

**Contributors:** Muhammad Omman  
**Requires at least:** WordPress 5.0  
**Requires PHP:** 7.0  
**License:** GPLv2 or later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  
**Text Domain:** woocommerce-new-order-popup

## Requirements

- WordPress 5.0 or newer
- PHP 7.0 or newer
- WooCommerce active on the site, including a network-activated WooCommerce on multisite

Order lookups use `wc_get_orders()`. That reads High-Performance Order Storage (HPOS) tables when custom order tables are enabled, and `shop_order` posts when they are not. The plugin declares `custom_order_tables` compatibility on `before_woocommerce_init`.

## What it does

- Shows a full-screen popup for recent orders the current user has not marked viewed.
- Adds a **WooCommerce Order Notifications** widget on the WordPress Dashboard. The widget refreshes on the same interval as the popup.
- Tracks viewed order IDs per user in `_wc_new_order_popup_viewed_orders` (and still reads the legacy `_viewed_orders` user meta).
- Opens HPOS-aware order screens: `admin.php?page=wc-orders` when custom order tables are on, otherwise `edit.php?post_type=shop_order`. Each order link uses `get_edit_order_url()` when WooCommerce provides it.
- Lets an administrator choose the order statuses, how many recent orders to check (1–50), and the refresh interval (5–60 seconds).
- Plays a synthesized WAV alert when no custom sound is saved. A custom sound must be a `data:audio/...;base64,...` URI of at most 1.5 MB.

Alerts run in the browser. Closing wp-admin stops the checks. This is not a phone push notification. Browsers block audio until the person clicks **Enable order sound** once in wp-admin.

## Installation

1. Copy this directory to `wp-content/plugins/woocommerce-new-order-popup`, or upload a zip of the plugin from **Plugins → Add New → Upload Plugin**.
2. Activate WooCommerce if it is not already active.
3. Activate **WooCommerce New Order Popup**.
4. Open **Order Popup** in the WordPress admin menu.

## Settings

The settings page requires the `manage_options` capability. Saving the form uses a nonce, then redirects back to the page (post/redirect/get). Notices are stored in a short-lived per-user transient.

| Setting | What it does |
| --- | --- |
| Enable Popup and Sound | Turns the popup and alert sound on or off. |
| Dashboard Widget | Shows or hides the Dashboard order widget. |
| User Roles | Chooses which roles receive alerts. Only roles with `manage_woocommerce` or `edit_shop_orders` are listed, and saved roles are checked against that list. The default is Administrator and Shop manager. |
| Order Statuses | Statuses used by both the popup and the Dashboard widget. The default is processing and on-hold. |
| Recent Order Limit | How many recent matching orders are queried and shown (1–50). |
| Refresh Interval | How often wp-admin polls and refreshes the widget, in seconds (5–60). |
| Custom Sound (Base64) | Optional `data:audio/...;base64,...` clip up to 1.5 MB. An invalid value is rejected and the previously saved sound is kept. An empty value uses the built-in WAV. |

## Development

From this directory:

```bash
find . -name '*.php' -print0 | xargs -0 -n1 php -l
node --check assets/js/script.js
```

Layout:

```text
woocommerce-new-order-popup.php   Settings, popup, dashboard widget, and order checks
assets/js/script.js               Admin polling, popup, dashboard refresh, and alert sound
assets/css/style.css              Popup and dashboard layout
```

## Changelog

### 1.1.5

- Validate custom sounds as `data:audio/...;base64,...` (whitespace stripped, 1.5 MB limit, strict base64 decode) and keep the previous sound when the submitted value is invalid.
- Limit role choices to roles that can manage WooCommerce orders, and validate saved roles against that list.
- Save settings on `load-toplevel_page_wc-new-order-popup` and redirect, with transient admin notices.
- Check the AJAX nonce before the enabled flag, compare that flag as an integer, and ignore orders whose created date is missing.
- Render popup order text with safe DOM APIs, and cache-bust admin assets with the plugin version plus `filemtime`.
- Register the HPOS compatibility declaration at file scope.

### 1.1.4

- Dashboard widget, per-user viewed order tracking, multisite WooCommerce detection, HPOS order links, configurable statuses, limit, and refresh interval, and a synthesized WAV default alert.
