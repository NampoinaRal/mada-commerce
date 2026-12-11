# Installation guide

This guide is for the person who installs MadaCommerce on a WordPress site: the site administrator, or a developer working for the shop. It needs no account with the author and no external service.

Once the plugin is installed, the [configuration guide](configuration.md) explains how the shop is set up and run.

## Before you start

### Requirements

| Component | Minimum | Tested up to |
|---|---|---|
| PHP | 8.5 | 8.6 |
| WordPress | 7.1 | 7.2 |
| WooCommerce | 11.2 | 11.3 |

- **One site, one shop.** WordPress Multisite is not supported: the plugin cannot be activated on a network or on a site of a network.
- **WooCommerce** must be installed and active before MadaCommerce. MadaCommerce uses it to store the catalogue only.
- **HTTPS** is strongly recommended. The mobile app sends the member's password and tokens to the site, and WordPress Admin sends its session cookie.
- **Image uploads:** MadaCommerce accepts JPEG, PNG and WebP images up to 10 MB. The server's own limits (`upload_max_filesize` and `post_max_size` in PHP) still apply, and the lower limit wins.
- **WP-Cron** must run. A daily task removes ended mobile sessions. The WordPress default, run by site visits, is enough. If `DISABLE_WP_CRON` is set, the server's cron must call `wp-cron.php`.
- **Email:** the site must be able to send emails, for invitations and password links. If WordPress emails do not arrive, set up an SMTP plugin before inviting members.

### What MadaCommerce changes on the site

MadaCommerce changes how WooCommerce behaves, not what it stores. While MadaCommerce is active:

- the purchase flow is closed: no cart, checkout or payment, including through the WooCommerce Store API;
- the WooCommerce Cart and Checkout pages lead to the "My selection" page;
- stock management is ignored;
- buyers cannot create customer accounts;
- the WooCommerce "Coming soon" mode is turned off, so the shop stays public;
- WooCommerce no longer redirects the administrator to its setup wizard.

None of these WooCommerce settings is rewritten. They all come back as they were when MadaCommerce is deactivated.

On activation, MadaCommerce creates one page, "My selection" (the contact cart), and its own settings.

## Install the plugin

1. Download the archive `mada-commerce-<version>.zip` from the **Releases** page of the GitHub repository. Use this archive, not the "Source code" archives GitHub adds to each release: those do not hold the built scripts and the PHP dependencies.
2. Install and activate **WooCommerce** 11.2 or later, if it is not already active.
3. In WordPress Admin, go to **Plugins → Add New Plugin → Upload Plugin**, choose the archive, and click **Install Now**.
4. Click **Activate Plugin**.

If a requirement is missing, the activation stops and lists what to fix: PHP, WordPress or WooCommerce too old, WooCommerce inactive, or Multisite.

To install without the browser, extract the archive into `wp-content/plugins/`, so that the plugin lives in `wp-content/plugins/mada-commerce/`, then activate it under **Plugins**, or with WP-CLI:

```bash
wp plugin activate woocommerce mada-commerce
```

## Configure WooCommerce

MadaCommerce reads two WooCommerce settings and never changes them itself. In **WooCommerce → Settings → General → Currency options**:

| Setting | Value |
|---|---|
| Currency | Malagasy ariary (Ar) |
| Number of decimals | 0 |

Save the settings. The other WooCommerce settings (payments, shipping, taxes, emails) are not used by MadaCommerce and can stay as they are.

With WP-CLI:

```bash
wp option update woocommerce_currency MGA
wp option update woocommerce_price_num_decimals 0
```

## Finish the setup

Go to **Settings → MadaCommerce**. This screen is for WordPress administrators.

1. **Configuration.** Each check must show as passed:
   - WooCommerce is installed and active, in version 11.2 or later;
   - the currency is MGA, with 0 decimals;
   - the MadaCommerce settings are initialised;
   - the first shop Owner is designated;
   - the contact cart page is published.
