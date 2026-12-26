<?php
/**
 * Search\AdminSearch: the orders-list search finds orders by label (SPEC §9, §12 search).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests call WooCommerce's and WordPress's own hooks and globals.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Search\AdminSearch;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers AdminSearch on HPOS and on legacy storage.
 */
class AdminSearchTest extends WP_UnitTestCase {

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
	 * Deletes the orders and restores storage.
	 */
	public function tear_down() {
		remove_filter( 'woocommerce_shop_order_search_fields', array( AdminSearch::class, 'add_key' ) );
		remove_filter( 'woocommerce_order_table_search_query_meta_keys', array( AdminSearch::class, 'add_key' ) );
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order, with a label set directly when given.
	 *
	 * @param string $label The label, or '' for none.
	 * @return int The order id.
	 */
	private function make_order( string $label ): int {
		$order = Storage::create_order( 'pending' );
		if ( '' !== $label ) {
			$order->update_meta_data( Assigner::LABEL_META, $label );
			$order->save();
		}
		$this->order_ids[] = $order->get_id();
		return $order->get_id();
	}

	/**
	 * Ids found by the orders-list search for a term.
	 *
	 * @param bool   $hpos True for HPOS storage.
	 * @param string $term The search term.
	 * @return int[]
	 */
	private function search( bool $hpos, string $term ): array {
		$ids = $hpos
			? wc_get_orders(
				array(
					's'      => $term,
					'limit'  => -1,
					'return' => 'ids',
				)
			)
			: ( new \WC_Order_Data_Store_CPT() )->search_orders( $term );
		$ids = array_map( 'intval', $ids );
		sort( $ids );
		return $ids;
	}

	/**
	 * The four searches the issue names.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_search_by_label( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$a     = $this->make_order( 'WEB-1041' );
		$b     = $this->make_order( 'WEB-1042' );
		$plain = $this->make_order( '' );
		set_current_screen( 'edit-shop_order' );
		AdminSearch::init();

		$this->assertSame( array( $b ), $this->search( $hpos, 'WEB-1042' ) );
		// A bare number also matches an order whose WooCommerce id is that number, so only check ours.
		$partial = $this->search( $hpos, '1042' );
		$this->assertContains( $b, $partial );
		$this->assertNotContains( $a, $partial );
		$this->assertSame( array( $plain ), $this->search( $hpos, (string) $plain ) );

		remove_filter( 'woocommerce_shop_order_search_fields', array( AdminSearch::class, 'add_key' ) );
		remove_filter( 'woocommerce_order_table_search_query_meta_keys', array( AdminSearch::class, 'add_key' ) );
		$without = $this->search( $hpos, 'WEB-9999' );
		AdminSearch::init();
		$this->assertSame( $without, $this->search( $hpos, 'WEB-9999' ) );
		$this->assertNotContains( $a, $this->search( $hpos, 'WEB-1042' ) );
	}

	/**
	 * The key is added once and other values pass through.
	 */
	public function test_add_key_is_idempotent() {
		$this->assertSame( array( 'x', Assigner::LABEL_META ), AdminSearch::add_key( array( 'x', Assigner::LABEL_META ) ) );
		$this->assertSame( 'y', AdminSearch::add_key( 'y' ) );
	}
}
