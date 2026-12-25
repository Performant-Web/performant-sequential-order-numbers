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
// The order class Assign\Eligibility type-hints; the methods it calls.
if ( ! class_exists( 'WC_Abstract_Order' ) ) {
	/**
	 * Stub for PHPStan.
	 */
	abstract class WC_Abstract_Order {

		/**
		 * @return string
		 */
		public function get_type() {
			return '';
		}

		/**
		 * @param string $key The meta key.
		 * @return mixed
		 */
		public function get_meta( $key ) {
			return '';
		}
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
