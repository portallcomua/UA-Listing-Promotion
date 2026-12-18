# UA Listing Promotion

Repository: https://github.com/portallcomua/UA-Listing-Promotion  
Author: UAServer — https://uaserver.pp.ua/

UA Listing Promotion is a HivePress extension for paid promotion of marketplace listings. This repository is prepared for the standard UAServer commercial WordPress plugin workflow.

## Implemented in the current PRO source

- Automatic promotion offer displayed immediately after a new HivePress listing is submitted, with package checkout in a modal.
- Highlight and Top quick actions added to the listing owner's native HivePress management menu.

- Standalone edition for WordPress + HivePress, without requiring WooCommerce.
- Shared promotion engine for promotion types, durations, activation/expiration, listing ownership checks, payment ledger and administration.
- Freemius checkout per configured package plan; activation requires a signed production `payment.created` webhook matching the product, plan, purchaser email and one pending order.
- Privat Konvert: optional redirect; promotion is activated immediately on redirect and the transaction is marked `trust_pending` for later administrator reconciliation. This is a trust-based instant-activation flow, not confirmation of bank settlement.
- UA Project Manager: optional Pay Box service settings are reused when UAPM is installed; standalone settings remain available without UAPM.

## Standard UAServer release package

GitHub Actions builds:
- ua-listing-promotion-pro.zip — commercial package with GitHub updater and UAPM bridge.
- ua-listing-promotion-wporg.zip — free WordPress.org package without commercial updater or Pay Box bridge.
- WordPress.org directory graphics and checksums.

A push to main runs PHP syntax checks, compiles translations and builds both ZIP archives. The first main-branch build for a new plugin version creates its GitHub Release. Later pushes do not attempt to overwrite an existing release; increment the plugin version to publish a new release.

## Languages

- Ukrainian (uk)
- English (en_US, source language)

Translation sources are stored in languages/. The release workflow compiles PO catalogs into MO files.

## Admin and integrations

- The plugin row contains a direct Settings link to the WordPress admin package screen; payment settings and transaction reconciliation are available under HivePress → Payments.
- An administrator-only UAServer promotional footer is rendered with the WordPress `admin_footer` hook and never on the public site.
- The UAPM Pay Box service is registered/enabled when UA Project Manager is present. Existing credentials are preserved and payment mode switches are respected.
- The PRO updater checks GitHub Releases from the WordPress Plugins screen. The WordPress.org build removes the custom Update URI so the directory's native updater remains in control.

## Current development status

Version 0.4.3 improves the WordPress admin entry point, updater detection, localized plugin description, admin-only footer promotion and UAPM Pay Box synchronization. Live HivePress theme behavior and payment-provider transactions still require verification on the target site.

## Repository conventions

- Main branch: main
- Plugin slug: ua-listing-promotion
- Text domain: ua-listing-promotion
- WordPress.org author: UAServer
- Author URL: https://uaserver.pp.ua/