2. **Shop Owners.** Select the user who runs the shop, tick the confirmation, and click **Designate the first Owner**. Being a WordPress administrator does not make you Owner: select yourself only if you run the shop. The user must already exist in WordPress: create them first under **Users → Add New User** if needed.
3. **Contact cart page.** If the page is missing, for example after it was deleted, click **Create the contact cart page**.

The Owner then finds the **MadaCommerce** menu in WordPress Admin and continues with the [configuration guide](configuration.md): shop name, WhatsApp and Messenger, members and catalogue.

## Server notes

### Apache and the `Authorization` header

The mobile app signs in with an `Authorization: Bearer` header. Some Apache setups (PHP through CGI or FastCGI) remove this header before PHP sees it. When this happens, the app's login works but every later request is refused. Add this line to the site's `.htaccess`, before the WordPress rules:

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

Nginx passes the header without any change.

### Reverse proxy or CDN

MadaCommerce limits failed logins by IP address, and reads the address from `REMOTE_ADDR`. Behind a reverse proxy or a CDN, every visitor then appears with the proxy's address, and the limits apply to all of them together. Configure the server to put the real visitor address in `REMOTE_ADDR`, or use the `madacommerce_client_ip` filter (see the [developer guide](developer.md#hooks)).

### Caching

Public pages can be cached by a caching plugin or a CDN: the "My selection" counter and the contact cart are filled in the buyer's browser. Do not cache `wp-admin`, `wp-login.php` or `/wp-json/` responses.

## Updates

MadaCommerce has no automatic update and no update server. To install a new version:

1. Read the release notes on the GitHub **Releases** page, and the `CHANGELOG.md` file.
2. Back up the database.
3. Go to **Plugins → Add New Plugin → Upload Plugin** and upload the new archive. WordPress offers to **Replace current with uploaded**: accept.

The settings, members, sessions, invitations and the whole catalogue are kept. When a version changes how MadaCommerce stores its data, the change runs on its own on the first page load after the update.

## Deactivate and uninstall

**Deactivating** MadaCommerce keeps all its data and gives WooCommerce back its usual behaviour: cart, checkout, stock and customer accounts work again with the WooCommerce settings in place. Activating MadaCommerce again restores the shop as it was.

**Deleting** the plugin (**Plugins → Delete**, after deactivating it) removes:

- always: its scheduled tasks and temporary data (login attempt counters);
- only when **Delete all MadaCommerce data** is checked in **Settings → MadaCommerce → Uninstallation**: its settings, the members' roles and statuses, the mobile sessions, the invitations, and the information MadaCommerce adds to products and images, such as the "price on request" mode.

Products, variations, categories, attributes and images are **never** deleted: they are WooCommerce and WordPress content. After a full deletion, a product that was "on request" becomes an ordinary WooCommerce product without a price. The "My selection" page is kept too; delete it by hand if you no longer need it. The WordPress user accounts of the members are kept.

## Troubleshooting

| Problem | Cause and fix |
|---|---|
| "MadaCommerce cannot be activated" | The message lists the missing requirement: update PHP, WordPress or WooCommerce, or activate WooCommerce first. |
| "MadaCommerce is incomplete: the vendor/autoload.php file is missing" | The installed archive is a "Source code" archive. Install the `mada-commerce-<version>.zip` release archive. |
| The MadaCommerce menu is missing | Only active shop members see it. A WordPress administrator designates the first Owner in **Settings → MadaCommerce**. |
| The catalogue screens or the app say "The shop is not configured correctly" | A configuration check fails. **Settings → MadaCommerce** shows which one: usually the currency or the decimals. |
| Invitations do not arrive | The site does not send emails: install and configure an SMTP plugin, then resend the invitation from **MadaCommerce → Members → Invitations**. |
| The app logs in, then every screen fails | The server drops the `Authorization` header: see [Apache and the `Authorization` header](#apache-and-the-authorization-header). |
| The app says "Too many attempts" | Too many failed logins for this account or address. Wait for the time shown; no account is ever locked for good. |
| A product page shows no "Add to my selection" button | See the [theme integration guide](theme-integration.md). |
