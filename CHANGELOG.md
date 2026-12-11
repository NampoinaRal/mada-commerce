# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- New products are published by default, from WordPress Admin, the app and the API: saving a product puts it on the site. A new variable product stays a draft until its first valid variation, then is published, unless a member chose to keep it as a draft. Before, every new product was a draft and the shop looked empty.
- Installation, configuration and developer guides (`docs/installation.md`, `docs/configuration.md`, `docs/developer.md`), with an index in `docs/README.md`. The developer guide covers the capabilities, the data stored, the hooks and the REST API: authentication, responses, errors, ETags, rate limits and endpoints.
- French translation of the whole plugin: admin screens, setup screen, public pages, emails, API messages and blocks. WordPress uses it on sites in French. `bin/check-translations.sh`, run in CI, checks that the translations are complete and their compiled files up to date.
- The release archive check runs Plugin Check, the checks of the WordPress.org review: any error or warning fails the check.
- Development: Mailpit catches the emails of the wp-env sites (`npm run mail:start`, inbox at http://localhost:8025), and end-to-end tests open the links of the emails: an invitation through to an active Collaborator, a resent invitation whose old link stops working, and the confirmation of a new email address.
- Lifecycle tests: first activation, reactivation, network activation refused, deactivation, upgrade from version 0.1, and uninstallation with and without "Delete all data".
- `bin/build-archive.sh` builds the release archive, and `bin/check-archive.sh` installs it on a new site and checks it. Both run in CI.
- Security tests of the API: every route is called as a visitor, a WordPress administrator without a shop role, a deactivated member, a Collaborator and an Owner, and a new route fails the tests until its access is declared. Scripts and markup in text fields, SQL in filters, values of the wrong type, bodies that are not objects, files disguised as images, and secrets in responses are covered too.
- The buyer sends the selection from the contact cart through the channels the Owner enabled with a valid contact. "Send on WhatsApp" opens a conversation with the shop's number and the summary pre-filled. "Send on Messenger" copies the summary to the clipboard, opens the shop's Messenger link and invites the buyer to paste it. When the copy fails, the summary is shown to copy by hand. The selection is never emptied after sending.
- Summary sent to the shop, in plain text: an introduction naming the shop, the numbered products with their variation, quantity, link and, when they have a fixed price, unit price and subtotal, the total when every product has a fixed price, and a note on prices. Products without a fixed price show no price.
- A summary longer than 1,500 characters is shortened in the WhatsApp message to the first products, followed by the number of products left out; the full summary is copied and shown to copy by hand.
- Without a contact channel, the cart stays usable, the "Send my selection" button is disabled and the buyer is told the shop has not set up a way to contact it. While the selection is empty, the channel buttons are disabled.
- `madacommerce_contact_cart_message` filter: changes the introduction and the closing text of the summary, never its product lines or total.
- The contact cart changes the quantity of each line (1 to 999) and removes lines, saved at once in the browser and followed by the other tabs and the counter. A quantity out of range is brought back within the limits with an explanation; a line is only removed with its "Remove" button, after which the focus moves to the next line and screen readers hear which product was removed.
- The contact cart shows the unit price and subtotal of each line with a fixed price, the total only when every line has a fixed price, and a note that prices are those of the time of selection. Lines without a fixed price show no price at all. Amounts are added up without rounding.
- The "My selection" counter replaces the WooCommerce cart indicators of themes, which always showed an empty cart: the "Mini-Cart" block of block themes (keeping its typography), and the header cart and phone bar cart of Storefront.
- Theme integration guide (`docs/theme-integration.md`).
- End-to-end tests of the buyer's path with Playwright (`npm run test:e2e`), with Twenty Twenty-Five and Storefront at desktop and phone sizes, run in CI after the integration tests.
- "Add to my selection" button where WooCommerce had its purchase button, in classic and block themes: on the page of a simple product with a quantity, in the variation form of a variable product for the chosen variation, and on simple products in product lists. A message announced to screen readers confirms each addition, with a link to the contact cart. Variable products in lists link to their page with "Choose options". In lists, the accessible names of these buttons and links name the product after their visible text.
- "Add to my selection" block (`madacommerce/add-to-selection`) and shortcode (`[madacommerce_add_to_selection id="…"]`) to place the button in other templates.
- The variation data given to the product page includes the amount added to the selection (`unit_price`).
- Contact cart page "My selection", created when MadaCommerce installs its data (also on sites already using it), marked in the list of pages; the diagnostic reports it when it is missing and the setup screen creates it again.
- Public components as blocks and shortcodes: "My selection" (`madacommerce/selection-count`, `[madacommerce_selection_count]`), a link to the contact cart with the number of articles, and "Contact cart" (`madacommerce/contact-cart`, `[madacommerce_contact_cart]`), which lists the selection for now. They use the theme's fonts and colours and accept block styles.
- Selection kept in the browser (`localStorage`, key `madacommerce_cart`, version 1): one line per product or variation, quantities added up, lines checked when read, tabs kept in step, an unreadable selection reported then emptied, and a fallback within the page when the browser refuses to store. The public script is 6.6 KB compressed and uses no framework.
- Store API products tell their displayed price mode (`extensions.madacommerce.price_type`).
- Catalogue screen in WordPress Admin (`madacommerce_manage_catalog`): product list with search, status, type, category and price filters, pages kept in the URL, thumbnails, prices as on the public site, and deletion to the trash.
- Simple product form: name, descriptions, fixed price or price on request, reference, categories, visibility, main image and ordered gallery. Only changed fields are sent; unsaved changes are protected; server errors are shown next to their fields; a conflict offers to reload; products changed outside MadaCommerce are read-only with their reasons and can still be deleted.
- Image picker limited to the images MadaCommerce can use, with upload and an optional description for accessibility.
- `GET /media?include=…` returns only the given media, so a page of products loads its thumbnails in one request.
- Variable products in the product form: type chosen at creation, global attributes (values as checkboxes) and custom attributes (free values), shown on the product page or used for variations, and a variations panel to add, edit and delete variations with their own values, price mode, price, reference and image. Invalid variations show their reasons.
- Catalogue tabs Products, Categories and Attributes. Categories: tree with search, product count, add and edit in a dialog (parent, description, image) and deletion with the reason of a refusal. Attributes: list, creation, settings (name, identifier, order of the values, archives) and values to add, rename and delete; attributes and values in use cannot be deleted.
- Settings screen for Owners: shop name, WhatsApp number and Messenger link with their switches, values as stored by the server (normalized number), links to try them, a warning while no contact channel is enabled, errors next to their fields, and protection of unsaved changes.
- Members screen for Owners: members with search, role and status filters; change of role, deactivation, reactivation and revocation, each confirmed and refused with its reason (last active Owner, own account). Invitations tab: invite a collaborator by email, see each invitation's status, validity and author, resend or cancel it, with a warning when the email could not be sent.

- WordPress Admin application in React, built with `@wordpress/scripts` and loaded only on the MadaCommerce pages: an "Overview" page for every active member shows their role, the configuration status and the screens they can open. Each page requires a MadaCommerce capability.
- API client of the admin screens: response envelope, ETag and `If-Match`, stable error codes, automatic renewal of an expired REST nonce, and error notices offering to reload after a conflict or to try again after a network failure.
- Admin screens tests with Vitest and Testing Library; JavaScript and SCSS linting; CI job for the admin screens; release archive built with the compiled screens; `npm run i18n:pot` extracts the JavaScript strings from the built file.

- REST API `madacommerce/v1` foundation: `data` / `meta` response envelope, stable error codes, `invalid_request` for malformed requests, `503 configuration_error` while the catalogue configuration is wrong, ETag / If-Match on PATCH and DELETE (`428` when missing, `412` when stale), and JSON schemas of the resources.
- Access through the WordPress session (cookie + REST nonce): active Owners and Collaborators only; WordPress administrators without a business role are refused.
- Products endpoints (`/products`, `/products/{id}`): list with pagination, search (name, descriptions, SKU including variation SKUs), filters (`status`, `type`, `category`, `price_type`) and ordering; creation as draft; partial update; move to trash. Every write enforces the catalogue rules: supported types, immutable type, MGA prices, price modes, categories, images, global and custom attributes, and publication of variable products only with a valid variation.
- Variations endpoints (`/products/{id}/variations`, `/products/{id}/variations/{variation_id}`): attributes checked against the product, own price mode and price, SKU and image; the last valid variation of a published product is protected (`409 last_variation_protected`).
- Products changed outside MadaCommerce are readable with their compatibility report and can be deleted, but not modified (`422 product_incompatible`).
- Categories endpoints (`/categories`, `/categories/{id}`): hierarchy with loop protection, unique names per level, image, product count; categories with products or sub-categories, and the WooCommerce default category, cannot be deleted.
- Global attributes endpoints (`/attributes`, `/attributes/{id}`) and their terms (`/attributes/{id}/terms`, `/attributes/{id}/terms/{term_id}`): a slug change is followed by products and variations; term slugs never change; attributes and terms in use cannot be deleted.
- Media endpoints (`/media`, `/media/{id}`): JPEG, PNG and WebP uploads checked on their content, 10 MB limit (filter `madacommerce_media_max_size`) lowered to the server limit; only images uploaded through MadaCommerce or used by the catalogue are listed; a media used anywhere on the site cannot be deleted.
- Members endpoints (`/users`, `/users/{id}`, `/users/{id}/role`, `/users/{id}/status`): Owners list members, change roles and statuses, and revoke access; nobody changes their own role, status or access, and the last active Owner is protected. Deactivation and revocation fire `madacommerce_member_access_revoked`.
- Personal profile (`/users/me`) for every member: names, description, language and email address, which changes only after confirmation through a link sent to the new address.
- Invitations endpoints (`/invitations`, `/invitations/{id}`, `/invitations/{id}/resend`, `/invitations/{id}/accept`): Collaborator invitations valid for seven days, sent by email, with tokens stored as a hash; one active invitation per address; resend replaces the token.
- Invitation acceptance page: the link from the email moves the token to a short-lived HttpOnly cookie, then lets the invitee log in, or create the account of the invited address, and confirm.
- Settings endpoints (`/settings`): shop name and contact channels, with WhatsApp numbers normalized to international digits and Messenger links restricted to m.me, messenger.com and facebook.com.
- Mobile authentication (`/auth/login`, `/auth/refresh`, `/auth/logout`): opaque Bearer tokens (access 15 minutes, refresh 30 days) stored only as hashes, one session per device in user metadata. Refresh rotates both tokens; a replaced refresh token used again closes the session (`401 refresh_token_reused`), except during 30 seconds after the rotation, when the same new pair is returned. One refresh at a time per session. Tokens only open the MadaCommerce routes.
- Sessions endpoints (`/auth/sessions`, `/auth/sessions/{id}`, `/auth/sessions/revoke-others`): every member lists and closes their own sessions.
- Mobile sessions end when a member is deactivated or removed and when the password is reset or changed; a daily WP-Cron task deletes expired and old revoked sessions.
- Rate limiting on login (per account and address, per account, per address, with progressive locks and no account lockout), on invalid refresh tokens and on media uploads: `429 rate_limited` with `Retry-After`; limits filterable through `madacommerce_rate_limits`, client address through `madacommerce_client_ip`.
- `GET /system/status`: configuration checks for every active member, available even when the catalogue is blocked.
- Plugin bootstrap with Composer classmap autoloading and the `MadaCommerce\` namespace.
- Requirement checks (PHP 8.5, WordPress 7.1, WooCommerce 11.2) at activation; WordPress Multisite is refused.
- Configuration diagnostic: WooCommerce active and supported, MGA currency, 0 price decimals, plugin initialised, first Owner designated. Nothing is corrected automatically.
- Business roles Owner and Collaborator stored in user metadata, with capabilities granted dynamically and never through WordPress roles.
- Protection against deleting the WordPress account of the last active Owner.
- Settings > MadaCommerce setup screen: first Owner designation, ownership recovery, "delete data on uninstall" option.
- "MadaCommerce" menu for shop members.
- WooCommerce adapter as the single entry point to WooCommerce; HPOS and cart/checkout blocks compatibility declared.
- Activation, deactivation (scheduled tasks cleared, data kept) and opt-in uninstall cleanup (catalogue never deleted).
- Data schema versioning with additive migrations.
- PHPCS (WPCS + PHPCompatibilityWP), PHPUnit unit and integration suites, wp-env environment, GitHub Actions CI.
- WooCommerce purchase funnel closed on the server for every product: not purchasable, add to cart and checkout rejected (classic and Store API), no payment gateway, Cart and Checkout pages redirected to the contact cart page (or the shop page until it exists).
- Price modes `fixed` and `on_request` per simple product and per variation (`_madacommerce_price_type`), deduced without writing for products created in WooCommerce.
- MGA price rules (whole number of ariary, strictly positive) and public display such as "35 000 Ar"; products and variations on request show no price at all, and variable products show the range of their fixed prices only.
- Variations without a price stay selectable on the product page; their price mode is exposed to the variation script as `price_type`.
- Stock management neutralized for the whole catalogue without changing stored settings or product stock data.
- WooCommerce setup wizard no longer forced on the administrator (activation redirect and WooCommerce › Home redirect), without changing its stored profile; it stays reachable from its own URL.
- Customer registration through WooCommerce rejected; shop members keep access to WordPress Admin and the admin bar.
- Product compatibility check (`unsupported_type`, `invalid_price`, `price_on_request_has_price`, `sale_price_not_supported`, `parent_price_not_supported`, `invalid_variation_attributes`, `no_valid_variation`) and a "MadaCommerce" column in the WooCommerce product list reporting incompatible products without correcting them.

### Changed

- `readme.txt` describes the plugin as it is now: features for buyers and merchants, installation and setup, frequently asked questions, the external services the buyer's browser opens (WhatsApp, Messenger), and the personal data stored.
- The release archive includes `composer.json`, which tells where its `vendor/` folder comes from, as WordPress.org asks.
- Fewer database queries. The product, variation, category and media lists of the API read their items together instead of one by one, so a page of 100 items costs the same as a page of 5. For example, 50 products went from 328 queries to 23. Shop pages take the price ranges of variable products from WooCommerce's cached price list instead of loading every variation: 50 products went from 204 queries to 60. Each authenticated request reads its session once instead of twice.
- Tests check the number of queries of each list, of the shop pages and of authentication.
- The WooCommerce Cart and Checkout pages are left out of automatic page lists, and the WooCommerce cart fragments script is no longer loaded.
- The WooCommerce "Coming soon" mode is turned off, and its "Site visibility" settings tab is hidden: WooCommerce enables it on new installs, and visitors then saw a holding page instead of the catalogue, which shop members could neither get past nor turn off. The stored WooCommerce setting is kept.
- The prices WooCommerce gives to themes, blocks, the Store API and the structured data follow the MadaCommerce display: the regular price of a valid fixed price, nothing otherwise, never a sale; variations on request are left out of the price lists; amounts are formatted "35 000 Ar". Stored values are not changed.
- MadaCommerce data migrations run on `init` instead of `plugins_loaded`, so that they can create pages.

### Fixed

- The "My selection" counter of the site header keeps its label on one line on phones.
- Uninstalling the plugin now always deletes its temporary data (sign-in attempt counters), as it already did for its scheduled tasks. Before, this happened only with "Delete all data".
- The release archive no longer contains the tests of the admin and public scripts.
- Creating a product whose reference (SKU) another creation takes at the same moment, such as a double tap or a retried request, returns the error of the `sku` field instead of a server error.
