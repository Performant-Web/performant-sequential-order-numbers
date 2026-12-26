=== Performant Sequential Order Numbers ===
Tags: sequential order number, order number, woocommerce, custom order number, invoice number
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Order numbers that count up one by one, with your prefix and starting number, shown everywhere WooCommerce shows an order number.

== Description ==

Performant Sequential Order Numbers is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* Activation creates the settings, the log table and the nightly log clean-up, on each site of a network; uninstall removes them unless "keep" is ticked, and never the numbers stored on orders.
* When a numbered order is permanently deleted, the log records "Number WEB-1042 was held by an order that was permanently deleted" with the id of the user who deleted it. Trashing an order writes nothing, and the number is never reused.
