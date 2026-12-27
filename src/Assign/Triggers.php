<?php
/**
 * Numbers an order when it first reaches Processing or Completed (SPEC §9, "Which orders and when").
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Assign;

/**
 * Listens to new orders and status changes and calls Eligibility, then the Assigner, once per order.
 *
 * It uses `woocommerce_order_status_{to}` and not `woocommerce_order_status_changed`: WooCommerce runs the
 * first before it queues its emails and the second after, so the emails would show its own number (F4).
 */
final class Triggers {

	const NUMBERING_STATUSES = array( 'processing', 'completed' );

	/**
	 * Order ids already handled in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $handled = array();

	/**
	 * Adds the hooks. No query runs until one of them fires.
	 */
	public static function init(): void {
		add_action( 'woocommerce_new_order', array( self::class, 'on_new_order' ), 1, 2 );
		add_action( 'woocommerce_order_status_processing', array( self::class, 'on_status' ), 1, 3 );
		add_action( 'woocommerce_order_status_completed', array( self::class, 'on_status' ), 1, 3 );
	}

	/**
	 * Forgets the orders handled so far (a request is one run of PHP; tests make many).
	 */
	public static function forget(): void {
		self::$handled = array();
	}

	/**
	 * An order was created; number it when it was created in a numbering status.
	 *
	 * @param int                     $order_id The order id.
	 * @param \WC_Abstract_Order|null $order    The order.
	 */
	public static function on_new_order( $order_id, $order = null ): void {
		if ( $order instanceof \WC_Abstract_Order && in_array( $order->get_status(), self::NUMBERING_STATUSES, true ) ) {
			self::handle( $order );
		}
	}

	/**
	 * An order entered Processing or Completed; number it unless it came from the other one.
	 *
	 * @param int                     $order_id   The order id.
	 * @param \WC_Abstract_Order|null $order      The order.
	 * @param array<string, mixed>    $transition The status transition, with `from`.
	 */
	public static function on_status( $order_id, $order = null, $transition = array() ): void {
		$from = isset( $transition['from'] ) ? (string) $transition['from'] : '';
		if ( in_array( $from, self::NUMBERING_STATUSES, true ) ) {
			return;
		}
		if ( $order instanceof \WC_Abstract_Order ) {
			self::handle( $order );
		}
	}

	/**
	 * Eligibility, then one call to the Assigner. busy and failed go to Retry (F7).
	 *
	 * @param \WC_Abstract_Order $order The order.
	 */
	private static function handle( \WC_Abstract_Order $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$id = $order->get_id();
		if ( isset( self::$handled[ $id ] ) || ! Eligibility::allows( $order ) ) {
			return;
		}
		self::$handled[ $id ] = true;
		$result               = ( new Assigner() )->assign( $order );
		if ( Assigner::BUSY === $result || Assigner::FAILED === $result ) {
			Retry::schedule_first( $order, $result );
		} elseif ( Assigner::TOO_LONG === $result ) {
			Retry::log_too_long( $id );
		}
	}
}
