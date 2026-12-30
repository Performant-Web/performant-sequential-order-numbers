=== Performant Sequential Order Numbers ===
Contributors: performantweb
Tags: sequential order number, order number, woocommerce, custom order number, invoice number
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
WC requires at least: 11.2
WC tested up to: 11.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Order numbers that count up one by one, with your prefix and starting number, shown everywhere WooCommerce shows an order number.

== Description ==

WooCommerce numbers orders from the same counter as posts, pages and media, so order numbers skip. Performant Sequential Order Numbers gives each order its own number from a separate counter, so your orders run 1001, 1002, 1003 with your prefix in front, such as WEB-1001.

* **Each order gets one number**, when it first reaches Processing or Completed. Drafts, pending, failed and cancelled-before-payment orders, refunds, renewals and test orders you exclude get none.
* **Numbers are never reused or given twice**, even when several checkouts happen at the same moment. A cancelled, refunded, trashed or deleted order keeps its number out of the sequence.
* **Label you control.** A prefix, a suffix, a date in the label (YYYY, YY, YYYYMM, YYMM, YYYYMMDD or YYMMDD) with a separator, the next number and the minimum number of digits. A preview on the settings screen shows the next label before you save.
* **Increment** from 1 to 100, for example to leave room between numbers.
* **Shown everywhere WooCommerce shows the order number**: the orders list, the order screen, emails, order notes, My Account and the thank-you page. The REST API returns it as `number`.
* **Find an order by its number**: the orders list search finds it, and WooCommerce's "Track your order" form accepts it. Works with high-performance order storage (HPOS) and with legacy storage.
* **Other plugins** can read the number with the order's `get_order_number()` method.
* **Deleted orders leave a record.** When a numbered order is permanently deleted, the log notes the number and who deleted it. Moving an order to the trash writes nothing.
* **Status on the settings screen** shows the counter, the storage in use and any warnings.
* **Multisite**: each site has its own counter, settings and log.

Existing orders are not renumbered. Orders that reach Processing or Completed while the plugin is off get no number, and no catch-up is made when you turn it back on.

Requires WooCommerce 11.2 or newer, WordPress 6.8 or newer and PHP 8.0 or newer. Compatible with block-based cart and checkout.

== Frequently asked questions ==

= Does it renumber my existing orders? =

No. Orders that already have a number keep it. The plugin numbers an order the first time it reaches Processing or Completed while the plugin is active; orders that reached those statuses before that get no number.

= Can two orders get the same number? =

No. The counter is updated in a single step, so parallel checkouts take different numbers. If the counter is busy, the plugin retries.

= Can the number start again every year, month or day? =

Yes. Under WooCommerce > Order Numbers, choose Reset: Yearly, Monthly or Daily. The number goes back to Start (1 unless you change it) when the year, month or day of the date changes. The reset needs a date at least as fine as itself, and a separator after the date. Otherwise the plugin refuses to save and says why:

* "A yearly reset needs the year in the date."
* "A monthly reset needs the month in the date."
* "A daily reset needs the day in the date."
* "A reset needs a separator after the date."

Changing Start does not change the next number now; it is used at the next reset.

= Where do I set it up? =

WooCommerce > Order Numbers. Set the prefix, the next number and the minimum digits, then save. The other fields are optional.

= What happens when I deactivate the plugin? =

Nothing is deleted. Your settings, the numbers on orders and the log stay. The nightly log clean-up stops. While the plugin is off, orders that reach Processing or Completed get no number, and no catch-up is made when you turn it back on.

= What happens when I delete the plugin? =

The settings, the counter and the log are removed, unless you tick "Keep the settings and log when the plugin is deleted" on the settings screen first. The numbers and labels stored on your orders are never removed. Orders then show WooCommerce's own order numbers again.

= Does it send data anywhere? =

No. The plugin makes no outside requests and stores no personal data. The log holds the order number, the order ID and the ID of the user who deleted an order, not a name or an email address.

== Changelog ==

= 0.3.0 =
* Reset and Start on the settings screen: start the number again every year, month or day, with the reason shown under the field when a setting is refused.
* The counter now starts again at Start when the first order of a new year, month or day is numbered; if the clock moves back, the stored period and its date are kept so no label repeats.

= 0.1.0 =
* First release. Numbers are given once, when an order first reaches Processing or Completed, from a counter that parallel checkouts cannot duplicate.
* Settings under WooCommerce > Order Numbers: prefix, suffix, next number, minimum digits, date in the label with its separator, and increment from 1 to 100. The preview shows the next label before you save.
* Numbers appear on the orders list, the order screen, emails, order notes, My Account, the thank-you page and in the REST API. Search and WooCommerce's "Track your order" form find an order by its number.
* When a numbered order is permanently deleted, the log records its number and the user who deleted it. Trashing an order writes nothing, and the number is never reused.
* Activation sets up each site (on a network, each site, including new sites added later). Deactivation stops the nightly log clean-up and keeps everything else.
* Uninstall removes the settings and the log, unless you chose to keep them. It never removes the numbers on your orders.
