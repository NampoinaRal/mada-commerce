# Release checklist

Copy this checklist into the description of the release pull request, and tick each item before tagging. An item that cannot be checked is written down in the pull request with the reason, and in the "Known limits" of the version when users should know.

## 1. Prepare the release branch

- [ ] Branch `chore/release-X.Y.Z` from an up-to-date `main`. No feature or fix is added to it: only what the release needs.
- [ ] Version `X.Y.Z` (SemVer, `0.x` until the stable MVP) in the plugin header, `MADACOMMERCE_VERSION`, `readme.txt` (`Stable tag`) and `package.json`. Run `npm install --package-lock-only` to update `package-lock.json`.
- [ ] `Tested up to` in `readme.txt` and `WC tested up to` in the plugin header name the latest versions checked below.
- [ ] `@since` tags of new code name this version.
- [ ] `CHANGELOG.md`: the `Unreleased` section becomes `## [X.Y.Z] - YYYY-MM-DD`, with a new empty `Unreleased` section above it and the link references at the bottom updated. The section says clearly whether data is migrated and whether anything is incompatible. `bin/release-notes.sh X.Y.Z` prints it: these are the published release notes.
- [ ] `readme.txt` has a short `= X.Y.Z =` entry under `== Changelog ==`.

## 2. Automated tests

All of them pass in CI on the release pull request:

- [ ] Coding standards, unit tests on every supported PHP version.
- [ ] Admin and public scripts: lint, tests, build.
- [ ] Integration and end-to-end tests on the minimum and latest WordPress and WooCommerce versions.
- [ ] Release archive: contents, clean installation, Plugin Check.
- [ ] Translations complete and compiled (`bin/check-translations.sh`).

And locally, with Mailpit running (`npm run mail:start`), so that the email tests are not skipped:

- [ ] `npm run test:e2e`

## 3. Manual checks

On a site installed from the archive the release pull request builds (`bin/build-archive.sh`), not from the development folder.

### WordPress Admin

- [ ] Navigate through every MadaCommerce screen as Owner.
- [ ] Create and edit a simple product, with a fixed price and on request.
- [ ] Create a variable product with global and custom attributes, add, edit and delete variations.
- [ ] Add a product image and a gallery; delete an unused image; check that a used image is refused.
- [ ] Create, edit and delete categories and attributes, and check the refusals (category not empty, attribute in use).

### Catalogue on the public site

- [ ] Simple products and variable products display correctly, in lists and on their page.
- [ ] Fixed prices display as "35 000 Ar"; products on request show no price.
- [ ] Publishing and unpublishing a product shows and hides it on the site.
- [ ] "Add to my selection", the counter and the "My selection" page work; "Send on WhatsApp" and "Send on Messenger" open with the summary.

### Permissions

- [ ] Owner path: every screen, settings, members, invitations.
- [ ] Collaborator path: catalogue only. Settings and Members are not in the menu, and their URLs are refused.
- [ ] A WordPress administrator without a shop role has no MadaCommerce menu and is refused by the API.
- [ ] A deactivated member is refused in WordPress Admin and in the app.

### Mobile app

- [ ] Log in, and stay logged in after the access token expired (session renewal).
- [ ] Navigate and manage the catalogue.
- [ ] Log out.
- [ ] Network errors: airplane mode during a change, then back online.
- [ ] On Android.
- [ ] On iOS, when the app is distributed on iOS.

### Compatibility

- [ ] Minimum and latest supported WordPress versions.
- [ ] Minimum and latest supported WooCommerce versions.
- [ ] Twenty Twenty-Five and Storefront, on a computer and on a phone.
- [ ] Site in French: the admin screens, the public pages and the emails are translated.

### Regression

- [ ] The WooCommerce purchase flow stays closed: no cart, checkout or payment, including through `/wp-json/wc/store/v1/cart`.
- [ ] Catalogue operations stay consistent between WordPress Admin, the app and WooCommerce.
- [ ] Permission rules hold: the last active Owner is protected, and nobody changes their own role.

### Update

- [ ] Update a site running the previous version with the new archive: data, members and sessions are kept. Skip for the first version.

## 4. Publish

- [ ] Merge the release pull request.
- [ ] Tag the merge commit with a signed tag, and push it:

  ```bash
  git checkout main && git pull
  git tag -s vX.Y.Z -m "MadaCommerce X.Y.Z"
  git push origin vX.Y.Z
  ```

- [ ] The release workflow checks the version, builds the archive and publishes the GitHub release with the changelog section as notes. Check the release page: notes, and the `mada-commerce-X.Y.Z.zip` archive.
- [ ] Download the published archive and install it on a new site once more.
