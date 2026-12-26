<?php
/**
 * Tests for the settings REST routes.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\Status;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest\Routes.
 */
class RoutesTest extends WP_UnitTestCase {

	private const ROUTE = '/performant-sequential-order-numbers/v1/settings';

	public function set_up() {
		parent::set_up();
		$defaults = array(
			'last_number' => '0',
			'prefix'      => '',
			'min_digits'  => '1',
			'keep_data'   => '0',
		);
		foreach ( $defaults as $name => $value ) {
			delete_option( "perfson_$name" );
			add_option( "perfson_$name", $value, '', 'no' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	public function tear_down() {
		Storage::restore();
		foreach ( array( 'last_number', 'prefix', 'min_digits', 'keep_data' ) as $name ) {
			delete_option( "perfson_$name" );
		}
		parent::tear_down();
	}

	private function request( string $method, array $body = array() ) {
		$request = new WP_REST_Request( $method, self::ROUTE );
		if ( $body ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $body ) );
		}
		return rest_do_request( $request );
	}

	private function counter(): int {
		return (int) Storage::stored_counter();
	}

	public function test_get_on_a_new_site() {
		$response = $this->request( 'GET' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( ( new Status() )->read(), $data['status'] );
		unset( $data['status'] );
		$this->assertSame(
			array(
				'prefix'           => '',
				'next_number'      => 1,
				'min_digits'       => 1,
				'keep_data'        => false,
				'last_number'      => 0,
				'highest_order_id' => null,
			),
			$data
		);
	}

	public function test_post_returns_the_status_with_the_new_next_number() {
		$data = $this->request( 'POST', array( 'next_number' => 1001 ) )->get_data();
		$this->assertSame( 1001, $data['status']['next_number'] );
		$this->assertSame( ( new Status() )->read(), $data['status'] );
	}

	/**
	 * Highest order id on HPOS and on legacy storage.
	 *
	 * @dataProvider storages
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_highest_order_id( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->assertNull( $this->request( 'GET' )->get_data()['highest_order_id'] );
		$ids = array();
		foreach ( array( 'pending', 'completed', 'trash' ) as $status ) {
			$ids[] = Storage::create_order( $status )->get_id();
		}
		$this->assertSame( max( $ids ), $this->request( 'GET' )->get_data()['highest_order_id'] );
	}

	public function storages(): array {
		return array(
			'hpos'   => array( true ),
			'legacy' => array( false ),
		);
	}

	public function test_post_sets_the_counter_and_saves_the_fields() {
		$response = $this->request(
			'POST',
			array(
				'prefix'      => 'WEB-',
				'next_number' => 1001,
				'min_digits'  => 1,
				'keep_data'   => true,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1000, $this->counter() );
		$data = $this->request( 'GET' )->get_data();
		$this->assertSame( 1001, $data['next_number'] );
		$this->assertSame( 'WEB-', $data['prefix'] );
		$this->assertTrue( $data['keep_data'] );
	}

	public function test_a_too_low_next_number_saves_nothing() {
		update_option( 'perfson_last_number', '1050', false );
		$response = $this->request(
			'POST',
			array(
				'next_number' => 1040,
				'prefix'      => 'NEW-',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$data = $response->as_error()->get_error_data();
		$this->assertSame( 'perfson_next_number_too_low', $response->as_error()->get_error_code() );
		$this->assertSame( '1040 or a higher number was already given. Enter 1051 or more.', $response->as_error()->get_error_message() );
		$this->assertSame( 'next_number', $data['field'] );
		$this->assertSame( 1050, $this->counter() );
		$this->assertSame( '', get_option( 'perfson_prefix' ) );
	}

	public function test_next_number_raises_only() {
		update_option( 'perfson_last_number', '1050', false );
		$this->assertSame( 200, $this->request( 'POST', array( 'next_number' => 1051 ) )->get_status() );
		$this->assertSame( 1050, $this->counter() );
		$this->assertSame( 200, $this->request( 'POST', array( 'next_number' => '2000' ) )->get_status() );
		$this->assertSame( 1999, $this->counter() );
	}

	/**
	 * Each invalid field is refused with its name.
	 *
	 * @dataProvider invalid_bodies
	 * @param array  $body  The request body.
	 * @param string $field The field named in the error.
	 */
	public function test_invalid_fields_are_refused_and_nothing_is_saved( array $body, string $field ) {
		$response = $this->request( 'POST', $body + array( 'keep_data' => true ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $field, $response->as_error()->get_error_data()['field'] );
		$this->assertSame( 0, $this->counter() );
		$this->assertFalse( (bool) get_option( 'perfson_keep_data' ) );
	}

	public function invalid_bodies(): array {
		return array(
			'prefix'      => array( array( 'prefix' => 'A<b>' ), 'prefix' ),
			'min digits'  => array( array( 'min_digits' => 13 ), 'min_digits' ),
			'next number' => array( array( 'next_number' => 0 ), 'next_number' ),
		);
	}

	public function test_customers_and_visitors_get_403() {
		$users = array( self::factory()->user->create( array( 'role' => 'customer' ) ), 0 );
		foreach ( $users as $user ) {
			wp_set_current_user( $user );
			foreach ( array( 'GET', 'POST' ) as $method ) {
				$response = $this->request( $method, array( 'prefix' => 'X-' ) );
				$this->assertSame( 403, $response->get_status() );
				$this->assertSame( 'perfson_forbidden', $response->as_error()->get_error_code() );
			}
		}
		$this->assertSame( '', get_option( 'perfson_prefix' ) );
	}

	public function test_get_runs_at_most_ten_queries() {
		global $wpdb;
		// Warm what WordPress and WooCommerce load for every request; then make our own options cold.
		$this->request( 'GET' );
		foreach ( array( 'prefix', 'min_digits', 'keep_data' ) as $name ) {
			wp_cache_delete( "perfson_$name", 'options' );
		}
		$before = $wpdb->num_queries;
		$this->request( 'GET' );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}
}
