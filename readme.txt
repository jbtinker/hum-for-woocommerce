=== Hum for WooCommerce ===
Contributors: simplyhum
Tags: inventory, warehouse, stock, fulfilment, orders
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your WooCommerce shop to Hum, so paid orders go through Hum's pick, pack and dispatch and your shop shows Hum's stock.

== Description ==

Hum is warehouse, stock and order software from Simply Hum. This plugin connects a WooCommerce shop to a Hum account.

Open **WooCommerce > Hum** and click **Connect to Hum**. You approve the connection in Hum and come straight back: nobody copies a key or a password. **Disconnect** is on the same page.

Sending orders and showing Hum's stock come in later versions.

**You need a paid Hum account.** The plugin does nothing useful without one. See [Hum's pricing](https://simplyhum.com/pricing/) for what it costs.

= Requirements =

* WordPress 7.0 or later
* WooCommerce 11.0 or later
* PHP 7.4 or later

The plugin works with WooCommerce's new order storage (HPOS) and the block checkout.

== External services ==

This plugin connects your shop to Hum (https://app.simplyhum.com), run by Simply Hum Pty Ltd.

Nothing is sent to Hum until you click **Connect to Hum** on the **WooCommerce > Hum** page.

* **When you connect:** your browser goes to Hum with your shop's address. After you approve it in Hum, the plugin sends Hum your shop's address, the address Hum should call it at, the site title, currency, whether prices include tax, time zone, and the versions of the plugin, WooCommerce, WordPress and PHP. Hum sends back a key and a secret, which the plugin keeps encrypted with your site's own security keys.
* **Once connected:** the plugin checks in with Hum, and Hum calls your shop to check it can reach it. Later versions send Hum your shop's paid orders (the items, prices, the shopper's name, delivery address, email and phone) so Hum can pick, pack and dispatch them, and Hum sends back dispatch, tracking and stock levels. Card and payment details are never sent.
* **When you disconnect:** the plugin tells Hum, and deletes the secret.
* **If your site is copied** (such as to a staging site) and its address changes, it sends nothing until you say whether it's the real shop.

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

No. Nothing is sent until you click Connect to Hum.

== Changelog ==

= 0.2.0 =
* Connect to Hum and Disconnect on the WooCommerce > Hum page.
* Calls between the shop and Hum are signed, and the secret is kept encrypted.
* A copied site (such as staging) sends nothing until you say whether it's the real shop.

= 0.1.0 =
* First version: installs, and adds the WooCommerce > Hum page.
