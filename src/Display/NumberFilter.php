<?php
/**
 * Shows the stored label wherever WooCommerce shows the order number (SPEC §9, F4).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Display;

use Performant\SequentialOrderNumbers\Assign\Assigner;

/**
 * Returns the stored label from `woocommerce_order_number`. Nothing else is overridden: ids and URLs stay.
 */
final class NumberFilter {

	/**
	 * Adds the filter. No query runs at boot.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_order_number', array( self::class, 'filter' ), 10, 2 );
	}

	/**
	 * The stored label, or the value WooCommerce gave when the order has none.
	 *
	 * The order's meta is loaded with the order, so this costs no query. It never formats from the current
	 * prefix: an existing order's label does not change.
	 *
	 * @param mixed $number The number WooCommerce would show.
	 * @param mixed $order  The order.
	 * @return mixed
	 */
	public static function filter( $number, $order = null ) {
		if ( ! $order instanceof \WC_Order ) {
			return $number;
		}
		$label = $order->get_meta( Assigner::LABEL_META );
		return is_string( $label ) && '' !== $label ? $label : $number;
	}
}
