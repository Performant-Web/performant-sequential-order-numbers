<?php
/**
 * Lets WooCommerce's "Track your order" form accept a label (SPEC §9, F5).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Search;

use Performant\SequentialOrderNumbers\Assign\Assigner;

/**
 * Turns a typed label into an order id. WooCommerce's own billing-email check still runs on the id returned.
 */
final class TrackingLookup {

	/**
	 * Adds the filter. It runs only when the tracking form is submitted.
	 */
	public static function init(): void {
		// Priority 1: WooCommerce's own wc_sanitize_order_id runs at 10 and strips the letters from a label.
		add_filter( 'woocommerce_shortcode_order_tracking_order_id', array( self::class, 'resolve' ), 1 );
	}

	/**
	 * The id of the order holding the typed label, or the received value when none does.
	 *
	 * @param mixed $order_id What WooCommerce received from the form.
	 * @return mixed
	 */
	public static function resolve( $order_id ) {
		if ( ! is_scalar( $order_id ) ) {
			return $order_id;
		}
		$typed = trim( (string) $order_id );
		if ( str_starts_with( $typed, '#' ) ) {
			$typed = trim( substr( $typed, 1 ) );
		}
		if ( '' === $typed ) {
			return $order_id;
		}

		// If a prefix change left two orders with one label, the highest id wins.
		$ids = wc_get_orders(
			array(
				'type'       => 'shop_order',
				'limit'      => 1,
				'return'     => 'ids',
				'meta_key'   => Assigner::LABEL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup, on form submit only.
				'meta_value' => $typed, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'    => 'ID',
				'order'      => 'DESC',
			)
		);
		return empty( $ids ) ? $order_id : (int) $ids[0];
	}
}
