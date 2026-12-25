<?php
/**
 * The F3 case lines: numbers have no holes and are never reused (SPEC §12 gapless-cases).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers the gapless cases on HPOS and on legacy storage.
 */
class GaplessCasesTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Orders made by the test.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Both storages.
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
	 * Counter at 6, prefix WEB-, 4 digits.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( self::COUNTER );
		delete_option( 'perfson_prefix' );
		delete_option( 'perfson_min_digits' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order.
	 *
	 * @param string $status The status.
	 * @return \WC_Order
	 */
	private function order( string $status = 'pending' ): \WC_Order {
		$order             = Storage::create_order( $status, true );
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * Sets a status and saves.
	 *
	 * @param \WC_Order $order  The order.
	 * @param string    $status The status.
	 */
	private function move( \WC_Order $order, string $status ): void {
		$order->set_status( $status );
		$order->save();
	}

	/**
	 * The stored number or null.
	 *
	 * @param int $id The order id.
	 * @return string|null
	 */
	private function number( int $id ): ?string {
		$values = Storage::stored_meta( $id, '_perfson_number' );
		return $values ? $values[0] : null;
	}

	/**
	 * Drafts, Pending, Failed and Cancelled-before-paid get none.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_unpaid_orders_get_none( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$orders = array( $this->order( 'checkout-draft' ), $this->order( 'pending' ), $this->order( 'failed' ) );
		$other  = $this->order( 'pending' );
		$this->move( $other, 'cancelled' );
		$orders[] = $other;

		foreach ( $orders as $order ) {
			$this->assertNull( $this->number( $order->get_id() ) );
		}
		$this->assertSame( '6', Storage::stored_counter() );
	}

	/**
	 * 20 placed, 5 failed: 15 consecutive numbers.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_failed_orders_leave_no_holes( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$orders = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$orders[] = $this->order();
		}
		foreach ( $orders as $i => $order ) {
			$this->move( $order, 0 === $i % 4 ? 'failed' : 'processing' );
		}
		$numbers = array();
		foreach ( $orders as $order ) {
			$n = $this->number( $order->get_id() );
			if ( null !== $n ) {
				$numbers[] = (int) $n;
			}
		}
		sort( $numbers );
		$this->assertSame( range( 7, 21 ), $numbers );
	}

	/**
	 * A numbered order keeps its number when cancelled, refunded, partly refunded, trashed or restored.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbered_orders_keep_their_number( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order( 'processing' );
		$id    = $order->get_id();
		$this->assertSame( '7', $this->number( $id ) );

		wc_create_refund(
			array(
				'order_id' => $id,
				'amount'   => 2,
			)
		);
		$this->move( wc_get_order( $id ), 'cancelled' );
		$this->move( wc_get_order( $id ), 'refunded' );
		wc_get_order( $id )->delete( false );
		$this->assertSame( '7', $this->number( $id ) );
		$trashed = wc_get_order( $id );
		$trashed->set_status( 'pending' );
		wp_untrash_post( $id );
		$this->assertSame( '7', $this->number( $id ) );
		$this->assertSame( '7', Storage::stored_counter() );
		$this->assertSame( 'WEB-0007', wc_get_order( $id )->get_meta( '_perfson_label' ) );
	}

	/**
	 * A number is never reused after its order is deleted.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_deleted_number_is_not_reused( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$first = $this->order( 'processing' );
		$first->delete( true );
		$next = $this->order( 'processing' );
		$this->assertSame( '8', $this->number( $next->get_id() ) );
	}

	/**
	 * The label uses the prefix and padding.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_label_has_prefix_and_padding( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order( 'processing' );
		$this->assertSame( 'WEB-0007', wc_get_order( $order->get_id() )->get_meta( '_perfson_label' ) );
	}
}
