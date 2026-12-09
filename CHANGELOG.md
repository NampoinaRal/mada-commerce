# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Plugin bootstrap with Composer classmap autoloading and the `MadaCommerce\` namespace.
- Requirement checks (PHP 8.5, WordPress 7.1, WooCommerce 11.2) at activation; WordPress Multisite is refused.
- Configuration diagnostic: WooCommerce active and supported, MGA currency, 0 price decimals, plugin initialised, first Owner designated. Nothing is corrected automatically.
- Business roles Owner and Collaborator stored in user metadata, with capabilities granted dynamically and never through WordPress roles.
- Protection against deleting the WordPress account of the last active Owner.
- Settings > MadaCommerce setup screen: first Owner designation, ownership recovery, "delete data on uninstall" option.
- "MadaCommerce" menu for shop members showing the configuration status.
- WooCommerce adapter as the single entry point to WooCommerce; HPOS and cart/checkout blocks compatibility declared.
- Activation, deactivation (scheduled tasks cleared, data kept) and opt-in uninstall cleanup (catalogue never deleted).
- Data schema versioning with additive migrations.
- PHPCS (WPCS + PHPCompatibilityWP), PHPUnit unit and integration suites, wp-env environment, GitHub Actions CI.
