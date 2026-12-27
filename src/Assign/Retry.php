<?php
/**
 * Tries again when the counter was busy or saving failed (SPEC F7).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Assign;

use Performant\SequentialOrderNumbers\Log\EventLog;

/**
 * Schedules one Action Scheduler action per order and runs it a minute later, up to 5 times.
 */
final class Retry {

	const HOOK         = 'perfson_retry_number';
	const GROUP        = 'perfson';
	const MAX_ATTEMPTS = 5;

	/**
	 * Adds the hook. Nothing else happens at boot.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ), 10, 2 );
	}

	/**
	 * The first numbering of an order did not work; log it and schedule attempt 1.
	 *
	 * @param \WC_Order $order  The order.
	 * @param string    $result busy or failed.
	 */
	public static function schedule_first( \WC_Order $order, string $result ): void {
		$id = $order->get_id();
		if ( self::has_pending( $id ) ) {
			return;
		}
		$scheduled = self::schedule( $id, 1 );
		$busy      = Assigner::BUSY === $result;
		if ( $scheduled ) {
			/* translators: %d: order id */
			$text = $busy ? __( 'Order %d was not numbered: the counter was busy; trying again in 1 minute.', 'performant-sequential-order-numbers' )
				/* translators: %d: order id */
				: __( 'Order %d was not numbered: saving the number failed; trying again in 1 minute.', 'performant-sequential-order-numbers' );
		} else {
			/* translators: %d: order id */
			$text = $busy ? __( 'Order %d was not numbered: the counter was busy; no retry could be scheduled.', 'performant-sequential-order-numbers' )
				/* translators: %d: order id */
				: __( 'Order %d was not numbered: saving the number failed; no retry could be scheduled.', 'performant-sequential-order-numbers' );
		}
		( new EventLog() )->record( $busy ? 'busy' : 'failed', sprintf( $text, $id ), $id );
	}

	/**
	 * The counter plus the increment is longer than 15 digits: log it. No retry (F13).
	 *
	 * @param int $order_id The order id.
	 */
	public static function log_too_long( int $order_id ): void {
		/* translators: %d: order id */
		$text = __( 'Order %d was not numbered: the next number is too long.', 'performant-sequential-order-numbers' );
		( new EventLog() )->record( 'too_long', sprintf( $text, $order_id ), $order_id );
	}

	/**
	 * The action's callback: number the order unless that is no longer needed.
	 *
	 * @param int $order_id The order id.
	 * @param int $attempt  Which try this is, from 1.
	 */
	public static function run( $order_id, $attempt = 1 ): void {
		$orders = wc_get_orders(
			array(
				'include' => array( (int) $order_id ),
				'limit'   => 1,
				'type'    => 'shop_order',
			)
		);
		$order  = reset( $orders );
		if ( ! $order instanceof \WC_Order || '' !== (string) $order->get_meta( Assigner::NUMBER_META ) ) {
			return;
		}
		if ( ! in_array( $order->get_status(), Triggers::NUMBERING_STATUSES, true ) || ! Eligibility::allows( $order ) ) {
			return;
		}
		$result = ( new Assigner() )->assign( $order );
		if ( Assigner::TOO_LONG === $result ) {
			self::log_too_long( (int) $order_id );
			return;
		}
		if ( Assigner::BUSY !== $result && Assigner::FAILED !== $result ) {
			return;
		}
		$attempt = (int) $attempt;
		if ( $attempt < self::MAX_ATTEMPTS ) {
			self::schedule( (int) $order_id, $attempt + 1 );
			return;
		}
		( new EventLog() )->record(
			'gave_up',
			/* translators: %d: order id */
			sprintf( __( 'Order %d was not numbered after 5 tries. It is listed on the Order Numbers screen.', 'performant-sequential-order-numbers' ), (int) $order_id ),
			(int) $order_id
		);
	}

	/**
	 * Schedules one attempt a minute from now.
	 *
	 * @param int $order_id The order id.
	 * @param int $attempt  The attempt number.
	 * @return bool False when Action Scheduler is not there.
	 */
	private static function schedule( int $order_id, int $attempt ): bool {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return false;
		}
		as_schedule_single_action( time() + MINUTE_IN_SECONDS, self::HOOK, array( 'order_id' => $order_id, 'attempt' => $attempt ), self::GROUP ); // phpcs:ignore Universal.Arrays.MultipleArraysInline,WordPress.Arrays.ArrayDeclarationSpacing
		return true;
	}

	/**
	 * Whether this order already has a retry waiting, whatever its attempt number.
	 *
	 * @param int $order_id The order id.
	 * @return bool
	 */
	private static function has_pending( int $order_id ): bool {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}
		for ( $attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++ ) {
			if ( as_has_scheduled_action( self::HOOK, array( 'order_id' => $order_id, 'attempt' => $attempt ), self::GROUP ) ) { // phpcs:ignore Universal.Arrays.MultipleArraysInline,WordPress.Arrays.ArrayDeclarationSpacing
				return true;
			}
		}
		return false;
	}
}
