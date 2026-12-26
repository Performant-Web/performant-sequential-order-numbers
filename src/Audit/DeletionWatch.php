<?php
/**
 * Logs the permanent deletion of a numbered order (SPEC F8).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Audit;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Log\EventLog;

/**
 * Writes one log line when a numbered order is permanently deleted, so the hole it leaves can be
 * explained (F3). Never touches the counter: the number is not reused (Must never 2).
 */
final class DeletionWatch {

	/**
	 * Ids already logged in this request, so one deletion writes one line.
	 *
	 * @var array<int, true>
	 */
	private static array $logged = array();

	/**
	 * Hook the deletion. WooCommerce 11.4 fires this from both the HPOS and the legacy data store,
	 * only on a permanent delete, not on trash.
	 */
	public static function init(): void {
		add_action( 'woocommerce_before_delete_order', array( self::class, 'on_delete' ), 10, 2 );
	}

	/**
	 * The action's callback.
	 *
	 * @param int|mixed   $order_id The order id.
	 * @param object|null $order    The order about to be deleted.
	 */
	public static function on_delete( $order_id, $order = null ): void {
		$order_id = (int) $order_id;
		// A refund is a WC_Order_Refund, not a WC_Order, and never holds a number.
		if ( ! $order instanceof \WC_Order || isset( self::$logged[ $order_id ] ) ) {
			return;
		}
		if ( '' === (string) $order->get_meta( Assigner::NUMBER_META ) ) {
			return;
		}
		self::$logged[ $order_id ] = true;
		$label                     = (string) $order->get_meta( Assigner::LABEL_META );
		( new EventLog() )->record(
			'deleted',
			/* translators: %s: the order's number as shown, e.g. WEB-1042 */
			sprintf( __( 'Number %s was held by an order that was permanently deleted', 'performant-sequential-order-numbers' ), $label ),
			$order_id,
			$label,
			get_current_user_id()
		);
	}
}
