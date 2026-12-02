=== Zelle for WooCommerce ===
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Accept Zelle payments with manual confirmation. You verify each payment in your own bank account.

== Description ==

Zelle for WooCommerce adds a Zelle payment method to the classic shortcode checkout and to the WooCommerce Checkout block. It is a manual, offline payment method: Zelle has no merchant API and WooCommerce cannot confirm a Zelle transfer automatically, so every order is confirmed by the store owner.

**Payments are confirmed manually.** The plugin never marks an order as paid or processing on its own.

= How the order flow works =

1. The customer chooses Zelle at checkout and places the order.
2. The order is created as **On hold**. Stock is reduced and the cart is emptied, like any other manual payment method.
3. The customer sees the payment instructions on the order received (thank you) page. The same instructions are added to the customer on hold email and the store's new order email. It shows your Zelle recipient, the order number and the exact total.
4. The customer sends the exact order total with Zelle, using the order number as the memo/note.
5. The store owner checks their own bank account for the incoming payment.
6. The store owner moves the order to **Processing** manually.

The plugin does not add a setting to change the order status, does not complete orders, and does not contact Zelle or any other service.

= What each store configures =

Every store enters its own Zelle details in WooCommerce > Settings > Payments > Zelle. Nothing is pre-filled and nothing is shared between stores:

* Zelle recipient (username, email, or phone customers send to) - required
* Optional account name, email address and phone number shown in the instructions
* Title and description shown at checkout
* Full payment instructions with placeholders

= Placeholders =

The instructions field supports these placeholders:

* `{recipient}` - the Zelle recipient configured for the store (or the one stored on the order)
* `{account_name}` - the optional account name
* `{zelle_email}` - the optional Zelle email
* `{zelle_phone}` - the optional Zelle phone
* `{order_number}` - the order number
* `{order_total}` - the exact order total

A line is left out completely when a placeholder on that line has no value, so optional details never leave empty labels in the instructions.

= Zelle and affiliation =

Zelle for WooCommerce is not affiliated with, endorsed by, or sponsored by Zelle, Early Warning Services, LLC, or any bank or credit union. Zelle is a brand of Early Warning Services, LLC. Zelle availability and transaction limits depend on the customer's and the store's own banks.

= Compatibility =

* WordPress 6.4 and newer
* WooCommerce 8.x to 11.x
* PHP 7.4 and newer (tested on PHP 8.3)
* High Performance Order Storage (HPOS) declared compatible
* Cart and Checkout blocks declared compatible; the gateway appears in the classic shortcode checkout and in the Checkout block

= Privacy =

The plugin makes no external network requests, sends no telemetry, and stores only the order meta needed to remember which Zelle recipient was shown to the customer.

= Distribution and translations =

This plugin is distributed as a zip for self-hosted WordPress sites. It is not published in the WordPress.org plugin directory, so WordPress does not provide language packs for it. Translations ship inside the plugin instead: the `Domain Path` header points at `/languages`, the plugin loads that folder itself, and a translated `zelle-gateway-xx_XX.mo` placed there is used. A `zelle-gateway.pot` template is included for translators.

== Installation ==

1. Install the zip through Plugins > Add New > Upload Plugin, or upload the `zelle-gateway` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen. WooCommerce must be active.
3. Go to WooCommerce > Settings > Payments and enable **Zelle**.
4. Enter the Zelle recipient for this store (a Zelle username/tag, an email address, or a phone number), then save.
5. Optionally adjust the title, description and payment instructions.
6. The gateway now appears in the classic checkout and in the Checkout block.

== Frequently Asked Questions ==

= Does this plugin confirm payments automatically? =

No. Zelle has no merchant API, so confirmation is manual. The order stays on hold until you check your bank account and move it to processing.

= What happens if I do not enter a Zelle recipient? =

It stays hidden at checkout, even when enabled, and WooCommerce > Settings > Payments shows a warning that Zelle has no recipient.

= Can customers pay with Zelle on the Checkout block? =

Yes. The gateway is registered for the Cart and Checkout blocks as well as the classic shortcode checkout.

= Where are the instructions shown? =

On the order received (thank you) page, in the customer on hold email, and in the new order email sent to the store.

= Does it work on multiple stores? =

Yes. The plugin contains no store details at all. Each store installs the same zip and enters its own Zelle recipient in its own settings.

== Changelog ==

= 1.0.0 =
* Initial release. Manual Zelle payments for the classic checkout and the Checkout block, with HPOS compatibility.
