=== UA Listing Promotion ===
Contributors: uaserver
Tags: hivepress, listings, featured, promotion, marketplace
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Безкоштовний інструмент просування оголошень HivePress для WordPress-маркетплейсів. Безкоштовна версія підтримує рекомендовані оголошення, підняття в топ, позначки просування та автоматичне завершення терміну. Платна оплата пакетів доступна у PRO-версії UAServer.

== Description ==

UA Listing Promotion extends HivePress without requiring WooCommerce.

The free edition includes:
* Featured listing flag support.
* Top placement ordering in HivePress listing archives.
* VIP, featured, top and highlighted promotion labels.
* Promotion expiry scheduling.
* Ukrainian and English translation infrastructure.

The commercial PRO edition adds customer purchase forms, transaction history, Freemius webhook activation, Privat Konvert trust-based activation, whitelist activation, payment reconciliation, optional UAPM Pay Box settings reuse and GitHub Releases updates.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Install and activate HivePress.
3. Activate UA Listing Promotion.

== Frequently Asked Questions ==

= Does this plugin require WooCommerce? =

No. The core plugin works with HivePress without WooCommerce. A separate WooCommerce add-on may be added independently.

= Does the free edition process paid promotion orders? =

No. Paid checkout and transaction management are part of the separate UAServer PRO edition.

== Changelog ==

= 0.4.4 =
* Fixed GitHub Update URI response to provide the required version field for WordPress core.
* Kept the transient updater response compatible with the Plugins screen.

= 0.4.3 =
* Corrected the WordPress plugin update flow and admin settings entry point.
* Improved Ukrainian and English plugin metadata, UAPM synchronization and admin-only promotion footer.
* Kept the free edition on the native WordPress.org updater.

= 0.4.2 =
* Fixed update detection from the WordPress Plugins screen.
* Added a direct Settings link and removed the GitHub row link.
* Localized the plugin description and added an admin-only UAServer footer promotion.
* Improved UAPM Pay Box registration and payment-mode synchronization.
* Preserved native WordPress.org updates for the free edition.

= 0.4.1 =
* Improved WordPress admin settings shortcut and updater detection.
* Localized the plugin description and removed the public GitHub row link.
* Added an admin-only UAServer promotion footer.
* Improved UA Project Manager Pay Box payment-mode synchronization.

= 0.4.0 =
* Added an automatic promotion offer after listing submission.
* Added Highlight and Top actions to the owner's listing-management menu.
* Preserved Freemius webhook verification and Privat Konvert admin reconciliation.

= 0.3.0 =
* Added featured and top placement integration for HivePress listings.
* Added VIP, featured, top and highlight labels.
* Added automatic promotion expiry.
* Updated the free edition documentation.
* Added Ukrainian and English translation infrastructure.
