# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-11

First public version, for pilot tests with merchants. It is an early development release: install it on a test site or with a merchant who agrees to try it, not yet on a shop that depends on it.

This is a new installation: there is no data to migrate. Requires PHP 8.5, WordPress 7.1 and WooCommerce 11.2 or later; WordPress Multisite is not supported.

Known limits of this version:

- Distributed only from GitHub Releases, without automatic updates. WordPress.org distribution is not planned before 1.0.0.
- The mobile app is distributed separately.
- On a site where MadaCommerce was first activated in English, the "My selection" page keeps its English title after the site switches to French: rename it like any page.
- Classic themes other than Storefront keep their own cart link in the header: see the theme integration guide to place the "My selection" counter.

### Added

**Catalogue on WooCommerce**

- WooCommerce stores the catalogue; MadaCommerce reaches it only through the WooCommerce functions, behind a single adapter. HPOS and the cart and checkout blocks are declared compatible.
- The WooCommerce purchase flow is closed on the server for every product: not purchasable, add to cart and checkout refused (classic and Store API), no payment gateway, Cart and Checkout pages redirected to the "My selection" page and left out of automatic page lists.
- Stock management, customer registration and the "Coming soon" mode are turned off, and WooCommerce no longer forces its setup wizard. No WooCommerce setting is rewritten: they all come back when MadaCommerce is deactivated.
- Prices in Malagasy ariary, whole numbers above zero, shown as "35 000 Ar". Each simple product and each variation is either at a fixed price or on request (`_madacommerce_price_type`); a product on request shows no price at all, and a variable product shows the range of its fixed prices. Themes, blocks, the Store API (`extensions.madacommerce.price_type`) and structured data get the same prices. There are no sale prices.
- Simple and variable products, with global attributes (sizes, colours…), custom attributes and variations that each have their own price mode, price, reference and image. A variable product is published only with a valid variation.
- Saving a new product publishes it, from WordPress Admin, the app or the API; a member can keep it as a draft instead. A new variable product stays a draft until its first valid variation, then is published, unless a member chose to keep it as a draft.
- Products changed directly in WooCommerce are checked against the catalogue rules (`unsupported_type`, `invalid_price`, `price_on_request_has_price`, `sale_price_not_supported`, `parent_price_not_supported`, `invalid_variation_attributes`, `no_valid_variation`). A "MadaCommerce" column of the WooCommerce product list reports them; they are never corrected silently, and MadaCommerce refuses to edit them until they are fixed.

**Public site and contact cart**

- "Add to my selection" button in place of the WooCommerce purchase buttons, with block and classic themes: on product pages with a quantity, in the variation form for the chosen variation, and on simple products in product lists. Variable products in lists link to their page with "Choose options".
- "My selection" counter in place of the theme's cart: the "Mini-Cart" block of block themes, and the header and phone bar carts of Storefront.
- "My selection" page, created when MadaCommerce is activated: the buyer changes quantities (1 to 999), removes lines, and sees the unit prices, subtotals and, when every line has a fixed price, the total.
- "Send on WhatsApp" opens a conversation with the shop, the summary already written; "Send on Messenger" copies the summary and opens the shop's Messenger link. A summary longer than 1,500 characters is shortened in the WhatsApp message and shown in full to copy by hand. Without a contact channel, the buyer is told the shop cannot be contacted yet.
- The selection is kept in the buyer's browser (`localStorage`, key `madacommerce_cart`), without account and without anything sent to the server; tabs stay in step. The public script uses no framework and weighs 6.6 KB compressed. Public pages can be cached.
- Blocks and shortcodes to place the components in any template: "My selection" (`madacommerce/selection-count`, `[madacommerce_selection_count]`), "Contact cart" (`madacommerce/contact-cart`, `[madacommerce_contact_cart]`) and "Add to my selection" (`madacommerce/add-to-selection`, `[madacommerce_add_to_selection]`). They follow the theme's fonts, colours and button styles.
- Additions, removals and copies are announced to screen readers, and the buttons in lists name their product.
- `madacommerce_contact_cart_message` filter, to change the introduction and closing text of the summary.

**WordPress Admin**

