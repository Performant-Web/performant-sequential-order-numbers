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
		foreach ( array( 'last_number', 'prefix', 'min_digits', 'keep_data', 'suffix', 'date_format', 'date_separator', 'increment', 'reset', 'reset_start', 'counter_period' ) as $name ) {
			delete_option( "perfson_$name" );
		}
		delete_option( 'timezone_string' );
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
		$this->assertSame( '1', $data['preview'] );
		unset( $data['preview'] );
		$this->assertSame(
			array(
				'prefix'           => '',
				'next_number'      => 1,
				'min_digits'       => 1,
				'suffix'           => '',
				'date_format'      => 'none',
				'date_separator'   => '',
				'increment'        => 1,
				'reset'            => 'none',
				'reset_start'      => 1,
				'keep_data'        => false,
				'last_number'      => 0,
				'highest_order_id' => null,
			),
			$data
		);
	}

	public function test_get_creates_no_v02_option() {
		$this->request( 'GET' );
		foreach ( array( 'suffix', 'date_format', 'date_separator', 'increment', 'reset', 'reset_start', 'counter_period' ) as $name ) {
			$this->assertFalse( get_option( "perfson_$name" ), "perfson_$name" );
		}
	}

	public function test_post_saves_the_v02_settings() {
		$body     = array(
			'suffix'         => '-W',
			'date_format'    => 'Ym',
			'date_separator' => '/',
			'increment'      => 5,
		);
		$response = $this->request( 'POST', $body );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		foreach ( $body as $name => $value ) {
			$this->assertSame( $value, $data[ $name ] );
		}
		$this->assertSame( $body['date_format'], $this->request( 'GET' )->get_data()['date_format'] );
		$this->assertSame( '-W', get_option( 'perfson_suffix' ) );
		$this->assertSame( 5, (int) get_option( 'perfson_increment' ) );
	}

	public function test_an_invalid_suffix_saves_nothing() {
		$response = $this->request(
			'POST',
			array(
				'prefix' => 'OK-',
				'suffix' => 'W<',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'The suffix can only use letters, digits, spaces and - _ / . #', $response->as_error()->get_error_message() );
		$this->assertSame( 'suffix', $response->as_error()->get_error_data()['field'] );
		$this->assertSame( '', get_option( 'perfson_prefix' ) );
		$this->assertFalse( get_option( 'perfson_suffix' ) );
	}

	public function test_customers_cannot_post_the_v02_fields() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$response = $this->request(
			'POST',
			array(
				'suffix'    => '-W',
				'increment' => 5,
			)
		);
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( get_option( 'perfson_suffix' ) );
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

	public function test_a_lower_next_number_is_refused_with_a_reset_on() {
		update_option( 'perfson_last_number', '1050', false );
		update_option( 'perfson_reset', 'monthly', false );
		$response = $this->request( 'POST', array( 'next_number' => 1040 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfson_next_number_too_low', $response->as_error()->get_error_code() );
		$this->assertSame( 1050, $this->counter() );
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
			'suffix'      => array( array( 'suffix' => 'W$' ), 'suffix' ),
			'date format' => array( array( 'date_format' => 'YYYY' ), 'date_format' ),
			'separator'   => array( array( 'date_separator' => '|' ), 'date_separator' ),
			'increment'   => array( array( 'increment' => 101 ), 'increment' ),
			'reset'       => array( array( 'reset' => 'weekly' ), 'reset' ),
			'start 0'     => array( array( 'reset_start' => 0 ), 'reset_start' ),
			'start 1.5'   => array( array( 'reset_start' => '1.5' ), 'reset_start' ),
			'start 16'    => array( array( 'reset_start' => '1000000000000000' ), 'reset_start' ),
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
		foreach ( array( 'prefix', 'min_digits', 'keep_data', 'suffix', 'date_format', 'date_separator', 'increment', 'reset', 'reset_start' ) as $name ) {
			wp_cache_delete( "perfson_$name", 'options' );
		}
		$before = $wpdb->num_queries;
		$this->request( 'GET' );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}

	private function with_step( int $last, int $increment ): void {
		update_option( 'perfson_last_number', (string) $last );
		update_option( 'perfson_increment', $increment );
	}

	public function test_step_get_returns_last_plus_increment() {
		$this->with_step( 1050, 10 );
		$this->assertSame( 1060, $this->request( 'GET' )->get_data()['next_number'] );
	}

	public function test_step_post_sets_the_counter_to_next_minus_step() {
		$this->with_step( 1050, 10 );
		$this->assertSame( 200, $this->request( 'POST', array( 'next_number' => 1070 ) )->get_status() );
		$this->assertSame( 1060, $this->counter() );
	}

	public function test_step_post_refuses_a_number_below_the_step() {
		$this->with_step( 1050, 10 );
		$response = $this->request( 'POST', array( 'next_number' => 1055 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( '1055 or a higher number is already counted. Enter 1060 or more.', $response->as_error()->get_error_message() );
		$this->assertSame( 1050, $this->counter() );
	}

	public function test_changing_the_increment_alone_leaves_the_counter() {
		$this->with_step( 1050, 10 );
		$data = $this->request( 'POST', array( 'increment' => 1 ) )->get_data();
		$this->assertSame( 1050, $this->counter() );
		$this->assertSame( 1051, $data['next_number'] );
	}

	public function test_new_increment_and_the_shown_next_number_is_no_change() {
		$this->with_step( 1050, 1 );
		$response = $this->request(
			'POST',
			array(
				'increment'   => 10,
				'next_number' => 1060,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1050, $this->counter() );
	}

	private function get_with( array $args ) {
		$request = new WP_REST_Request( 'GET', self::ROUTE );
		$request->set_query_params( $args );
		return rest_do_request( $request );
	}

	public function test_get_returns_the_preview_and_writes_nothing() {
		update_option( 'perfson_last_number', '6' );
		global $wpdb;
		$wpdb->queries = array();
		$data          = $this->request( 'GET' )->get_data();
		$writes        = array_filter( $wpdb->queries, static fn( $q ) => 1 === preg_match( '/^\s*(UPDATE|INSERT)/i', $q[0] ) );

		$this->assertSame( '7', $data['preview'] );
		$this->assertSame( '6', (string) get_option( 'perfson_last_number' ) );
		$this->assertSame( array(), array_values( $writes ) );
		$this->assertArrayNotHasKey( 'preview_unsaved', $data );
	}

	public function test_get_with_a_suffix_previews_it_and_saves_nothing() {
		$data = $this->get_with( array( 'suffix' => '-X' ) )->get_data();

		$this->assertStringEndsWith( '-X', $data['preview_unsaved'] );
		$this->assertSame( array(), (array) $data['preview_errors'] );
		$this->assertFalse( get_option( 'perfson_suffix' ) );
	}

	public function test_get_with_an_invalid_suffix_returns_the_error() {
		$response = $this->get_with( array( 'suffix' => 'W<' ) );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( $data['preview_unsaved'] );
		$this->assertSame( 'The suffix can only use letters, digits, spaces and - _ / . #', ( (array) $data['preview_errors'] )['suffix'] );
	}

	public function test_get_preview_is_forbidden_for_a_customer() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( 403, $this->get_with( array( 'suffix' => '-X' ) )->get_status() );
	}

	public function test_get_with_the_preview_stays_within_10_queries() {
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->get_with( array( 'suffix' => '-X' ) );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
	}

	public function test_a_json_float_start_is_refused() {
		$this->assertSame( 400, $this->request( 'POST', array( 'reset_start' => 1.5 ) )->get_status() );
		$this->assertFalse( get_option( 'perfson_reset_start' ) );
	}

	public function test_without_a_nonce_the_shop_manager_gets_403() {
		// What a cookie login without a nonce does: WordPress drops the user before the route runs.
		$GLOBALS['wp_rest_auth_cookie'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own global.
		unset( $_REQUEST['_wpnonce'] );
		rest_cookie_check_errors( null );
		unset( $GLOBALS['wp_rest_auth_cookie'] );

		$response = $this->request( 'POST', array( 'reset' => 'none' ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( get_option( 'perfson_reset' ) );
	}

	private function with_monthly_date(): void {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'perfson_date_format', 'Ym', false );
		update_option( 'perfson_date_separator', '-', false );
	}

	public function test_saving_monthly_writes_the_current_period() {
		$this->with_monthly_date();
		$this->assertSame( 200, $this->request( 'POST', array( 'reset' => 'monthly' ) )->get_status() );
		$this->assertSame( wp_date( 'Ym' ), get_option( 'perfson_counter_period' ) );
	}

	public function test_saving_the_same_reset_leaves_the_period() {
		$this->with_monthly_date();
		update_option( 'perfson_reset', 'monthly', false );
		update_option( 'perfson_counter_period', '202001', false );
		$this->request( 'POST', array( 'reset' => 'monthly' ) );
		$this->assertSame( '202001', get_option( 'perfson_counter_period' ) );
	}

	public function test_saving_the_start_alone_changes_neither_the_counter_nor_the_period() {
		$this->with_monthly_date();
		update_option( 'perfson_reset', 'monthly', false );
		update_option( 'perfson_counter_period', '202001', false );
		update_option( 'perfson_last_number', '1050' );

		$data = $this->request( 'POST', array( 'reset_start' => 100 ) )->get_data();

		$this->assertSame( 100, $data['reset_start'] );
		$this->assertSame( 100, (int) get_option( 'perfson_reset_start' ) );
		$this->assertSame( 1050, $this->counter() );
		$this->assertSame( '202001', get_option( 'perfson_counter_period' ) );
	}

	public function test_saving_none_leaves_the_period() {
		$this->with_monthly_date();
		update_option( 'perfson_reset', 'monthly', false );
		update_option( 'perfson_counter_period', '202001', false );
		$this->assertSame( 200, $this->request( 'POST', array( 'reset' => 'none' ) )->get_status() );
		$this->assertSame( 'none', get_option( 'perfson_reset' ) );
		$this->assertSame( '202001', get_option( 'perfson_counter_period' ) );
	}

	public function test_raising_the_next_number_with_a_reset_writes_this_period() {
		$this->with_monthly_date();
		update_option( 'perfson_reset', 'monthly', false );
		$last_month = wp_date( 'Ym', strtotime( 'first day of last month' ) );
		update_option( 'perfson_counter_period', $last_month, false );

		$this->assertSame( 200, $this->request( 'POST', array( 'next_number' => 500 ) )->get_status() );

		$this->assertSame( 499, $this->counter() );
		$this->assertSame( wp_date( 'Ym' ), get_option( 'perfson_counter_period' ) );
	}

	public function test_raising_the_next_number_without_a_reset_writes_no_period() {
		$this->request( 'POST', array( 'next_number' => 500 ) );
		$this->assertFalse( get_option( 'perfson_counter_period' ) );
	}
}
