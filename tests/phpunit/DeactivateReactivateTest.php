<?php
/**
 * Deactivate and reactivate: numbers survive, and the counter carries on (SPEC F10).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Display\NumberFilter;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers the plugin being off (its callbacks removed, as if the code were not loaded) and back on.
 */
class DeactivateReactivateTest extends WP_UnitTestCase {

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

	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '0', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 1 );
		Triggers::init();
		NumberFilter::init();
	}

	public function tear_down() {
		Triggers::init();
		NumberFilter::init();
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
	 * Makes a pending order, with the Triggers on.
	 *
	 * @return \WC_Order
	 */
	private function pending_order(): \WC_Order {
		$order             = Storage::create_order( 'pending', true );
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * Moves an order to a status and saves it.
	 *
	 * @param \WC_Order $order  The order.
	 * @param string    $status The status.
	 */
	private function move( \WC_Order $order, string $status ): void {
		$order->set_status( $status );
		$order->save();
		Triggers::forget();
	}

	/**
	 * What deactivation leaves: our callbacks are not loaded.
	 */
	private function plugin_off(): void {
		Lifecycle::deactivate();
		remove_filter( 'woocommerce_order_number', array( NumberFilter::class, 'filter' ), 10 );
		remove_action( 'woocommerce_new_order', array( Triggers::class, 'on_new_order' ), 1 );
		remove_action( 'woocommerce_order_status_processing', array( Triggers::class, 'on_status' ), 1 );
		remove_action( 'woocommerce_order_status_completed', array( Triggers::class, 'on_status' ), 1 );
	}

	/**
	 * What reactivation does: set up, and the callbacks are loaded again.
	 */
	private function plugin_on(): void {
		Lifecycle::activate();
		Triggers::init();
		NumberFilter::init();
		Triggers::forget();
	}

	/**
	 * Numbers and labels stay while off, orders show WooCommerce's id, and a number paid while off stays unnumbered.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbers_survive_off_and_on( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$first  = $this->pending_order();
		$second = $this->pending_order();
		$this->move( $first, 'processing' );
		$this->move( $second, 'processing' );
		$this->assertSame( 'WEB-1', wc_get_order( $first->get_id() )->get_order_number() );
		$this->assertSame( 'WEB-2', wc_get_order( $second->get_id() )->get_order_number() );

		$this->plugin_off();

		foreach ( array( $first, $second ) as $order ) {
			$this->assertSame( (string) $order->get_id(), wc_get_order( $order->get_id() )->get_order_number() );
		}
		$this->assertSame( array( '1' ), Storage::stored_meta( $first->get_id(), '_perfson_number' ) );
		$this->assertSame( array( 'WEB-1' ), Storage::stored_meta( $first->get_id(), '_perfson_label' ) );
		$this->assertSame( array( '2' ), Storage::stored_meta( $second->get_id(), '_perfson_number' ) );
		$this->assertSame( array( 'WEB-2' ), Storage::stored_meta( $second->get_id(), '_perfson_label' ) );
		$this->assertSame( '2', Storage::stored_counter() );

		$paid_off = $this->pending_order();
		$this->move( $paid_off, 'processing' );
		$this->assertSame( array(), Storage::stored_meta( $paid_off->get_id(), '_perfson_number' ) );

		$this->plugin_on();

		$this->assertSame( 'WEB-1', wc_get_order( $first->get_id() )->get_order_number() );
		$this->assertSame( 'WEB-2', wc_get_order( $second->get_id() )->get_order_number() );

		$this->move( $paid_off, 'completed' );
		$this->assertSame( array(), Storage::stored_meta( $paid_off->get_id(), '_perfson_number' ) );
		$this->assertSame( '2', Storage::stored_counter() );

		$next = $this->pending_order();
		$this->move( $next, 'processing' );
		$this->assertSame( 'WEB-3', wc_get_order( $next->get_id() )->get_order_number() );
	}
}
