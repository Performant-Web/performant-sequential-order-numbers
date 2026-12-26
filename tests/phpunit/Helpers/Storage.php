<?php
/**
 * Test helpers for order storage: HPOS or legacy posts, orders, and the SQL they run.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads and writes the counter and meta rows with SQL on purpose (SPEC §9).

namespace Performant\SequentialOrderNumbers\Tests\Helpers;

use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\SequentialOrderNumbers\Assign\Triggers;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Switches WooCommerce between HPOS and legacy storage, makes orders, and records SQL.
 */
class Storage {

	const HPOS_OPTION = 'woocommerce_custom_orders_table_enabled';

	/**
	 * The SQL collected by query_log(), or null when no log is running.
	 *
	 * @var string[]|null
	 */
	private static $log = null;

	/**
	 * The HPOS setting before the first use_hpos() call, put back by restore().
	 *
	 * @var string|false|null
	 */
	private static $original_hpos = null;

	/**
	 * Switches WooCommerce's order storage. Creates the order tables when HPOS is on.
	 *
	 * @param bool $on True for HPOS, false for legacy posts storage.
	 */
	public static function use_hpos( bool $on ): void {
		if ( null === self::$original_hpos ) {
			self::$original_hpos = get_option( self::HPOS_OPTION, 'no' );
		}
		self::set_option( $on ? 'yes' : 'no' );
		if ( $on ) {
			wc_get_container()->get( DataSynchronizer::class )->create_database_tables();
		}
	}

	/**
	 * Puts back the HPOS setting that was in place before the test suite switched it.
	 */
	public static function restore(): void {
		if ( null !== self::$original_hpos ) {
			self::set_option( self::$original_hpos );
			self::$original_hpos = null;
		}
	}

	/**
	 * Writes the HPOS setting. WooCommerce refuses to switch the authoritative table while orders are
	 * out of sync; each test deletes its own orders, so the switch is allowed for this one write only.
	 *
	 * @param string|false $value 'yes' or 'no'.
	 */
	private static function set_option( $value ): void {
		add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
		update_option( self::HPOS_OPTION, $value );
		remove_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
	}

	/**
	 * Creates and saves an order with one line item in the given status.
	 *
	 * @param string $status The order status, without the wc- prefix.
	 * @param bool   $triggers True to leave the Triggers on while the order is saved.
	 * @return WC_Order
	 */
	public static function create_order( string $status = 'pending', bool $triggers = false ): WC_Order {
		$item = new WC_Order_Item_Product();
		$item->set_name( 'Probe item' );
		$item->set_quantity( 1 );
		$item->set_subtotal( 10 );
		$item->set_total( 10 );

		$order = new WC_Order();
		$order->set_status( $status );
		$order->set_total( 10 );
		$order->add_item( $item );
		if ( $triggers ) {
			$order->save();
			return $order;
		}
		// Most tests number orders themselves, so the Triggers stay out of the way while the order is made.
		remove_action( 'woocommerce_new_order', array( Triggers::class, 'on_new_order' ), 1 );
		remove_action( 'woocommerce_order_status_processing', array( Triggers::class, 'on_status' ), 1 );
		remove_action( 'woocommerce_order_status_completed', array( Triggers::class, 'on_status' ), 1 );
		$order->save();
		Triggers::init();

		return $order;
	}

	/**
	 * Returns every SQL statement $wpdb runs while $callback runs, in order.
	 *
	 * @param callable $callback The code to watch.
	 * @return string[]
	 */
	public static function query_log( callable $callback ): array {
		self::$log = array();
		add_filter( 'query', array( self::class, 'record' ) );
		try {
			$callback();
		} finally {
			remove_filter( 'query', array( self::class, 'record' ) );
			$log       = self::$log;
			self::$log = null;
		}
		return $log;
	}

	/**
	 * Adds a named marker to the running query log, to place a callback in the sequence.
	 *
	 * @param string $name What the marker stands for.
	 */
	public static function mark( string $name ): void {
		if ( null !== self::$log ) {
			self::$log[] = 'MARK ' . $name;
		}
	}

	/**
	 * Filter callback: records one statement while a log runs.
	 *
	 * @param string $sql The statement about to run.
	 * @return string The same statement, unchanged.
	 */
	public static function record( $sql ) {
		if ( null !== self::$log ) {
			self::$log[] = (string) $sql;
		}
		return $sql;
	}

	/**
	 * Reads a meta value straight from the database, bypassing the order object.
	 *
	 * @param int    $order_id The order id (the post id on legacy storage).
	 * @param string $key      The meta key.
	 * @return string[] Every stored value for the key; empty when there is none.
	 */
	public static function stored_meta( int $order_id, string $key ): array {
		global $wpdb;
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$table = $wpdb->prefix . 'wc_orders_meta';
			$col   = 'order_id';
		} else {
			$table = $wpdb->postmeta;
			$col   = 'post_id';
		}
		return array_map(
			'strval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE %i = %d AND meta_key = %s', $table, $col, $order_id, $key ) )
		);
	}

	/**
	 * Reads the counter option straight from the database.
	 *
	 * @return string|null The stored value, or null when the row is missing.
	 */
	public static function stored_counter(): ?string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'perfson_last_number' ) );
		return null === $value ? null : (string) $value;
	}
}
