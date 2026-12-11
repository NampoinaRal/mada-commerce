=== MadaCommerce ===
Tags: catalogue, contact cart, whatsapp, messenger, madagascar
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.5
Requires Plugins: woocommerce
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product catalogue and contact cart for Malagasy merchants: buyers send their selection to the seller via WhatsApp or Messenger.

== Description ==

MadaCommerce helps merchants in Madagascar present their products online and receive requests from buyers, without a checkout or online payment. Buyers browse the catalogue, gather products in a selection, and send it to the shop on WhatsApp or Messenger, where the sale goes on in conversation.

**For buyers**

* An "Add to my selection" button replaces the WooCommerce purchase button, on product pages and in product lists, with classic and block themes.
* The "My selection" page lists the chosen products with their quantities and, when the prices are fixed, the subtotals and total.
* "Send on WhatsApp" opens a conversation with the shop, the summary already written. "Send on Messenger" copies the summary and opens the shop's Messenger page.
* The selection is kept in the browser: no account, no checkout.

**For the merchant**

* Prices in Malagasy ariary (MGA), fixed or "on request". A product on request shows no price.
* Simple products, and variable products with sizes, colours or other options.
* Categories, attributes and product images, managed from the shop screens in WordPress Admin or from the MadaCommerce mobile app.
* Shop members are Owners or Collaborators, separate from WordPress roles. Owners invite Collaborators by email, manage the members and the shop settings. Collaborators manage the catalogue.
* A configuration diagnostic checks the WooCommerce settings MadaCommerce needs.

**What it changes in WooCommerce**

WooCommerce stores the catalogue. Its purchase flow is disabled: no cart, checkout or payment, and stock management is ignored. Products, categories, attributes and images stay ordinary WooCommerce and WordPress content.

**Mobile app and API**

The MadaCommerce app for Android signs in to the shop through the plugin's REST API (`madacommerce/v1`), with sessions that each member can see and end. The app is distributed separately.

Available in English and French.

This version is an early development release, distributed from GitHub.

== Installation ==

1. Install and activate WooCommerce 11.2 or later.
2. In Plugins > Add New > Upload Plugin, upload the MadaCommerce archive, then activate it.
3. In WooCommerce > Settings, set the currency to Malagasy ariary (MGA) with 0 decimals.
4. Go to Settings > MadaCommerce. Check the configuration, then designate the first shop Owner.
5. In MadaCommerce > Settings, enter the shop's name and its WhatsApp number or Messenger link.

MadaCommerce creates the "My selection" page on activation. One WordPress installation is one shop; WordPress Multisite is not supported.

== Frequently Asked Questions ==

= Can buyers pay online? =

No. Buyers send their selection to the shop, and the merchant agrees on the price, payment and delivery with them in the conversation.

= Does MadaCommerce change my products when I deactivate or delete it? =

No. Products, variations, categories, attributes and images are never deleted. Deactivating keeps all MadaCommerce data. Deleting the plugin removes its data only if "Delete all MadaCommerce data" is checked in Settings > MadaCommerce.

= Which themes work? =

Block themes such as Twenty Twenty-Five, and classic WooCommerce themes such as Storefront. The "My selection" counter replaces the theme's cart icon.

== External services ==

MadaCommerce does not connect to any external service from the server, and collects no usage data.

On the "My selection" page, the buyer's own browser opens:

* WhatsApp (https://wa.me), when the buyer clicks "Send on WhatsApp": the link carries the shop's number and the summary of the selection. See the WhatsApp terms (https://www.whatsapp.com/legal/terms-of-service) and privacy policy (https://www.whatsapp.com/legal/privacy-policy).
* The Messenger link the shop entered, when the buyer clicks "Send on Messenger": the summary is copied to the buyer's clipboard, not sent in the link. See the Meta terms (https://www.facebook.com/terms) and privacy policy (https://www.facebook.com/privacy/policy).

Nothing is sent until the buyer clicks one of these buttons.

== Privacy ==

* The buyer's selection is stored in their browser only.
* For each shop member, MadaCommerce stores their role, their status and their app sessions: device type and name, creation date and last activity. It stores no IP address; failed sign-ins are counted under a hash of the address, for a day at most.
* Ended and expired sessions are removed by a daily task.
* Invitations keep the invited email address and their status (pending, accepted, cancelled or expired).

== Changelog ==

See CHANGELOG.md in the plugin folder for the full list of changes.

= 0.1.0 =
First public version, for pilot tests with merchants.

* Catalogue on WooCommerce with prices in ariary, fixed or on request, simple and variable products; the WooCommerce purchase flow is closed.
* "Add to my selection" buttons, "My selection" counter and contact cart, sent to the shop on WhatsApp or Messenger.
* Shop screens in WordPress Admin: catalogue, settings, members and invitations.
* Owner and Collaborator roles, separate from WordPress roles.
* REST API and sign-in for the MadaCommerce mobile app.
* English and French.
