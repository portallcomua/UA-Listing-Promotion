# UA Listing Promotion

Repository: https://github.com/portallcomua/UA-Listing-Promotion  
Author: UAServer — https://uaserver.pp.ua/

UA Listing Promotion is a HivePress extension for paid promotion of marketplace listings. This repository is prepared for the standard UAServer commercial WordPress plugin workflow.

## Planned product architecture

- Standalone edition for WordPress + HivePress, without requiring WooCommerce.
- A separate WooCommerce add-on that exposes promotion packages as virtual products and connects orders to the shared promotion engine.
- Shared promotion engine for promotion types, durations, activation/expiration, listing ownership checks, payment ledger and administration.
- Freemius: redirect to a configured Freemius Checkout URL; activate only after a verified callback/webhook.
- Privat Konvert: optional payment method. Before payment, show the signed-in account email and a copy button, with instructions to include that email in the payment comment. The agreed flow activates immediately and records the transaction for later administrator reconciliation. This is a trust-based instant-activation flow, not confirmation of bank settlement.
- UA Project Manager: optional product/service administration integration. Core promotion and payment records must work without UAPM.

## Standard UAServer release package

GitHub Actions builds:
- ua-listing-promotion-pro.zip — commercial package with GitHub updater and UAPM bridge.
- ua-listing-promotion-wporg.zip — free WordPress.org package without commercial updater or Pay Box bridge.
- WordPress.org directory graphics and checksums.

A push to main runs PHP syntax checks, compiles translations and builds both ZIP archives. The workflow publishes or updates a versioned GitHub Release using the plugin header version. Version tags (vX.Y.Z) publish that tagged version.

## Languages

- Ukrainian (uk)
- English (en_US, source language)

Translation sources are stored in languages/. The release workflow compiles PO catalogs into MO files.

## Current development status

This initial commit establishes the plugin bootstrap, translation loading, optional UAPM service registration, PRO GitHub updater and automated package workflow. The actual promotion engine, package editor, front-end purchase flow, payment callbacks, payment ledger and WooCommerce add-on remain implementation tasks. They are not represented as finished features.

## Repository conventions

- Main branch: main
- Plugin slug: ua-listing-promotion
- Text domain: ua-listing-promotion
- WordPress.org author: UAServer
- Author URL: https://uaserver.pp.ua/