- **Settings → MadaCommerce**, for WordPress administrators: configuration checks (WooCommerce active and supported, MGA currency, 0 decimals, settings initialised, first Owner designated, contact cart page published), designation of the first Owner, ownership recovery, creation of a missing contact cart page, and the "Delete all MadaCommerce data" option. Nothing is corrected automatically.
- **MadaCommerce** menu for shop members, in React, loaded only on its own pages:
  - **Overview:** the member's role and the configuration status;
  - **Catalogue:** products with search, filters and thumbnails, product form with images and gallery, variations panel, categories and attributes. Unsaved changes are protected, errors are shown next to their fields, and a conflict with another change offers to reload;
  - **Settings**, for Owners: shop name, WhatsApp number and Messenger link with their switches;
  - **Members**, for Owners: roles, deactivation, reactivation, revocation, and invitations to send, resend or cancel.

**Members and permissions**

- Business roles **Owner** (everything) and **Collaborator** (catalogue), stored in user meta, with MadaCommerce capabilities granted from them only. A WordPress administrator gets no shop role on their own.
- Collaborators are invited by email, with a link valid for seven days. The invitee logs in, or creates the account of the invited address, then accepts. The link's token is stored as a hash and does not stay in the browser history.
- Nobody changes their own role, status or access, and the last active Owner can be neither demoted, deactivated, removed nor deleted from WordPress.
- Each member manages their own name, language and email address; a new address takes effect once confirmed from the email sent to it.

**REST API and mobile app**

- REST API `madacommerce/v1` for the admin screens and the mobile app: products, variations, categories, attributes and their values, media, members, own profile, invitations, settings and configuration status. Responses under `data` (and `meta` for lists), stable error codes, JSON schemas, pagination and filters, ETag and `If-Match` on every change (`428` when missing, `412` when stale), and `503 configuration_error` while the configuration checks fail.
- Mobile authentication with opaque Bearer tokens (access 15 minutes, refresh 30 days), stored only as hashes, one session per device. Each refresh replaces both tokens; a replaced refresh token used again closes the session, except during 30 seconds after the refresh. The tokens only open the MadaCommerce routes.
- Members see and close their own sessions. Sessions end when a member is deactivated or removed and when their password changes; a daily task deletes the expired ones.
- Rate limits on failed logins (progressive waits, never a permanent lockout), invalid refresh tokens and image uploads, with `429 rate_limited` and `Retry-After`. Filters `madacommerce_rate_limits`, `madacommerce_client_ip` and `madacommerce_media_max_size`.
- Image uploads: JPEG, PNG and WebP checked on their content, 10 MB at most, lowered to the server limit. An image still used on the site cannot be deleted.
- Actions `madacommerce_owner_designated`, `madacommerce_member_access_revoked`, `madacommerce_mobile_login` and `madacommerce_upgraded`.

**Installation, updates and uninstallation**

- Requirement checks at activation (PHP 8.5, WordPress 7.1, WooCommerce 11.2, no Multisite), with the reason of a refusal.
- Versioned data migrations, run on their own after an update.
- Deactivation keeps all data. Deleting the plugin removes its scheduled tasks and temporary data, and the rest of its data only when "Delete all MadaCommerce data" is checked. Products, categories, attributes and images are never deleted.
- MadaCommerce calls no external service and collects no data; the buyer's browser opens WhatsApp or Messenger only when the buyer clicks.

**Languages**

- English and French. The French translation covers the admin screens, the setup screen, the public pages and blocks, the emails and the API messages.

**Documentation**

- Installation, configuration, theme integration and developer guides in `docs/`; `readme.txt` in the WordPress.org format.

**Development**

- Automated tests: PHP unit and integration tests (WordPress and WooCommerce), admin and public script tests (Vitest), end-to-end tests of the buyer's path and of the emails (Playwright, Twenty Twenty-Five and Storefront, desktop and phone), API security tests for every route and every kind of user, query count tests, lifecycle tests, and translation checks.
- Continuous integration on two WordPress and WooCommerce versions and two PHP versions. The release archive is built by `bin/build-archive.sh` and checked by `bin/check-archive.sh`: contents, clean installation, Plugin Check without errors or warnings, a request through the API, a public page, deactivation and uninstallation.
- Development sites with wp-env, and Mailpit to catch their emails (`npm run mail:start`).

[Unreleased]: https://github.com/NampoinaRal/mada-commerce/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/NampoinaRal/mada-commerce/releases/tag/v0.1.0
