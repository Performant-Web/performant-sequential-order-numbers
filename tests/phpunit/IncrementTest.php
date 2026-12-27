<?php
/**
 * The increment: the counter goes up by a step, and a number too long is not given (SPEC F13).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Log\EventLog;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers the increment through the triggers, on HPOS and on legacy storage.
 */
class IncrementTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Every test runs once on each order storage.
	 *
	 * @return array<string, array{bool}>
	 */
	public function storage_modes(): array {
		return array(
			'legacy posts' => array( false ),
			'HPOS'         => array( true ),
		);
	}

	/**
	 * Orders made by the test.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * A counter at 1050.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		$this->set_counter( '1050' );
	}

	/**
	 * Removes what the test committed.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( self::COUNTER );
		delete_option( 'perfson_increment' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Sets the counter.
	 *
	 * @param string $value The value.
	 */
	private function set_counter( string $value ): void {
		delete_option( self::COUNTER );
		add_option( self::COUNTER, $value, '', 'no' );
	}

	/**
	 * Makes a pending order and moves it to Processing, with the triggers on.
	 *
	 * @param bool $hpos True for HPOS.
	 * @return \WC_Order
	 */
	private function paid_order( bool $hpos ): \WC_Order {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'pending', true );
		$this->order_ids[] = $order->get_id();
		$order->update_status( 'processing' );
		return $order;
	}

	/**
	 * Increment 10 from 1050 gives 1060; a later increment of 1 gives 1061 and keeps 1060.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_the_number_goes_up_by_the_increment( bool $hpos ) {
		update_option( 'perfson_increment', 10 );
		$first = $this->paid_order( $hpos );
		$this->assertSame( array( '1060' ), Storage::stored_meta( $first->get_id(), '_perfson_number' ) );

		update_option( 'perfson_increment', 1 );
		$second = $this->paid_order( $hpos );
		$this->assertSame( array( '1061' ), Storage::stored_meta( $second->get_id(), '_perfson_number' ) );
		$this->assertSame( array( '1060' ), Storage::stored_meta( $first->get_id(), '_perfson_number' ) );
	}

	/**
	 * A stored increment outside 1 to 100 reads as 1.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_bad_stored_increment_reads_as_one( bool $hpos ) {
		update_option( 'perfson_increment', 500 );
		$order = $this->paid_order( $hpos );
		$this->assertSame( array( '1051' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
	}

	/**
	 * Too long: no number, one log line, no retry.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_number_too_long_is_not_given_and_not_retried( bool $hpos ) {
		$this->set_counter( '999999999999995' );
		update_option( 'perfson_increment', 10 );
		$order = $this->paid_order( $hpos );

		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( '999999999999995', Storage::stored_counter() );
		$lines = array_values(
			array_filter(
				( new EventLog() )->recent( 50, 'too_long' ),
				static function ( $row ) use ( $order ) {
					return (int) $row['order_id'] === $order->get_id();
				}
			)
		);
		$this->assertCount( 1, $lines );
		$this->assertSame( sprintf( 'Order %d was not numbered: the next number is too long.', $order->get_id() ), $lines[0]['message'] );
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$this->assertFalse( as_has_scheduled_action( 'perfson_retry_number', array( 'order_id' => $order->get_id(), 'attempt' => 1 ), 'perfson' ) ); // phpcs:ignore Universal.Arrays.MultipleArraysInline,WordPress.Arrays.ArrayDeclarationSpacing
		}
	}
}
