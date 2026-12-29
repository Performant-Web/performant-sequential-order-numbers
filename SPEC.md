# SPEC: Performant Sequential Order Numbers

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-sequential-order-numbers` (free on WordPress.org: not found by search, checked 2026-12-25; recheck before submission) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`); WooCommerce: the floor in that file |
| Research | factory `research/performant-sequential-order-numbers.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfson_` (options, meta, hooks); REST `performant-sequential-order-numbers/v1`; namespace `Performant\SequentialOrderNumbers` |

## 1. One-liner

Order numbers that count up one by one, with your prefix and starting number, shown everywhere WooCommerce shows an order number.

## 2. The problem and who has it

WooCommerce takes its order number from the same counter as every post, page and media file, so order numbers skip. Drafts and failed orders use numbers too. A store that must show a counting-up number on invoices, or that simply wants a tidy "#1042", has no gap-free sequence out of the box.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Shop owner or bookkeeper | Orders numbered 1001, 1002, 1003 with a prefix like `WEB-` | No number appears twice, none is skipped by the plugin, and it matches on screen, in emails and in the orders list |
| Store with several checkouts at once (a sale, a campaign) | Many orders in the same second | Every order gets its own number; parallel checkouts never share one |
| Owner who searches the orders list by the number a customer quotes | Find the order | Typing `WEB-1042` finds it |

## 3. Evidence: the pains we fix

