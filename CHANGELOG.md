# Changelog

## 0.4.3 — WordPress admin, updater and integrations

- Added a direct Settings action beside the plugin name in WordPress Plugins.
- Removed the public GitHub row link and changed the plugin website link to UAServer.
- Localized the plugin description for Ukrainian and English WordPress admin languages.
- Improved GitHub Releases update detection on the Plugins screen and cache refresh.
- Added an administrator-only UAServer promotional footer using `admin_footer`; no public-site advertising is injected.
- Enabled and synchronized the UA Project Manager Pay Box service while preserving existing payment credentials.
- Respected UAPM Freemius/Privat payment modes and the Privat Konvert enabled switch.
- Kept the WordPress.org edition on the native directory updater.
- Prevented release workflows from trying to overwrite an existing published version.

## 0.4.0 — Inline listing promotion

- Show an automatic promotion offer immediately after a new HivePress listing is submitted.
- Add Highlight and Top quick actions to the listing owner's native management menu.
- Keep checkout tied to the selected listing and preserve Freemius webhook and Privat Konvert reconciliation flows.

## 0.3.0 — Customer purchase and payment flow

- Added owner-only HivePress listing promotion purchase form and customer transaction history shortcodes.
- Added transaction ledger, admin reconciliation and whitelist activation.
- Added signed Freemius production webhook activation with package plan matching.
- Added trust-based immediate Privat Konvert activation marked for later reconciliation.
- Added optional UAPM Pay Box settings reuse and top placement archive sorting.
- Preserved package IDs when editing the package list.

## 0.1.1 — Packaging workflow corrections

- Corrected WordPress Update URI handling for the PRO updater.
- Added PHP 8.2 setup and gettext validation to CI.
- Removed illustrative placeholder screenshots from WordPress.org release assets.

## 0.1.0 — Initial foundation

- Established the WordPress plugin bootstrap and metadata.
- Added Ukrainian and English gettext catalogs.
- Added optional UA Project Manager Pay Box service registration.
- Added GitHub Releases updater for the PRO edition.
- Added automated PRO and WordPress.org ZIP packaging.
- Added WordPress.org icon and banner source artwork.
- Documented the separate standalone and WooCommerce add-on architecture.
