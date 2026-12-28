# Rollback

How to step back from Performant Sequential Order Numbers, and what it leaves behind. Each claim names the code that makes it true.

## Before you start

- **There is no earlier release.** 0.1.0 is the first. To go back to an earlier zip later, keep the zip of every release you install.
- **There is no downgrade step.** The plugin raises its schema version (`perfson_db_version`, `Lifecycle::DB_VERSION`) and never lowers it. An older build may not read data written by a newer one. Test a downgrade on a copy of the site before you do it on a live store.
- **Back up the database** before you uninstall. Uninstall with "keep" unticked deletes the counter and the log, and that cannot be undone.

## Step 1: deactivate (reversible, keeps all data)

Deactivate from Plugins. Nothing is deleted. What stops:

- Numbering: no order reaches a number while the plugin is off. Orders that reach Processing or Completed then get no number, and no catch-up is made when you turn it back on (`Assign\Triggers`, registered only while the plugin is active; SPEC §14).
- Showing the number: the order screen, emails, the orders list and My Account show WooCommerce's own order numbers again while the plugin is off (`Display\NumberFilter`).
- Search and "Track your order" by number, the REST `number` field and the settings screen (`Search\AdminSearch`, `Search\TrackingLookup`, `Rest\Routes`).
- The nightly log clean-up. Deactivation clears `perfson_log_cleanup` (`Lifecycle::deactivate`).
- Retry actions already queued stay in Action Scheduler (group `perfson`). They do not run while the plugin is off, because their handler is registered only by the plugin. Uninstall removes them.

Reactivating restores everything above. The counter and the numbers on orders are unchanged.

## Step 2: uninstall (deletes the plugin's data, not the order numbers)

Delete the plugin from Plugins. `uninstall.php` runs on each site of a network. It always removes:

- the nightly clean-up event (`perfson_log_cleanup`) and the Action Scheduler actions in group `perfson`
- the option `perfson_db_version`
- the option `perfson_keep_data`, the "keep" choice itself

Unless "keep" was ticked on the settings screen, it also removes:

- the options `perfson_last_number` (the counter), `perfson_prefix`, `perfson_min_digits`, `perfson_suffix`, `perfson_date_format`, `perfson_date_separator` and `perfson_increment`
- the log table `{prefix}perfson_log`, on each site

It never removes the order meta `_perfson_number` and `_perfson_label` (SPEC §6, Must never 8). After uninstall, orders show WooCommerce's own numbers again.

To keep the settings and log for a later reinstall, tick "Keep the settings and log when the plugin is deleted" before you delete the plugin.

## What the plugin leaves in the database

| Where | What | Removed on uninstall |
| --- | --- | --- |
| Options | `perfson_db_version`, `perfson_keep_data` | Always |
| Options | `perfson_last_number`, `perfson_prefix`, `perfson_min_digits`, `perfson_suffix`, `perfson_date_format`, `perfson_date_separator`, `perfson_increment` | Unless "keep" is ticked |
| Table | `{prefix}perfson_log`, one per site (the event log) | Unless "keep" is ticked |
| Order meta | `_perfson_number` (the number) and `_perfson_label` (the number as shown) | Never |
| Schedule | Daily event `perfson_log_cleanup` | Always |
| Action Scheduler | Actions in group `perfson` (retries, hook `perfson_retry_number`) | Always |

The order meta is stored in WooCommerce's order tables with HPOS, and in post meta with legacy storage.

## Reinstalling after an uninstall

- Without "keep": the counter starts at the highest `_perfson_number` on any order of the site, so no number is given twice (`Lifecycle::install`, SPEC §14).
- With "keep": the settings, the counter and the log come back as they were.

## What is not reversible

- Deleting the log table (without "keep") loses the record of permanently deleted orders.
- Deleting the counter (without "keep") is safe only because of the reinstall rule above. A counter that is reset by hand is not covered: it can lower the next number, which the plugin never does itself (SPEC §6, Must never 5).
