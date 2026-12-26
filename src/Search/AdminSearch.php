<?php
/**
 * Lets the orders-list search find an order by its label (SPEC §9, F5).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Search;

use Performant\SequentialOrderNumbers\Assign\Assigner;

/**
 * Adds the label's meta key to the keys WooCommerce's own search reads. No query of our own runs.
 */
final class AdminSearch {

	/**
	 * Adds the filters. Only in the admin, so the front end loads nothing.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		// Legacy (posts) storage.
		add_filter( 'woocommerce_shop_order_search_fields', array( self::class, 'add_key' ) );
		// HPOS: read in the "All" and "Customers" search modes.
		add_filter( 'woocommerce_order_table_search_query_meta_keys', array( self::class, 'add_key' ) );
	}

	/**
	 * Adds the label key to a list of searched meta keys.
	 *
	 * @param mixed $keys The keys WooCommerce searches.
	 * @return mixed
	 */
	public static function add_key( $keys ) {
		if ( ! is_array( $keys ) ) {
			return $keys;
		}
		$keys[] = Assigner::LABEL_META;
		return array_values( array_unique( $keys ) );
	}
}