Demand beyond install counts is not measured (§15, 1). The 1★ topics counted below are those on the first review page of each plugin, grouped by title; they are not a keyword tag.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | A wrong or duplicate number: "Double order number"; "Order Nr. in URL and on page different" (about 5 of 12 one-star topics) | [Double order number](https://wordpress.org/support/topic/double-order-number/), [Order Nr. in URL and on page different](https://wordpress.org/support/topic/crap-order-nr-in-url-and-on-page-different/) | One atomic counter (F6); the number is stored on the order once and read from there everywhere (F4). Where the URL shows WooCommerce's own id, §8 F4 says so plainly |
| P2 | It stops working or breaks the store after an update: "It works first, and very soon it doesn't"; "Latest update 1.3.6 KILLED my system" (about 4 of 12) | [It works first, and very soon it doesn't](https://wordpress.org/support/topic/it-works-first-and-very-soon-it-doesnt/), [Latest update 1.3.6 KILLED my system](https://wordpress.org/support/topic/latest-update-1-3-6-killed-my-system/) | Tests on HPOS and legacy storage, single site and multisite, against the newest WooCommerce every night (§12) |
| P3 | WooCommerce order numbers skip, because they share one id counter with posts and pages | The closest competitor's own page says so: [Sequential Order Number for WooCommerce](https://wordpress.org/plugins/wt-woocommerce-sequential-order-numbers/) (read 2026-12-25) | A separate counter that only moves when an order is numbered (F2, F3) |
| P4 | "Can I get Custom Order ID while order is creating": a number wanted at creation | [Can I get Custom Order ID while order is creating](https://wordpress.org/support/topic/can-i-get-custom-order-id-while-order-is-creating/) | Not in v0.1 (§7): the number is given when the order is paid or processing, so drafts and failed orders never use one. The trade-off is stated in F3 |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Sequential Order Number for WooCommerce](https://wordpress.org/plugins/wt-woocommerce-sequential-order-numbers/) | 50,000+ | 2026-12-04 | 4.9/5 (146) | Starting number, prefix, order-date prefix, choice of template | Its page does not say how it avoids duplicates under parallel checkouts or what it does with draft orders (page read 2026-12-25; plugin not installed) |
| [Sequential Order Numbers for WooCommerce](https://wordpress.org/plugins/woocommerce-sequential-order-numbers/) | 10,000+ | 2026-03-02 | 3.8/5 (29) | No settings; continues from the highest existing number | Its page says the starting number and any prefix or suffix are in its paid version |
| [Custom Order Numbers for WooCommerce](https://wordpress.org/plugins/custom-order-numbers-for-woocommerce/) | 10,000+ | 2026-09-28 | 4.2/5 (26) | Prefix, date, starting number, daily, monthly or yearly reset, a tool to renumber existing orders, search | Its page does not mention gap-free numbering or HPOS |
| [Sequential Order Numbers for WooCommerce](https://wordpress.org/plugins/sequential-order-numbers-for-woocommerce/) | 900+ | 2026-11-17 | 4.9/5 (16) | Many pieces of order data in the number | Built around composing text; no gap-free promise on its page |

**Our angle in one sentence:** a number that is given once, when the order is paid or processing, that parallel checkouts cannot duplicate, with a plain statement of what "without gaps" means and a test for each case.

**Parity with the closest competitor's free version** (its page, the free list, read 2026-12-25):

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Sequential numbers for new orders | v0.1 | F2 |
| Custom starting number | v0.1 | F1 |
| Prefix | v0.1 | F1 |
| Order-date prefix | later | §7 |
| Choice of template (number only, prefix and number, date and number) | not doing as templates; v0.1 has a prefix and minimum digits | §7 |
| Suffix and increment (named in its introduction; whether free was not clear from the page) | later | §7 |
| Continue the sequence from existing orders | v0.1 shows the highest existing id as a hint and the owner sets the start; existing orders are not numbered | F1, §7 |
| Format existing orders into the sequence | not doing in v0.1 | §7 |
| Yearly, monthly or daily reset (the third plugin lists it) | later | §7 |
| Search the orders list by the custom number | v0.1 | F5 |
| HPOS compatibility | v0.1 | §11 |

**v0.2 rows of the parity table** (**v0.2**; the **later** rows above stay as written; a row here says what v0.2 does with it):

| Their free version | Ours in v0.2 | Where |
| --- | --- | --- |
| Order-date prefix | **v0.2**: a date in the label, between the prefix and the number, taken at the moment the number is given (the competitor's page names the feature; how it picks the date is not on the page, §15, 9) | F12 |
| Suffix and increment | **v0.2**: a suffix after the number; an increment from 1 to 100 | F11, F13 |
| Yearly, monthly or daily reset | **v0.3**: a reset by year, month or day, only when the label carries a date at least as fine as the reset, so a full label is never given twice (§6.2, §6.5) | F15 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | sequential order numbers |
| Tags (up to 5) | sequential order number, order number, woocommerce, custom order number, invoice number |
| Other phrases for the readme | sequential order numbers for WooCommerce; custom order number prefix; order number without gaps; WooCommerce order number skips |

How these were chosen: the competitors' names and the words in the pains above. Search volumes were not measured (§15, 4).

## 6. Must never

1. Give one number to two orders, however many checkouts run at the same moment.
2. Give the same label twice, including the label of an order that was cancelled, refunded, trashed or permanently deleted. Without a reset a label is a number, so a number is never reused; with a reset (F15) the date in the label keeps every label unique.
3. Change the number of an order that has one, or give a number to an order that existed before the plugin was turned on and has not since reached a numbering status (F3).
4. Use a number on a draft, pending, failed or cancelled-before-payment order, on a refund, on a renewal order, or on an order the `perfson_should_number_order` filter rejects (a test order).
5. Lower the counter, except at a reset the owner chose (F15), which goes back to the start number only when the period in the date has changed. Otherwise the setting can only raise the next number.
6. Change the order's WooCommerce id, its URL or any order data other than our two meta values.
7. Add queries or code to a front-end page load, other than what is needed to show an order number the page already shows.
8. Delete numbers stored on orders when the plugin is uninstalled.
9. Send data anywhere or make an outside request.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Prefix, next number and minimum digits, one settings screen | yes |
| A number given once, when an order first reaches Processing or Completed | yes |
| An atomic counter that parallel checkouts cannot duplicate | yes |
| The number shown wherever WooCommerce shows the order number (orders list, order screen, emails, notes, My Account, thank-you page, REST `number`) | yes |
| Search of the orders list by the number, HPOS and legacy storage | yes |
| WooCommerce's "Track your order" form accepts the number | yes |
| Other plugins read the number through the order's `get_order_number()` | yes |
| A retry when the counter is busy | yes |
| A line in the log when a numbered order is permanently deleted | yes |
| A status block on the settings screen (counter, storage engine, warnings) | yes |
| Declared compatible with HPOS and block checkout | yes |
| Privacy: none needed (no personal data), §13 | yes |

**Not doing (v1), and why:** numbering existing orders or renumbering anything (hard to undo, and the sequence of existing orders is the owner's record); a number at order creation (it would use numbers on drafts and failed orders, §8 F3); a reset by year, month or day (v0.3, F15, only with a date in the label); date, order data or text templates inside the number; a suffix or an increment other than 1; separate series (by payment method, shop, or invoice and credit note); catching up orders that were paid while the plugin was off; a number search in the REST API (§15, 3); a notice, dashboard widget or any screen other than our own.

**v0.2 scope** (**v0.2**; the v0.1 table and the paragraph above do not change):

| Capability | In v0.2 |
| --- | --- |
| A suffix after the number (F11) | yes |
| A date in the label, from a short list of formats (F12) | yes |
| An increment from 1 to 100 (F13) | yes |
| A preview of the next label on the settings screen (F14) | yes |
| Reset by year, month or day | no, in v0.3 (F15) |
| Order data or free text templates in the number | no (order data can hold personal data) |
| Numbering or renumbering existing orders; a number at creation; catching up orders paid while the plugin was off; separate series | no (§6.3, §6.4, hard to undo) |

**v0.3 scope** (**v0.3**; the v0.1 and v0.2 tables do not change):

| Capability | In v0.3 |
| --- | --- |
| A reset of the counter by year, month or day, only when the label has a date at least as fine as the reset (F15) | yes |
| Anything else in the "not doing" paragraph above | no |

## 8. User flows and acceptance criteria

**Words used below.** An *order* is a WooCommerce order (`shop_order`, not a refund). A *numbering status* is Processing or Completed. *The counter* is the last number given; the next order gets one more. The *label* is the prefix, the number with leading zeros up to the minimum digits, as shown to people. Example: prefix `WEB-`, minimum digits 4, number 7 gives `WEB-0007`.

1. **F1. Set up.** WooCommerce → Order Numbers: Prefix, Next number, Minimum digits, Save.
   - [ ] Given a new install, then the screen shows prefix empty, next number 1, minimum digits 1, and the hint "The highest WooCommerce order id on this site is 1041."
   - [ ] Given prefix `WEB-`, next number 1001 and minimum digits 1, when saved, then the next order that is numbered becomes `WEB-1001`.
   - [ ] Given a prefix longer than 20 characters, or with characters outside letters, digits and `- _ / . #` and space, then it is refused with the reason and nothing is saved.
   - [ ] Given a next number that is zero, negative, not a whole number or longer than 15 digits, then it is refused with the reason.
   - [ ] Given the counter is already at 1050 (the last number given), when the owner enters a next number of 1040, then it is refused: "1040 or a higher number was already given. Enter 1051 or more." and the counter is unchanged.
   - [ ] Given the owner enters 1051 or more, then the counter becomes that number minus one.
   - [ ] Given the owner changes the prefix, then orders that already have a number keep their label, and only later orders use the new prefix. The screen says so beside the field.
   - [ ] Given minimum digits outside 1 to 12, then it is refused.
   - [ ] Given a user without `manage_woocommerce`, or a request without a nonce, then every route refuses with 403.

2. **F2. A new order gets its number.**
   - [ ] Given an order that moves to Processing, then it gets the next number once, stored as two order meta values: the number (an integer) and the label as it was formatted at that moment.
   - [ ] Given an order created directly as Completed (an import, an admin, a payment gateway that skips Processing), then it is numbered when it is created.
   - [ ] Given an order created by an admin in the order screen as Pending payment and later set to Processing, then it is numbered when set.
   - [ ] Given a numbered order moves from Processing to Completed, On hold, Cancelled or Refunded, then its number does not change and no new number is given.
   - [ ] Given the same status change arrives twice (a gateway retries its webhook), then one number is given.
   - [ ] Given prefix `WEB-`, minimum digits 4 and a counter at 6, then the next order's label is `WEB-0007`; and with a counter at 12344 and minimum digits 4, the label is `WEB-12345` (digits are never cut).
   - [ ] Given an order that is On hold awaiting a bank transfer, then it has no number yet and shows WooCommerce's own id; it is numbered when it first reaches Processing or Completed.

3. **F3. What "without gaps" means, case by case.** The plugin never skips a number. It takes a number and saves it on the order in one database transaction, and returns the number if the save fails. A hole can still appear when a numbered order is permanently deleted, because the number is never reused. Each line below is a test.
   - [ ] Given orders in `checkout-draft`, Pending payment, Failed, or Cancelled before they were ever Processing or Completed, then none has a number and the counter does not move.
   - [ ] Given 20 orders placed and 5 of them fail payment, then the 15 paid orders hold 15 consecutive numbers.
   - [ ] Given a numbered order that is later Cancelled, Refunded or partly refunded, then it keeps its number, and the sequence has no hole.
   - [ ] Given a refund (a `shop_order_refund`), then it gets no number and the counter does not move.
   - [ ] Given a numbered order is moved to the trash, then it keeps its number, and when it is restored it still has it. The sequence has no hole while it is in the trash.
   - [ ] Given a numbered order is permanently deleted, then its number is not reused: the next order gets the next number after the highest, and a hole is left. The log records "Number WEB-1042 was held by an order that was permanently deleted" (F8).
   - [ ] Given the save of the order's meta fails after the counter was raised (simulated in a test by an exception), then the transaction is rolled back, the counter is as before, and the next order gets the number that failed.
   - [ ] Given a renewal order of a subscription (detected with `wcs_order_contains_renewal()` when it exists, otherwise the `_subscription_renewal` meta), then it is not numbered and shows WooCommerce's own id. The `perfson_should_number_order` filter receives the order and the default, and returning false skips the numbering; a test order is skipped this way.
   - [ ] Given an order that was already paid before the plugin was turned on, then it is not numbered when it later changes status (for example Processing to Completed). Only an order that first reaches a numbering status after the plugin is on gets a number.
   - [ ] Given the order reached a numbering status while the plugin was deactivated, then it has no number afterwards, and the settings screen reports how many such orders exist (F9).
   - [ ] Given the storage engine of the options table is not InnoDB, then numbers are still given without duplicates, the status block shows amber with "A failed save could leave a hole in the numbers on this database" and F3's rollback test is not claimed.

4. **F4. The number shows everywhere.** The plugin filters WooCommerce's `woocommerce_order_number`, which `get_order_number()` calls. Nothing else is overridden.
   - [ ] Given a numbered order, then `get_order_number()` returns the label, and the same label shows in the orders list (HPOS and legacy), the order screen title, order notes written by WooCommerce, the customer and admin emails (subject and body), My Account → Orders, the thank-you page and the REST field `number`.
   - [ ] Given an order without a number (not yet paid, a renewal, a rejected test order, or one from before the plugin), then `get_order_number()` returns WooCommerce's own value, unchanged.
   - [ ] Given a numbered order, then the order's id, its edit URL and the My Account view-order URL are unchanged and still use WooCommerce's id.
   - [ ] Given the owner changes the prefix, then an existing order's label is unchanged (it is read from the stored label).
   - [ ] Given a plugin that reads `$order->get_order_number()` (an invoice or export plugin), then it receives the label with no code from us loaded in that plugin.
   - [ ] Given a page that shows an order number, then the label costs no extra query (the meta is read with the order).

5. **F5. Search by the number.**
   - [ ] Given orders `WEB-1041` and `WEB-1042`, when the owner types `WEB-1042` in the orders list search, then only that order is found, on HPOS and on legacy storage.
   - [ ] Given the owner types `1042`, then the order whose label contains `1042` is found.
   - [ ] Given a customer types `WEB-1042` (with or without a leading `#`) in WooCommerce's "Track your order" form, then the form finds that order, and with the billing email the existing checks still apply.
   - [ ] Given a number that does not exist, then the search or form behaves as it does without the plugin.
   - [ ] Given an order with no label, then it is still found by WooCommerce's own id, as before.

6. **F6. Parallel checkouts.**
   - [ ] Given 20 orders that reach Processing in 20 simultaneous requests, then they receive 20 different consecutive numbers and no number is missing or repeated.
   - [ ] Given the counter row is read through an object cache, then the counter is still read and written with SQL on the database, never from a cache, and the cached copy is dropped after each change.
   - [ ] Given a second request arrives while the first holds the counter, then it waits, with a limit of 5 seconds for the wait (§10), and then gets the next number.

7. **F7. A busy counter.**
   - [ ] Given the wait limit passes without getting the counter, then the order is left without a number, a log line records it ("Order 57 was not numbered: the counter was busy; trying again in 1 minute."), and one retry is scheduled in Action Scheduler.
   - [ ] Given the retry runs and the order still has no number and is still in a numbering status, then it is numbered; given it was numbered in the meantime, or its status is no longer a numbering status, then the retry does nothing.
   - [ ] Given a retry has failed 5 times in a row for an order, then it stops and the settings screen status shows red: "1 order is waiting for a number." with the order's link.

8. **F8. A numbered order is deleted.**
   - [ ] Given a numbered order is permanently deleted, then one log line is stored with its label and the user, and the counter does not change.
   - [ ] Given an order without a number is deleted, then no line is stored.
   - [ ] Given the log has more than its row cap or rows older than the retention, then the nightly clean-up removes the oldest rows.

9. **F9. Status on the settings screen.**
   - [ ] Given any state, then the status block shows the last number given, the next number, the storage engine, and the count of orders in a numbering status that have no number (limited to the 500 most recent and marked "500 or more").
   - [ ] Given the prefix is empty, then the screen warns: "Orders waiting for payment show WooCommerce's own number, which can be the same as a number given here. A prefix keeps them apart."
   - [ ] Given the settings screen is closed, then nothing from the plugin shows on any other admin screen.

10. **F10. Upgrade, deactivate, uninstall.**
    - [ ] Given the plugin is deactivated, then nothing is removed and orders that already have a number keep showing it only while the plugin is active; they show WooCommerce's own number while it is off.
    - [ ] Given "Keep the settings and log when the plugin is deleted" is unticked and the plugin is deleted, then the options, the log and the scheduled retries are removed, and the number and label stored on each order are kept. Given it is ticked, then the options and the log stay too.
    - [ ] Given the plugin is reactivated, then the counter continues from its stored value, and orders numbered before still show their labels.

**v0.2 features.** Words as above. The *label* in v0.2 is: prefix, then the date (if chosen) and its separator, then the number with leading zeros, then the suffix. Example: prefix `WEB-`, date `YYYYMM`, separator `-`, minimum digits 4, suffix empty, number 7 on 2026-12-26 gives `WEB-202612-0007`. With every v0.2 setting at its default the label is exactly the v0.1 label. The *increment* is the step between two numbers (default 1); *the counter* is still the last number given, and the next order gets the counter plus the increment.

11. **F11. A suffix. (v0.2)** WooCommerce → Order Numbers gets a Suffix field under Prefix.
    - [ ] Given a new install or an upgrade from v0.1, then the suffix is empty and no label changes.
    - [ ] Given suffix `-W` and prefix `WEB-`, minimum digits 4, when an order is numbered at 7, then its label is `WEB-0007-W` and the stored number is the integer 7.
    - [ ] Given a suffix longer than 20 characters or with characters outside the set allowed for the prefix (F1), then it is refused with the reason and nothing is saved (REST: 400 with the same text).
    - [ ] Given the owner changes the suffix, then orders that already have a number keep their label; the screen says so beside the field.
    - [ ] Given a suffix that is only digits, then it is accepted, and the screen shows the preview (F14) so the owner sees the label.
    - [ ] Given a user without `manage_woocommerce`, or a request without a nonce, then the route refuses with 403.

12. **F12. A date in the label. (v0.2)** A Date field with a list: none (default), `YYYY`, `YY`, `YYYYMM`, `YYMM`, `YYYYMMDD`, `YYMMDD`; and a Separator after the date: none (default), `-`, `_`, `/` or `.`. The date is the moment the number is given, in the site's timezone. The number does not restart when the date changes.
    - [ ] Given date `none`, then the label has no date and no separator, whatever the separator field holds.
    - [ ] Given date `YYYYMM`, separator `-` and an order numbered on 2026-12-26 at 23:59 site time, then the label is `WEB-202612-0007` and the date comes from the site's timezone, not from UTC.
    - [ ] Given the same order is saved again, or the status changes again, then the label does not change (it is read from the stored label, F4).
    - [ ] Given an order created on 31 December and paid on 2 January, then its date is the day of numbering (2 January); the screen says "The date is the day the number is given."
    - [ ] Given a date format outside the list or a separator outside the list, then it is refused (REST: 400).
    - [ ] Given the date changes from one day to the next, then the number keeps counting up and no number is repeated (§6.1, §6.2).
    - [ ] Given a site whose timezone has a daylight-saving change, then the date is still the local date at the moment of numbering.
    - [ ] Given a permission failure, then the same 403 as F1.

13. **F13. An increment. (v0.2)** An Increment field, a whole number from 1 to 100, default 1.
    - [ ] Given increment 10 and the counter at 1050, then the next order gets 1060, and the screen shows "Next number: 1060."
    - [ ] Given the owner changes the increment from 1 to 10 with the counter at 1050, then the next order gets 1060 and the counter never goes down; orders that already have a number keep it.
    - [ ] Given the counter at 1050 and increment 10, when the owner enters a next number of 1055, then it is refused: "1055 or a higher number is already counted. Enter 1060 or more." and the counter is unchanged. Given 1070, then the counter becomes 1060 and the next order gets 1070.
    - [ ] Given a new install with increment 10, then the next number can be 10 or more; "1" is refused with "Enter 10 or more."
    - [ ] Given an increment outside 1 to 100 or not a whole number, then it is refused with the reason.
    - [ ] Given 20 orders that reach Processing at once with increment 5, then they receive 20 different numbers, each 5 more than the one before, none repeated (F6 with a step).
    - [ ] Given the counter plus the increment would be longer than 15 digits, then the order is not numbered, a log line records it ("Order 57 was not numbered: the next number is too long."), no retry is scheduled, and the status block shows red.
    - [ ] Given the increment is 5, then what "without gaps" means (F3) is: two orders numbered one after the other differ by exactly the increment that was set at that moment. The settings screen says so beside the field. A failed or rolled-back save still returns the number (F3).
    - [ ] Given a user without `manage_woocommerce`, or no nonce, then the route refuses with 403.

14. **F14. A preview of the next label. (v0.2)** Under the fields the screen shows "The next order will be numbered WEB-202612-0007-W." and, when the saved settings differ from the fields, the same line for the unsaved values.
    - [ ] Given any valid settings, then the preview is the label the next order would get now, built by `Format\Label` with the same code as a real number, and it does not take a number.
    - [ ] Given invalid fields, then the preview shows nothing, and the field's error shows instead.
    - [ ] Given the preview is shown, then it costs no write: the counter is read, not changed, and a test shows the counter is the same before and after.
    - [ ] Given the REST read fails, then the preview shows the error text and a retry (§9 Admin UI).
    - [ ] Given a user without `manage_woocommerce`, then the route refuses with 403.

15. **F15. A reset by year, month or day. (v0.3)** A Reset field with a list: none (default), `yearly`, `monthly`, `daily`; and a Start field, a whole number from 1 (default 1), the number the counter goes back to at a reset. A *period* is the year, month or day of the moment of numbering, in the site's timezone; when the clock is earlier than the stored period, the stored period is kept and its date is used (the criterion below). The first order numbered in a new period gets the start number; later orders in that period get the counter plus the increment (F13). A reset is allowed only when the date in the label is at least as fine as the reset: `yearly` needs `YYYY`, `YY`, `YYYYMM`, `YYMM`, `YYYYMMDD` or `YYMMDD`; `monthly` needs `YYYYMM`, `YYMM`, `YYYYMMDD` or `YYMMDD`; `daily` needs `YYYYMMDD` or `YYMMDD`. Any other pair is refused with the reason (e.g. "A yearly reset needs the year in the date.").
    - [ ] Given reset `none` (default), then the counter only rises, as in v0.2, and the period is not read or written.
    - [ ] Given reset `monthly`, date `YYYYMM`, separator `-`, minimum digits 4, and the counter at 1050 in December 2026, when the first order in January 2027 is numbered, then its label is `WEB-202701-0001` and the counter becomes 1. The December label `WEB-202612-1050` is unchanged.
    - [ ] Given the same reset, when a second order in January 2027 is numbered, then it gets 2; within a period the counter never goes down.
    - [ ] Given 23:59 on 31 December and then 00:01 on 1 January in the site's timezone, with reset `daily` and date `YYYYMMDD`, then the second order gets the start number under the new date.
    - [ ] Given reset `daily` with date `none`, or `monthly` with date `YYYY`, or any pair the rule above refuses, then the save is refused with the reason (REST: 400) and nothing changes.
    - [ ] Given reset `daily` and date `YYMMDD` are saved, when the owner then changes the date to `none` alone, then that change is refused and the screen says the reset needs a date.
    - [ ] Given a period with no numbered orders, then the next order in a later period still gets the start number; a period is compared with the stored period, not counted.
    - [ ] Given the site's clock or timezone moves so that the new period is earlier than the stored one, then no reset happens, the counter keeps rising and the stored period is kept; the counter never goes down. The label's date comes from the stored period, not the clock: with reset `monthly`, date `YYYYMM`, stored period `202701`, counter 1, and the clock back in December 2026, the next label is `WEB-202701-0002`, not `WEB-202612-0002`. For a date finer than the reset, the date is the first day of the stored period: with `monthly` and `YYYYMMDD`, stored `202701` gives `20270101`.
    - [ ] Given the owner changes Start while orders are numbered, then the counter is not changed; Start applies at the next reset only. The F13 next-number rule applies within the current period.
    - [ ] Given a reset, then the counter and the stored period are read and written in the numbering transaction under the same row lock (§9); an exception restores both (F3). Orders numbered in earlier periods keep their labels (F12).
    - [ ] Given 20 orders that reach Processing at once across a period boundary, then they receive 20 different labels, and each label is unique because its date differs or its number does (§6.1, §6.2).
    - [ ] Given the preview (F14) with a reset, then it shows the label the next order would get: the start number if the period has changed since the last number, otherwise the next number. Its date follows the same rule as a real label (an earlier clock uses the stored period). It writes nothing, and the counter and the period are the same before and after.
    - [ ] Given a user without `manage_woocommerce`, or no nonce, then the route refuses with 403.

## 9. Design

**Components** (thin plugin, fat core: C1 bootstrap and HPOS declaration, C2 settings, C3 admin UI kit, C4 REST base, C5 job runner, C6 event log come from the core and are not listed; C12 lifecycle is the plugin's own `Lifecycle`, row 16):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 1 | `Settings\Rules` | Validates the prefix, next number and minimum digits | C2 |
| 2 | `Format\Label` | Builds the label from prefix, number and minimum digits | Rules |
| 3 | `Counter\Counter` | The atomic counter: take the next number, raise the counter | `$wpdb` |
| 4 | `Counter\Transaction` | Opens and closes the transaction, sets the wait limit and restores it, rolls back | `$wpdb` |
| 5 | `Assign\Eligibility` | Decides if an order gets a number: type, status, already has one, renewal, `perfson_should_number_order` | WooCommerce |
| 6 | `Assign\Assigner` | Inside one transaction: takes a number and writes the two meta values | Counter, Transaction, Label |
| 7 | `Assign\Triggers` | Listens to new orders and status changes and calls the Assigner once | Eligibility, Assigner |
| 8 | `Assign\Retry` | Schedules and runs the retry when the counter was busy | C5, Assigner |
| 9 | `Display\NumberFilter` | Returns the label from `woocommerce_order_number` | WooCommerce |
| 10 | `Search\AdminSearch` | Adds the label to the orders-list search fields, HPOS and legacy | WooCommerce |
| 11 | `Search\TrackingLookup` | Turns a typed label into an order id for the "Track your order" form | WooCommerce |
| 12 | `Audit\DeletionWatch` | Logs when a numbered order is permanently deleted | C6 |
| 13 | `Admin\SettingsScreen` | The one screen: the three fields and the status block | Rules, Status |
| 14 | `Admin\Status` | Reads the counter, the storage engine, the orders waiting and the warnings | Counter, WooCommerce |
| 15 | `Rest\Routes` | Read and save the settings | Rules, Counter |
| 16 | `Lifecycle` | Install, upgrade and deactivate on each site: creates the options (the counter starts at the highest stored number on a reinstall) and the log table, runs migrations by `perfson_db_version`, schedules and removes the nightly clean-up; uninstall is `uninstall.php` | `$wpdb`, C5 |
| 17 | `Log\EventLog` | The plugin's copy of CORE C6: writes and reads log lines; the nightly clean-up removes lines older than 365 days, then the oldest beyond 5,000 rows (500 per batch, 20 seconds a run) | `$wpdb`, Lifecycle |
| 18 | `Admin\Diagnostics` | Builds the Copy diagnostics text (CORE C8) and the Site Health section | Status, EventLog |

**Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `perfson_last_number` (the counter: the last number given) | one option, not autoloaded, read and written only with SQL | 0 | yes, unless "keep" ticked |
| `perfson_prefix` | option | empty | yes, unless "keep" |
| `perfson_min_digits` | option | 1 | yes, unless "keep" |
| `perfson_keep_data` | option | off | yes |
| `perfson_db_version` | option | current | yes |
| `_perfson_number` (integer) and `_perfson_label` (string) | order meta (HPOS meta table or post meta) | none until numbered | **no, never removed by the plugin** |
| Log lines (retries, busy counter, deleted numbered orders), kept 365 days and at most 5,000 rows | C6 event log | none | yes, unless "keep" |
| One retry action per busy order (group `perfson`) | Action Scheduler | none | yes (cancelled) |
| Nightly clean-up of the log | one scheduled event | on activation | yes |

**How a number is given.** The Assigner runs `START TRANSACTION`, then `UPDATE {options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = 'perfson_last_number'`, then reads the new value in the same transaction, formats the label, writes the two meta values through the order object's `update_meta_data` and `save_meta_data`, and runs `COMMIT`. The `UPDATE` holds a row lock until the commit, so a second order waits for the first and takes the next number: the counter is never read first and written after. On any failure it runs `ROLLBACK`, which also restores the counter. The wait limit is set for the session with `innodb_lock_wait_timeout` (5 seconds) and put back afterwards. Before and after the change the cached copy of the option is deleted. If WooCommerce's save runs its own `START TRANSACTION` (which would end ours), the developer finds this first (§15, 2) and the fallback is a small table of numbers with a unique key, written in our own transaction.

**Which orders and when.** The Triggers listen to `woocommerce_new_order` and, at priority 1, `woocommerce_order_status_processing` and `woocommerce_order_status_completed` (not `woocommerce_order_status_changed`, which runs after WooCommerce queues its emails, so they would carry its own number). An order is numbered when it is created in, or changes from a status that is not a numbering status into, Processing or Completed, and Eligibility passes: it is a `shop_order`, it has no `_perfson_number`, it is not a renewal and the filter allows it. A move from Processing to Completed is not such a change, so an order that was paid before activation and is completed afterwards is not numbered (Must never 3). An order that was Pending before activation and is paid afterwards is numbered.

**Hooks and REST.** Filter `perfson_should_number_order( $default, $order )`; filter `perfson_label( $label, $number, $order )`; action `perfson_order_numbered( $order_id, $number, $label )`. Routes under `performant-sequential-order-numbers/v1`, all `manage_woocommerce` and a REST nonce: `GET /settings`, `POST /settings`.

**Admin UI.** One submenu, WooCommerce → Order Numbers. Fields as in F1, a status block as in F9, the keep-data box. Native WordPress components. Empty, loading and error states: a REST failure shows the error text and a retry. Nothing outside this screen.

**Component → flows map** (approved with the spec):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Settings/*`, `src/Format/*` | F1, F2 | shop_manager, administrator |
| `src/Counter/*` | F2, F3, F6 | administrator (the work itself has no user) |
| `src/Assign/Eligibility*`, `src/Assign/Triggers*` | F2, F3 | customer (places the order), administrator |
| `src/Assign/Assigner*` | F2, F3, F6, F7 | customer, administrator |
| `src/Assign/Retry*` | F7 | administrator |
| `src/Display/*` | F4 | customer, shop_manager, administrator |
| `src/Search/*` | F5 | customer (the tracking form), shop_manager |
| `src/Audit/*` | F8 | administrator |
| `src/Admin/*`, `src/Rest/*` | F1, F9, F10 | shop_manager, administrator, customer (refused) |

**v0.2 additions to the design** (**v0.2**; rows 1 to 18 do not change except as listed).

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 19 | `Format\DateStamp` | Turns the moment of numbering into the chosen date text in the site's timezone | WordPress |
| 20 | `Format\Preview` | Builds the label the next order would get, without taking a number | Label, DateStamp, Counter (read only) |

v0.2 extends four existing components: `Settings\Rules` (suffix, date format, separator, increment, and the next-number rule with a step), `Format\Label` (suffix and date), `Counter\Counter` (adds the increment instead of 1), `Rest\Routes` (the new fields in `GET` and `POST /settings`, and `preview` in the read). `Admin\SettingsScreen` shows the fields and the preview. The Assigner, Triggers, Retry, filters and the search stay as they are.

**Data added in v0.2.**

| Setting | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `perfson_suffix` | option | empty | yes, unless "keep" |
| `perfson_date_format` (`none`, `Y`, `y`, `Ym`, `ym`, `Ymd`, `ymd`) | option | `none` | yes, unless "keep" |
| `perfson_date_separator` | option | empty | yes, unless "keep" |
| `perfson_increment` | option | 1 | yes, unless "keep" |

No new table, no new order meta: `_perfson_number` stays the integer and `_perfson_label` holds the whole label. An upgrade from v0.1 adds no migration beyond `perfson_db_version`; a missing option reads as its default.

**How a number is given in v0.2.** The one change to the v0.1 steps: the `UPDATE` adds the increment, `CAST(option_value AS UNSIGNED) + %d` with the increment as a prepared integer, in place of `+ 1`. The increment is read once before the transaction opens; the date text is made before the transaction opens (so the lock is not held while formatting) from the moment of numbering. A change of the increment while orders are numbered is safe, because the counter row is still raised by one `UPDATE` under its row lock and never lowered. Nothing else about the transaction, the wait limit, the rollback or the retry changes.

**Hooks.** `perfson_label( $label, $number, $order )` (v0.1) receives the whole label, with prefix, date and suffix. No new hook.

**Admin UI, v0.2.** The same screen. New fields: Suffix, Date, Separator, Increment, then the preview. Empty state: the defaults. Error state: each field shows its refusal; a failed REST call shows the text and a retry. Permission state: the screen and the routes need `manage_woocommerce`.

**Component to flows map, v0.2:**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Settings/*`, `src/Format/*` | F11, F12, F13, F14 | shop_manager, administrator |
| `src/Counter/*` | F13 | administrator (the work itself has no user) |
| `src/Admin/*`, `src/Rest/*` | F11 to F14 | shop_manager, administrator, customer (refused) |

**v0.3 additions to the design** (**v0.3**; no new component, so §9's list stays as it is).

v0.3 extends three existing components: `Settings\Rules` (the reset and the start, and the rule that the date is at least as fine as the reset), `Counter\Counter` (the period check and the reset, in the same transaction as the number), `Format\Preview` (the reset-aware next label). `Rest\Routes` takes the two fields in `GET` and `POST /settings`; `Admin\SettingsScreen` shows them. Assigner, Triggers, Retry, filters and search stay as they are.

**Data added in v0.3.**

| Setting | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `perfson_reset` (`none`, `yearly`, `monthly`, `daily`) | option | `none` | yes, unless "keep" |
| `perfson_reset_start` | option | 1 | yes, unless "keep" |
| `perfson_counter_period` (the period text last counted, e.g. `202612`) | option | empty | yes, unless "keep" |

**How a number is given in v0.3.** With reset `none`, the v0.2 steps are unchanged and the period is not read. With a reset, the numbering transaction reads the counter and the period under the same row lock. If the current period differs from the stored one and is later, the number given is the start number, the counter is set to it (it is the last number given, as in v0.2), and the period is written; if it is the same, the counter rises by the increment as in v0.2; if it is earlier, the counter rises and the period is kept, and the date text is taken from the stored period, not the clock (for a date finer than the reset, its first day). The date text is first made from the clock before the transaction opens, so the lock is not held while formatting; when the period read under the lock is earlier, the date text is rebuilt from the stored period inside the transaction (PHP only, no extra query). A number is then given once per stored period, so every label stays unique. The counter is never lowered except by such a reset.

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page that shows no order (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| A page that shows an order number (thank-you, My Account) | +0 queries | a test comparing query counts |
| The request where an order reaches a numbering status | at most 9 queries beyond WooCommerce's own: wait limit, `START TRANSACTION`, the counter's `UPDATE` and read, the re-check, two meta inserts, `COMMIT`, wait-limit restore (measured in `AssignerTest`; starting point to confirm) | a PHPUnit test on the status change |
| The counter lock | held for one write; at most 50 ms at the 95th percentile on the large fixture (starting point to confirm); the wait limit is 5 seconds | nightly measurement on the large fixture with 20 parallel requests |
| Orders list of 50 orders (active vs inactive) | at most 2 more queries | PHPUnit with the large fixture |
| Our settings screen | at most 10 queries and 300 ms on the large fixture | PHPUnit and the nightly fixture |
| Background work | the retry handles one order per action; the clean-up 500 rows per batch, 20 seconds | a test with 10,000 log rows |

**v0.2 budget lines** (**v0.2**):

| Context | Budget | How measured |
| --- | --- | --- |
| Any front-end page, with every v0.2 setting on | +0 queries, 0 bytes of new code: labels are read from the stored meta (F4), nothing is built on a page load | the v0.1 query tests, run with the v0.2 settings on |
| The request where an order reaches a numbering status | the same 9 queries as v0.1; the date and the increment add none (the settings are read where the prefix is read, the date is made in PHP) | `AssignerTest` with date, suffix and increment set |
| The settings read with the preview | at most 1 more query than v0.1 (the counter read); the screen stays inside 10 queries and 300 ms | PHPUnit and the nightly fixture |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix; `Requires Plugins: woocommerce`.
- Runs alongside: other order-number plugins (a notice on our screen when another plugin filters `woocommerce_order_number` at a priority that overrides ours, §15, 5), invoice and export plugins that read `get_order_number()`, subscription plugins (renewals are skipped, F3), payment gateways that use webhooks, Action Scheduler.
- Multisite: each site has its own counter, settings and log; no network screen. A test runs on multisite.
- Block editor, classic editor, shortcodes, widgets: not used.
- WooCommerce: HPOS on and off and block checkout are tested; declared compatible. Block-based emails: §15, 6.
- A nightly job runs the suite against the newest WooCommerce.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F4 | PHPUnit `display` | the same label in the list, notes, emails, REST and `get_order_number()`; URL unchanged |
| P2, F4 | CI matrix `hpos-legacy-multisite` | F2 to F6 pass on HPOS, legacy and multisite, and nightly on the newest WooCommerce |
| P3, F3 | PHPUnit `gapless-cases` | every case line in F3 |
| P4 | PHPUnit `no-number-at-creation` | a Pending order has none |
| F1 | PHPUnit + Playwright `settings` | validation, raise-only, prefix change leaves old labels |
| F2 | PHPUnit `assign` | one number per order, padding, direct Completed, double webhook |
| F5 | PHPUnit + Playwright `search` | list search on HPOS and legacy; tracking form |
| Must never 1, F6 | PHPUnit `parallel` (20 processes) | consecutive, unique numbers |
| Must never 2 | PHPUnit `never-reuse` | after delete, trash and cancel, the next label is not any earlier label (with a reset, the date makes it different) |
| Must never 3 | PHPUnit `old-orders` | orders paid before activation stay unnumbered |
| Must never 4 | PHPUnit `not-numbered` | draft, pending, failed, refund, renewal, filter-rejected |
| Must never 5 | PHPUnit `raise-only` | lowering is refused, except at a reset with a period change (F15) |
| Must never 6 | PHPUnit `only-our-meta` | order id, URL and other data unchanged |
| Must never 7 | PHPUnit `zero-queries` | +0 queries on a front-end page that shows no order |
| Must never 8, F10 | PHPUnit `uninstall` | meta stays; options removed unless "keep" |
| Must never 9 | PHPUnit `no-outside-calls` | no HTTP request |
| F3 rollback | PHPUnit `rollback` | an exception restores the counter |
| F7 | PHPUnit `busy-counter` | a held lock produces a retry and one number |
| F8 | PHPUnit `deleted-log` | one line per numbered deletion |
| F9 | Playwright `status-block` | warnings and counts |
| Nightly | CI `woocommerce-latest` | assign, display and search pass on the newest WooCommerce |

Edge cases: a prefix with a trailing space or only digits; minimum digits 12 and a counter near 15 digits; an order with a status plugin's custom status; a gateway that sets Processing and Completed in the same request; an order edited by two admins at once; an object cache plugin active; a read-only meta key set by another plugin; WooCommerce deactivated while the plugin is active (the screen says so; nothing is numbered); an order created by REST with a `set_paid` flag; multisite with the same prefix on two sites.

**v0.2 tests** (**v0.2**):

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F11 | PHPUnit `suffix` | label with suffix; refused values; old labels unchanged |
| F12 | PHPUnit `date-label` | site timezone, midnight edge, daylight-saving day, stored label unchanged, list-only values, number not restarted |
| F13 | PHPUnit `increment` | step of the increment; next-number rule; change of increment never lowers the counter; 15-digit limit |
| F13, Must never 1 | PHPUnit `parallel` with increment 5 (20 processes) | 20 unique numbers, each 5 apart |
| F13, F3 | PHPUnit `rollback` with increment 5 | an exception restores the counter |
| F14 | PHPUnit + Playwright `preview` | preview equals the real label; the counter is unchanged; error and retry states |
| F11 to F14 | PHPUnit `zero-queries` and `AssignerTest` | the v0.2 budget lines hold |
| F11 to F14 | PHPUnit `old-labels-upgrade` | with v0.1 data, every label and the counter are unchanged after the upgrade and the defaults give v0.1 labels |
| Must never 9 | PHPUnit `no-outside-calls` | still no HTTP request with v0.2 on |

**v0.3 tests** (**v0.3**):

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F15 | PHPUnit `reset` | a reset once per period; start number; the counter rises within a period; an earlier period never resets and its label uses the stored period's date (monthly `YYYYMM`, stored 202701, clock in 202612: `WEB-202701-0002`, never `WEB-202612-0002`); reset `none` leaves the period unread |
| F15 | PHPUnit `reset-rule` | each reset with each date format: the allowed pairs save, the others are refused with the reason; date change alone refused when a reset needs it |
| F15, Must never 1 | PHPUnit `parallel-reset` (20 processes, clock set across a period boundary) | 20 unique labels, no duplicates |
| F15, F3 | PHPUnit `rollback-reset` | an exception restores the counter and the period together |
| F14, F15 | PHPUnit `preview` | reset-aware preview equals the real label; counter and period unchanged |
| F15 | PHPUnit `zero-queries` | the v0.2 and v0.3 budget lines hold |

## 13. Privacy, security and outside connections

- **External requests:** none. Never telemetry. Readme "External services": "This plugin makes no outside requests."
- **Personal data stored:** none. The log lines hold the order number, the order id and the id of the user who deleted it. It is a user id, not a name or an email; no exporter or eraser row is registered for it (provisional, §15, 7).
- **Capability and nonce:** the screen and the routes need `manage_woocommerce`; every write needs a nonce. Output escaped. The prefix is stored sanitised and escaped on output; the routes take numbers and short text, never URLs or code. Searches use prepared statements.
- **v0.2 (v0.2):** still no outside request and no personal data. The suffix is sanitised and escaped like the prefix; the date format and the separator are accepted only from fixed lists; the increment is an integer from 1 to 100 and goes into SQL as a prepared integer.
- **v0.3 (v0.3):** still no outside request and no personal data. The reset is accepted only from its fixed list, and the start is a whole number that goes into SQL as a prepared integer.

## 14. Install, upgrade, deactivate, uninstall

Install creates the options with the counter at 0, and schedules the nightly clean-up. When the counter option is missing but orders already hold numbers (a reinstall after an uninstall without "keep"), install sets the counter to the highest `_perfson_number` stored on any order, HPOS and legacy storage, so no number is given twice (Must never 2). Upgrade runs by `perfson_db_version`; no released version exists. **Deactivate** keeps all data and removes the nightly clean-up; orders reaching a numbering status while the plugin is off get no number and no catch-up is made (F3, F9). **Uninstall** always removes the nightly clean-up and our scheduled actions (group `perfson`), and removes the options and the log unless "keep" is ticked; it never removes the number and label stored on orders (Must never 8). The "keep" choice itself is always removed. The readme says that after uninstall orders show WooCommerce's own numbers again.

**v0.2 (v0.2).** Upgrade from v0.1 creates no option on its own; a missing v0.2 option reads as its default, so every v0.1 label and the counter stay as they were. Uninstall removes the four new options unless "keep" is ticked; the number and label on orders stay.

**v0.3 (v0.3).** Upgrade from v0.2 creates no option on its own; a missing reset option reads as `none` and the start as 1, so every v0.2 label and the counter stay as they were, and the period is not written until a reset is chosen. Uninstall removes the three new options unless "keep" is ticked; the number and label on orders stay.

## 15. Open questions

1. Demand beyond install counts is unmeasured: forum thread counts were not collected. The maintainers measure after release.
2. Whether WooCommerce's order save, HPOS and legacy, issues its own `START TRANSACTION` between our `UPDATE` and our `COMMIT` and so ends our transaction. The developer checks first (§9 fallback if it does). The spec of the whole design depends on this answer; the first milestone is a test of exactly this.
   - **Answered (2026-12-25): nothing ends our transaction.** WooCommerce 11.4.1 on MariaDB 10.11 (`mariadb:10.11` from `.dev.env`), both HPOS and legacy storage. `TransactionProbeTest` records the SQL:
     - between our `UPDATE` of the counter and our `ROLLBACK`, with our two meta writes and `save_meta_data()` in between, the only statements are our two meta inserts: no `START TRANSACTION`, `BEGIN`, `COMMIT`, `SET autocommit` or implicit-commit DDL;
     - the `woocommerce_order_status_processing` hook (where F3 numbers orders) runs with no transaction control statement before it and none after it, so WooCommerce does not wrap the status change in a transaction of its own;
     - after the `ROLLBACK` the counter and both meta values are as they were before the `UPDATE`.
     - The design in §9 stands. The test asserts these results, so a WooCommerce update that changes them fails the nightly run (§11).
3. Whether the WooCommerce REST orders endpoint can search by a custom number without our own route. v0.1 only shows the number in `number`. The developer reports.
   - **Answered (2026-12-26), WooCommerce 11.4.1: no, not by default.** `GET /wc/v3/orders?search=WEB-1042` returns 200 with no orders, on HPOS and on legacy storage, while a search by the WooCommerce id finds the order. `Search\AdminSearch` adds its keys only when `is_admin()`, and a REST request is not in the admin, so its filters are not attached there. With those two keys added, as in the admin, the same search returns the labelled order on both storages. A customer is refused with 401 or 403, the same with and without the keys. `RestOrdersSearchTest` pins these results. No route is added (§7).
4. Search volumes for §5: measured after release.
5. How to detect another plugin that also overrides `woocommerce_order_number` (the developer picks the check, and its wording on our screen).
6. How WooCommerce 10's block-based emails read the order number: the developer tests every core email against F4.
   - **Answered (2026-12-25), WooCommerce 11.4.1:** `DisplayTest` calls `trigger()` on every core email and captures subject and body with `pre_wp_mail`. New order, cancelled, failed, processing, refunded and customer invoice show the stored label. The on-hold, completed and customer note emails (as their default templates render here) show no order number at all, so there is nothing to replace. Block-based emails were not switched on in this test; if WooCommerce enables them by default, the test is re-run with them.
   - The thank-you number is in the `checkout/thankyou.php` template, not the `woocommerce_thankyou` hook output; WooCommerce's order status note names no order number.
7. Whether the stored user id in the deletion log needs a privacy exporter and eraser row: the developer checks against WordPress's guidance; no component waits.
   - **Answered (2026-12-26), provisional (planner, 2026-12-25; Mike reviews at the release gate):** no personal-data exporter or eraser for the log. A `deleted` line stores the id of the user who deleted the order, never a name or an email, and is kept at most 365 days (§9 Data, `Log\EventLog`). The alternative, if Mike decides otherwise: register an exporter and an eraser that list, and blank `user_id` in, our log rows for the requested user.
8. Which MySQL and MariaDB versions the transaction and lock-wait setting were tested on, and the wait limit of 5 seconds: the developer measures against the large fixture and the budgets in §10, which are starting points.

9. **(v0.2)** Which date the competitor's order-date prefix uses (the order's creation date or another) is not on its page. v0.2 uses the day the number is given, so dates never go backwards as numbers go up. If owners expect the order's creation date, that is a later change.
10. **(v0.3)** With a reset, two labels could in principle look alike across a date-format change, when the separator is empty and the digits run together (e.g. daily `YYYYMMDD` then monthly `YYYYMM`). F15 keeps every label unique within the rules above, but the owner may want a separator forced when a reset is on. Not decided here; the v0.3 build issue can settle it with a test.
   - **Answered (2026-12-28, #109, provisional):** with a reset other than `none` the separator may not be empty; the save is refused with "A reset needs a separator after the date." (400 on `date_separator`, or on `reset` when that is what changed). Every separator in the list is a non-digit, so date texts of different lengths can't run into the number (§6.2). `ResetRuleTest` covers it.
   - **Answered (2026-12-26):** tested on MariaDB 10.11 (`mariadb:10.11` from `.dev.env`; server 10.11.20). `ParallelTest` starts 20 processes at one moment; the counter row was held at most 4.7 ms at the 95th percentile (nearest rank, the 19th of 20; measured in the test's worker as an upper bound), inside the 50 ms budget of §10. The transaction sets `innodb_lock_wait_timeout` to 5 and restores it (asserted by `CounterTest` and `TransactionTest`). The nightly matrix (MySQL 8.0 and 8.4, the large fixture) runs the same test; no figures are claimed for it here.

## 16. Sources

- Plugin figures and the competitors' pages: `api.wordpress.org` plugin information and the plugin pages linked in §4 (read 2026-12-25; no competitor plugin was installed).
- One-star topics: the plugins' `/reviews/?filter=1` pages and the topics linked in §3 (read 2026-12-25).
- WooCommerce's `woocommerce_order_number` filter and `WC_Order::get_order_number()`; its HPOS search-field filters and the tracking form's `woocommerce_shortcode_order_tracking_order_id` filter: WooCommerce source and documentation, to verify against the current version by test (F4, F5).
