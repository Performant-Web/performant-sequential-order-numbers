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
		 * @return string
		 */
		public function get_status() {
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

// The order class Assign\Assigner type-hints; the methods it calls.
if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * Stub for PHPStan.
	 */
	class WC_Order extends WC_Abstract_Order {

		/**
		 * @return int
		 */
		public function get_id() {
			return 0;
		}

		/**
		 * @param string $key   The meta key.
		 * @param mixed  $value The value.
		 * @return void
		 */
		public function update_meta_data( $key, $value ) {}

		/**
		 * @param string $key The meta key.
		 * @return void
		 */
		public function delete_meta_data( $key ) {}

		/**
		 * @param bool $force_read Read again from the database.
		 * @return void
		 */
		public function read_meta_data( $force_read = false ) {}

		/**
		 * @return void
		 */
		public function save_meta_data() {}
	}
}
if ( ! class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
	require_once __DIR__ . '/phpstan-order-util.php';
}
