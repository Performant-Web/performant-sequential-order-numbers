<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\SequentialOrderNumbers
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-sequential-order-numbers/performant-sequential-order-numbers.php' );

// WooCommerce functions the plugin calls only after the requirement check has passed.
if ( ! function_exists( 'wc_get_orders' ) ) {
	/**
	 * Stub for PHPStan.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, mixed>
	 */
	function wc_get_orders( $args ) {
		return array();
	}
}
if ( ! function_exists( 'wc_get_order_statuses' ) ) {
	/**
	 * Stub for PHPStan.
	 *
	 * @return array<string, string>
	 */
	function wc_get_order_statuses() {
		return array();
	}
}
