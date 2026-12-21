=== Hum for WooCommerce ===
Contributors: simplyhum
Tags: inventory, warehouse, stock, fulfilment, orders
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your WooCommerce shop to Hum, so paid orders go through Hum's pick, pack and dispatch and your shop shows Hum's stock.

== Description ==

Hum is warehouse, stock and order software from Simply Hum. This plugin connects a WooCommerce shop to a Hum account.

This first version installs the plugin and adds a **WooCommerce > Hum** page. Connecting to Hum, sending orders and showing Hum's stock come in later versions.

**You need a paid Hum account.** The plugin does nothing useful without one. See [Hum's pricing](https://simplyhum.com/pricing/) for what it costs.

= Requirements =

* WordPress 7.0 or later
* WooCommerce 11.0 or later
* PHP 7.4 or later

The plugin works with WooCommerce's new order storage (HPOS) and the block checkout.

== External services ==

This plugin connects your shop to Hum (https://app.simplyhum.com), run by Simply Hum Pty Ltd.

This version sends nothing to Hum. A later version adds a **Connect to Hum** button on the **WooCommerce > Hum** page, and nothing will be sent until you click it. After you connect, the plugin will send Hum your shop's paid orders (the items, prices, the shopper's name, delivery address, email and phone) so Hum can pick, pack and dispatch them, and Hum will send back dispatch, tracking and stock levels.

* Terms of use: https://simplyhum.com/terms-of-use/
* Privacy policy: https://simplyhum.com/privacy-policy/

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin zip under **Plugins > Add New Plugin > Upload Plugin**, then activate it.
3. Open **WooCommerce > Hum**.

== Frequently Asked Questions ==

= Do I need a Hum account? =

Yes, a paid one. The plugin connects your shop to it.

= Does it send anything before I connect? =

No. This version sends nothing at all, and later versions send nothing until you click Connect to Hum.

== Changelog ==

= 0.1.0 =
* First version: installs, and adds the WooCommerce > Hum page.
