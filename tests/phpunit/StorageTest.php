<?php
/**
 * Storage::use_hpos(): the switch must reach WooCommerce's order storage both ways.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests read the order tables with SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Every other HPOS and legacy test relies on use_hpos() switching storage; if it did not, they would all
 * run on one engine and still pass. This test proves the switch takes effect in both directions.
 */
class StorageTest extends WP_UnitTestCase {

	/**
	 * Orders made by the test, deleted afterwards.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Puts the HPOS setting back as the suite found it.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			wc_get_order( $id )->delete( true );
		}
		$this->order_ids = array();
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * With HPOS on, WooCommerce reports HPOS and the new order is a row in the orders table.
	 */
	public function test_use_hpos_true_stores_the_order_in_the_hpos_table() {
		Storage::use_hpos( true );

		$this->assertTrue( OrderUtil::custom_orders_table_usage_is_enabled() );

		$order             = Storage::create_order();
		$this->order_ids[] = $order->get_id();
		global $wpdb;
		$table = $wpdb->prefix . 'wc_orders';
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $order->get_id() ) );

		$this->assertSame( (string) $order->get_id(), (string) $found );
	}

	/**
	 * With HPOS off, WooCommerce reports legacy storage and the new order is a shop_order post.
	 */
	public function test_use_hpos_false_stores_the_order_as_a_shop_order_post() {
		Storage::use_hpos( false );

		$this->assertFalse( OrderUtil::custom_orders_table_usage_is_enabled() );

		$order             = Storage::create_order();
		$this->order_ids[] = $order->get_id();

		$this->assertSame( 'shop_order', get_post_type( $order->get_id() ) );
	}

	/**
	 * Restore() puts back the HPOS setting found before the first switch, whatever the tests did since.
	 */
	public function test_restore_puts_back_the_original_setting() {
		$before = get_option( Storage::HPOS_OPTION, 'no' );

		Storage::use_hpos( true );
		Storage::use_hpos( false );
		Storage::restore();

		$this->assertSame( $before, get_option( Storage::HPOS_OPTION, 'no' ) );
	}
}
