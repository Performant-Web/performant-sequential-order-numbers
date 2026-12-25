<?php
/**
 * Decides whether an order may get a number (SPEC §9, Must never 3 and 4).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Assign;

/**
 * Answers "may this order get a number?" from the order object alone. Status is not checked here.
 */
final class Eligibility {

	/**
	 * True when the order is a shop order with no number, not a renewal, and the filter does not reject it.
	 *
	 * @param \WC_Abstract_Order $order The order to check.
	 * @return bool
	 */
	public static function allows( \WC_Abstract_Order $order ): bool {
		$default = self::is_plain_shop_order( $order );
		// Called even when $default is false, so a site sees every order; the filter can still only say no.
		$allowed = (bool) apply_filters( 'perfson_should_number_order', $default, $order );

		return $default && $allowed;
	}

	/**
	 * A shop order (not a refund), with no number yet, that is not a renewal.
	 *
	 * @param \WC_Abstract_Order $order The order to check.
	 * @return bool
	 */
	private static function is_plain_shop_order( \WC_Abstract_Order $order ): bool {
		return 'shop_order' === $order->get_type()
			&& '' === (string) $order->get_meta( '_perfson_number' )
			&& ! self::is_renewal( $order );
	}

	/**
	 * Uses WooCommerce Subscriptions' own check when it is loaded; its meta marks renewals otherwise.
	 *
	 * @param \WC_Abstract_Order $order The order to check.
	 * @return bool
	 */
	private static function is_renewal( \WC_Abstract_Order $order ): bool {
		if ( function_exists( 'wcs_order_contains_renewal' ) ) {
			return (bool) wcs_order_contains_renewal( $order );
		}
		return '' !== (string) $order->get_meta( '_subscription_renewal' );
	}
}
