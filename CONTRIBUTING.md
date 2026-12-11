# Contributing to MadaCommerce

Thank you for your interest in MadaCommerce. This guide explains how to propose changes.

## Before you start

- Open an issue to discuss any new feature before writing code. The MVP scope is deliberately limited: features such as checkout, online payment, stock management or multi-vendor marketplaces are out of scope.
- Bugs can be fixed directly through a pull request, with a test that reproduces the bug.
- Security vulnerabilities must **not** be reported in public issues: follow [SECURITY.md](SECURITY.md).

## Developer Certificate of Origin (DCO)

Every commit must be signed off, which certifies that you wrote the code or have the right to submit it under the project licence ([DCO 1.1](https://developercertificate.org/)):

```bash
git commit -s -m "fix: reject prices with decimals"
```

This adds a `Signed-off-by: Your Name <your@email>` line. Pull requests with unsigned commits cannot be merged. No copyright assignment is required: your contribution stays yours, licensed under the [GPL v2 or later](LICENSE).

## Workflow

1. Fork the repository and create a branch from `main`: `feature/<topic>`, `fix/<topic>`, `docs/<topic>` or `chore/<topic>`.
2. Write the code and its tests.
3. Run the checks locally (see below).
4. Open a pull request describing the goal, the specification it relates to, and the tests added.

`main` is protected: a pull request needs passing CI and a review before it is merged.

## Commit messages

Use [Conventional Commits](https://www.conventionalcommits.org/): `feat:`, `fix:`, `docs:`, `test:`, `refactor:`, `chore:`, `ci:`. Mark breaking changes with `!` and a `BREAKING CHANGE:` footer. One commit, one intention.

## Code conventions

- PHP follows the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/) (`WordPress-Extra`, `WordPress-Docs`).
- Classes live in the `MadaCommerce\` namespace, one class per file named `class-{name}.php`.
- Every global identifier (option, hook, meta key, capability, handle) is prefixed with `madacommerce_` (or `_madacommerce_` for private meta).
- Code, comments and docblocks are written in English. User-facing strings use the `mada-commerce` text domain.
- Validate and sanitise every input, escape every output as late as possible, and check a MadaCommerce capability before any action.
- Never query WooCommerce tables directly and never modify WooCommerce: go through `MadaCommerce\WooCommerce\WooCommerce_Adapter`.

## Running the checks

```bash
composer install
npm install
npm run env:start

npm run build             # admin screens (React) and public components

composer lint             # coding standards
composer test:unit        # unit tests
npm run test:integration  # integration tests (WordPress + WooCommerce)
npm run lint:js           # JavaScript standards (and lint:style)
npm run test:js           # admin screens and public script tests (Vitest)
npm run test:e2e          # public site in a browser (Playwright), see below
```

The end-to-end tests run against the wp-env tests site (port 8889) with Twenty Twenty-Five and Storefront, at desktop and phone sizes. They create their products before each run. Install the browser once with `npx playwright install chromium`, and set `PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1` to keep the test script from downloading the other Playwright browsers on each run. Failures leave screenshots and traces in `artifacts/test-results`. The email tests (`emails.spec.js`) open the links of the emails caught by Mailpit: an invitation through to an active Collaborator, a resent invitation whose old link stops working, and the confirmation of a new email address. They run when Mailpit runs (`npm run mail:start`), and are skipped otherwise.

A failing critical test (permissions, authentication, sessions, prices, catalogue, deletions) blocks the merge.

## Release archive

```bash
npm run build
bin/build-archive.sh                                # dist/mada-commerce-<version>.zip
bin/check-archive.sh dist/mada-commerce-<version>.zip
```

The archive holds the plugin without its development files, with the production Composer dependencies only. `.distignore` lists what is left out. The check looks at the contents, then installs the archive on a new WordPress site with WooCommerce (a separate wp-env environment on port 8890, destroyed at the end unless `KEEP_SITE=1` is set). It activates the plugin and runs [Plugin Check](https://wordpress.org/plugins/plugin-check/), the checks of the WordPress.org review, experimental and low-severity ones included: any error or warning fails, except the advice against `load_plugin_textdomain()`, which only applies to plugins hosted on WordPress.org. Then it signs in through the API, creates a product, opens its public page, then deactivates and uninstalls the plugin. CI runs both scripts on every pull request, and the release workflow publishes the archive the first script builds.

## Releases

Maintainers publish a version by following the [release checklist](.github/release-checklist.md): a release branch that sets the version and dates the changelog, the automated and manual checks, then a signed tag `vX.Y.Z` on `main`. The release workflow then builds the archive and publishes it in GitHub Releases, with the version's section of `CHANGELOG.md` as notes (`bin/release-notes.sh X.Y.Z` prints them).

## Translations

MadaCommerce is written in English and translated into French. The `languages/` folder holds the template (`mada-commerce.pot`), the French translation (`mada-commerce-fr_FR.po`) and the files WordPress reads: `.mo` for PHP, and one `.json` per script for the admin screens, the public scripts and the blocks.

After adding or changing a string:

```bash
npm run i18n:pot      # template, from the PHP and the built scripts
npm run i18n:update   # adds the new strings to each .po
# translate them in languages/mada-commerce-fr_FR.po (Poedit, or any editor)
npm run i18n:compile  # .mo and .json
bin/check-translations.sh
```

The French translation follows the app: "boutique", "e-mail", "Prix sur demande", "Ma sélection", and the role names Owner and Collaborator, kept as they are. CI runs `bin/check-translations.sh`: it fails when the template misses a string of the code, a translation misses a string of the template, or the compiled files are out of date.

## Changelog

Add a line to the `Unreleased` section of [CHANGELOG.md](CHANGELOG.md) for every user-visible change.

## Code of conduct

This project follows the [Contributor Covenant](CODE_OF_CONDUCT.md).
