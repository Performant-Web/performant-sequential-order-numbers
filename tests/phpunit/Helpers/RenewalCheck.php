<?php
/**
 * Stands in for WooCommerce Subscriptions' wcs_order_contains_renewal(), for one test process.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The name is WooCommerce Subscriptions' own; the code under test calls it.

/**
 * Says every order is a renewal, so a test can see that the check is used.
 *
 * @return bool
 */
function wcs_order_contains_renewal() {
	return true;
}
