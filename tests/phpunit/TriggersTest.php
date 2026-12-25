<?php
/**
 * Assign\Triggers: an order is numbered once, when it first reaches Processing or Completed (SPEC §9, F2).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Triggers on HPOS and on legacy storage.
 */
class TriggersTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Orders made by the test, deleted afterwards (the Assigner commits).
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
	 * A counter at 6.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		remove_all_filters( 'perfson_should_number_order' );
		Triggers::init(); // Adding the same hook again changes nothing.
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( self::COUNTER );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order in a status.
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
	 * Moves an order to a status and saves it.
	 *
	 * @param \WC_Order $order  The order.
	 * @param string    $status The new status.
	 */
	private function move( \WC_Order $order, string $status ): void {
		$order->set_status( $status );
		$order->save();
	}

	/**
	 * The stored number, or null.
	 *
	 * @param \WC_Order|\WC_Order_Refund $order The order.
	 * @return string|null
	 */
	private function number( $order ): ?string {
		$values = Storage::stored_meta( $order->get_id(), '_perfson_number' );
		return $values ? $values[0] : null;
	}

	/**
	 * Pending → Processing numbers once; later moves change nothing.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbered_once_on_processing( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order();
		$this->assertNull( $this->number( $order ) );

		$this->move( $order, 'processing' );
		$this->assertSame( '7', $this->number( $order ) );

		foreach ( array( 'completed', 'on-hold', 'cancelled', 'refunded' ) as $status ) {
			$this->move( $order, $status );
			$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ), $status );
			$this->assertSame( '7', Storage::stored_counter(), $status );
		}
	}

	/**
	 * Created as Completed, and payment_complete().
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_created_completed_and_payment_complete( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order             = wc_create_order();
		$this->order_ids[] = $order->get_id();
		$order->set_status( 'completed' );
		$order->save();
		$this->assertSame( '7', $this->number( $order ) );

		$paid = $this->order();
		$this->assertNull( $this->number( $paid ) );
		$paid->payment_complete();
		$this->assertSame( '8', $this->number( $paid ) );
	}

	/**
	 * On hold gets none; Processing numbers; a repeat gives one number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_on_hold_then_processing_then_repeat( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order( 'on-hold' );
		$this->assertNull( $this->number( $order ) );

		$this->move( $order, 'processing' );
		$this->assertSame( '7', $this->number( $order ) );

		$this->move( $order, 'on-hold' );
		$this->move( $order, 'processing' );
		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( '7', Storage::stored_counter() );
	}

	/**
	 * Later callbacks (priority 10) already see the number, so the emails do.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_number_is_stored_before_priority_10( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order();
		$seen  = null;
		$cb    = static function ( $id, $o ) use ( &$seen ) {
			$seen = $o->get_meta( '_perfson_number' );
		};
		add_action( 'woocommerce_order_status_pending_to_processing', $cb, 10, 2 );
		$this->move( $order, 'processing' );
		remove_action( 'woocommerce_order_status_pending_to_processing', $cb, 10 );
		$this->assertSame( '7', (string) $seen );
	}

	/**
	 * An order paid while the triggers were off stays unnumbered when completed.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_paid_before_activation_stays_unnumbered( bool $hpos ) {
		Storage::use_hpos( $hpos );
		remove_action( 'woocommerce_new_order', array( Triggers::class, 'on_new_order' ), 1 );
		remove_action( 'woocommerce_order_status_processing', array( Triggers::class, 'on_status' ), 1 );
		remove_action( 'woocommerce_order_status_completed', array( Triggers::class, 'on_status' ), 1 );
		$order = $this->order();
		$this->move( $order, 'processing' );
		Triggers::init();

		$this->move( $order, 'completed' );
		$this->assertNull( $this->number( $order ) );
		$this->assertSame( '6', Storage::stored_counter() );
	}

	/**
	 * Refunds, renewals and filtered orders get none.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_ineligible_orders_get_none( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$parent = $this->order( 'on-hold' );
		$refund = wc_create_refund(
			array(
				'order_id' => $parent->get_id(),
				'amount'   => 1,
			)
		);
		$this->assertNull( $this->number( $refund ) );

		$renewal = $this->order();
		$renewal->update_meta_data( '_subscription_renewal', '123' );
		$renewal->save();
		$this->move( $renewal, 'processing' );
		$this->assertNull( $this->number( $renewal ) );

		add_filter( 'perfson_should_number_order', '__return_false' );
		$filtered = $this->order();
		$this->move( $filtered, 'processing' );
		$this->assertNull( $this->number( $filtered ) );

		$this->assertSame( '6', Storage::stored_counter() );
	}
}
