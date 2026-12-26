<?php
/**
 * What WooCommerce's REST orders search returns for an order label (SPEC §15, 3). Pins the observed result.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests call WooCommerce's and WordPress's own hooks and globals.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Search\AdminSearch;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Covers GET /wc/v3/orders?search=<label> on HPOS and on legacy storage.
 */
class RestOrdersSearchTest extends WP_UnitTestCase {

	/**
	 * Orders made by the test.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Users made by the test.
	 *
	 * @var int[]
	 */
	private $user_ids = array();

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
	 * Deletes the orders and users, removes the filters and restores storage.
	 */
	public function tear_down() {
		wp_set_current_user( 0 );
		$this->remove_search_filters();
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->user_ids as $id ) {
			wp_delete_user( $id );
		}
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order with a label set directly in its meta.
	 *
	 * @param string $label The label.
	 * @return int The order id.
	 */
	private function make_order( string $label ): int {
		$order = Storage::create_order( 'pending' );
		$order->update_meta_data( Assigner::LABEL_META, $label );
		$order->save();
		$this->order_ids[] = $order->get_id();
		return $order->get_id();
	}

	/**
	 * Makes a user with a role and sets it as the current user.
	 *
	 * @param string $role The role.
	 * @return int The user id.
	 */
	private function sign_in( string $role ): int {
		if ( 'administrator' === $role ) {
			$this->grant_order_caps_to_administrator();
		}
		$id               = self::factory()->user->create( array( 'role' => $role ) );
		$this->user_ids[] = $id;
		wp_set_current_user( $id );
		return $id;
	}

	/**
	 * Gives the administrator role the order capabilities WooCommerce registers for shop_order. The test
	 * install does not leave them on the role, so a store administrator's access is set up here.
	 */
	private function grant_order_caps_to_administrator(): void {
		$role      = get_role( 'administrator' );
		$post_type = get_post_type_object( 'shop_order' );
		if ( ! $role || ! $post_type ) {
			return;
		}
		foreach ( (array) $post_type->cap as $cap ) {
			$role->add_cap( $cap );
		}
	}

	/**
	 * Runs GET /wc/v3/orders with a search term, as the current user.
	 *
	 * @param string $term The search term.
	 * @return WP_REST_Response
	 */
	private function orders_search( string $term ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/wc/v3/orders' );
		$request->set_param( 'search', $term );
		$request->set_param( 'per_page', 100 );
		return rest_do_request( $request );
	}

	/**
	 * The order ids in a successful response, sorted. Empty for an error response.
	 *
	 * @param WP_REST_Response $response The response.
	 * @return int[]
	 */
	private function ids_in( WP_REST_Response $response ): array {
		if ( 200 !== $response->get_status() ) {
			return array();
		}
		$ids = array_map( static fn( $order ) => (int) $order['id'], $response->get_data() );
		sort( $ids );
		return $ids;
	}

	/**
	 * Adds AdminSearch's two keys to WooCommerce's search, as the plugin does in the admin.
	 */
	private function add_search_filters(): void {
		add_filter( 'woocommerce_shop_order_search_fields', array( AdminSearch::class, 'add_key' ) );
		add_filter( 'woocommerce_order_table_search_query_meta_keys', array( AdminSearch::class, 'add_key' ) );
	}

	/**
	 * Removes AdminSearch's two keys.
	 */
	private function remove_search_filters(): void {
		remove_filter( 'woocommerce_shop_order_search_fields', array( AdminSearch::class, 'add_key' ) );
		remove_filter( 'woocommerce_order_table_search_query_meta_keys', array( AdminSearch::class, 'add_key' ) );
	}

	/**
	 * With the plugin as it is on a REST request, the admin's search for a label finds nothing, and the
	 * search still works by WooCommerce id (the control).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_admin_search_for_label_as_observed( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->sign_in( 'administrator' );
		$this->make_order( 'WEB-1041' );
		$wanted = $this->make_order( 'WEB-1042' );

		$this->assertFalse( has_filter( 'woocommerce_shop_order_search_fields', array( AdminSearch::class, 'add_key' ) ), 'AdminSearch is attached on a REST request.' );
		$this->assertFalse( has_filter( 'woocommerce_order_table_search_query_meta_keys', array( AdminSearch::class, 'add_key' ) ), 'AdminSearch is attached on a REST request.' );

		$by_id = $this->orders_search( (string) $wanted );
		$this->assertSame( 200, $by_id->get_status() );
		$this->assertContains( $wanted, $this->ids_in( $by_id ), 'Control: the search should find the order by its WooCommerce id.' );

		$response = $this->orders_search( 'WEB-1042' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->ids_in( $response ), 'Observed: the search finds no order by label.' );
	}

	/**
	 * With AdminSearch's keys present, the same search finds the labelled order on both storages.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_label_search_with_search_keys_as_observed( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->sign_in( 'administrator' );
		$this->make_order( 'WEB-1041' );
		$wanted = $this->make_order( 'WEB-1042' );

		$this->add_search_filters();
		$response = $this->orders_search( 'WEB-1042' );
		$this->remove_search_filters();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( $wanted ), $this->ids_in( $response ), 'Observed: with the keys, the label finds its order.' );
	}

	/**
	 * A customer is refused the same way with AdminSearch's keys present as without them.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_customer_is_refused_the_same_with_and_without_filters( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->sign_in( 'customer' );
		$this->make_order( 'WEB-1042' );

		$this->add_search_filters();
		$with = $this->orders_search( 'WEB-1042' )->get_status();
		$this->remove_search_filters();
		$without = $this->orders_search( 'WEB-1042' )->get_status();

		$this->assertContains( $with, array( 401, 403 ) );
		$this->assertSame( $without, $with );
	}
}
