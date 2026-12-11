# MadaCommerce

MadaCommerce is an open source WordPress plugin that helps Malagasy merchants put their catalogue online and receive requests from buyers, without imposing a classic e-commerce checkout.

Buyers browse the catalogue, build a **contact cart**, and send their selection to the seller through WhatsApp or Messenger. Negotiation, payment and delivery stay between the seller and the buyer.

> **Status:** early development (`0.x`), before pilot tests with merchants. Not ready for production use.

## Documentation

- [Installation guide](docs/installation.md): requirements, installation, updates and uninstallation.
- [Configuration guide](docs/configuration.md): shop settings, members, catalogue and mobile app.
- [Theme integration guide](docs/theme-integration.md): public components, blocks and styling.
- [Developer guide](docs/developer.md): hooks, capabilities and the REST API.

## Principles

- One WordPress installation = one shop = one seller. WordPress Multisite and multi-vendor marketplaces are not supported.
- WooCommerce is the catalogue data engine only. Its purchase flow (cart, checkout, payment) is disabled.
- Prices are in Malagasy ariary (MGA), whole numbers, either fixed or "price on request".
- Shop members have business roles (**Owner**, **Collaborator**) that are distinct from WordPress roles. A WordPress administrator never becomes Owner automatically.
- No SaaS, no account with the author, no external service.

## Requirements

| Component | Minimum | Tested up to |
|---|---|---|
| PHP | 8.5 | 8.6 |
| WordPress | 7.1 | 7.2 |
| WooCommerce | 11.2 | 11.3 |

WooCommerce must be configured with the **MGA** currency and **0** price decimals. MadaCommerce reports any mismatch but never changes WooCommerce settings itself.

## Installation

1. Download the archive from the GitHub Releases page.
2. In WordPress, go to **Plugins > Add New > Upload Plugin** and upload the archive.
3. Activate WooCommerce, then MadaCommerce.
4. Go to **Settings > MadaCommerce** and designate the first shop Owner.

The [installation guide](docs/installation.md) gives the details, the server notes and the troubleshooting.

The mobile app authenticates with an `Authorization: Bearer` header. Some Apache setups drop this header before PHP sees it; if the app cannot log in, add this line to the site's `.htaccess`, before the WordPress rules:

```apache
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
```

## Themes

MadaCommerce works with the active theme, block or classic, without changing it. See the [theme integration guide](docs/theme-integration.md) to place the "My selection" counter and the "Add to my selection" button when a theme needs help.

## Development

Requirements: PHP 8.5, Composer, Node.js 22+, Docker.

```bash
composer install          # PHP dev tools and autoloader
npm install               # wp-env
npm run env:start         # WordPress 7.1 + WooCommerce 11.2 at http://localhost:8888 (admin / password)
npm run mail:start        # Mailpit: the sites' emails, at http://localhost:8025

npm run build             # admin screens (React), into admin/js/build; npm start rebuilds on change

composer lint             # WordPress Coding Standards
composer test:unit        # pure PHP unit tests
npm run test:integration  # WordPress + WooCommerce integration tests (inside wp-env)
npm run lint:js           # JavaScript standards (also lint:style for SCSS)
npm run test:js           # admin screens tests (Vitest)
npm run i18n:pot          # translation template, PHP and built JavaScript
bin/check-translations.sh # French translation complete and compiled (see CONTRIBUTING.md)
```

The wp-env sites send no email on their own. With `npm run mail:start`, [Mailpit](https://mailpit.axllent.org/) catches every email of the development and tests sites, such as invitations and password links, and shows them in a local inbox at http://localhost:8025. Nothing leaves the computer. A development-only must-use plugin (`dev/mailpit.php`, not part of the release archive) sends the emails there. Start Mailpit again after `wp-env stop` or `destroy`; `npm run mail:stop` stops it.

Project conventions, licensing and release rules are described in the project specification documents and in [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MadaCommerce is free software, released under the [GNU General Public License v2 or later](LICENSE).
