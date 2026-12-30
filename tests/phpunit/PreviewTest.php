<?php
/**
 * The preview of the next label (SPEC F14, §12 preview).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Format\Preview;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Format\Preview.
 */
class PreviewTest extends WP_UnitTestCase {

	private const SETTINGS = array(
		'prefix'         => 'WEB-',
		'suffix'         => '-W',
		'min_digits'     => 4,
		'date_format'    => 'Ym',
		'date_separator' => '-',
		'increment'      => 1,
	);

	/**
	 * Noon on 2026-12-26 in the site timezone.
	 *
	 * @return int
	 */
	private function now(): int {
		return ( new \DateTimeImmutable( '2026-12-26 12:00:00', wp_timezone() ) )->getTimestamp();
	}

	public function test_the_label_for_a_counter_of_6() {
		$this->assertSame( 'WEB-202612-0007-W', Preview::label( self::SETTINGS, 6, $this->now() ) );
	}

	public function test_the_increment_is_added() {
		$settings = array_merge( self::SETTINGS, array( 'increment' => 10 ) );
		$this->assertSame( 'WEB-202612-1060-W', Preview::label( $settings, 1050, $this->now() ) );
	}

	public function test_a_given_next_number_wins() {
		$settings = array_merge( self::SETTINGS, array( 'next_number' => 2000 ) );
		$this->assertSame( 'WEB-202612-2000-W', Preview::label( $settings, 6, $this->now() ) );
	}

	public function test_a_counter_at_the_limit_gives_null() {
		$this->assertNull( Preview::label( self::SETTINGS, Counter::MAX, $this->now() ) );
	}

	public function test_defaults_give_the_v01_label() {
		$settings = array(
			'prefix'         => 'A-',
			'suffix'         => '',
			'min_digits'     => 3,
			'date_format'    => 'none',
			'date_separator' => '',
			'increment'      => 1,
		);
		$this->assertSame( 'A-008', Preview::label( $settings, 7, $this->now() ) );
	}

	public function test_it_equals_the_label_the_assigner_stores() {
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '6', '', 'no' );
		foreach ( self::SETTINGS as $name => $value ) {
			update_option( "perfson_$name", $value );
		}
		$now      = $this->now();
		$expected = Preview::label( self::SETTINGS, 6, $now );
		Storage::use_hpos( false );
		$order = Storage::create_order( 'processing' );

		( new Assigner( null, null, static fn(): int => $now ) )->assign( $order );
		$stored = Storage::stored_meta( $order->get_id(), '_perfson_label' );

		$order->delete( true );
		delete_option( 'perfson_last_number' );
		foreach ( array_keys( self::SETTINGS ) as $name ) {
			delete_option( "perfson_$name" );
		}
		Storage::restore();
		$this->assertSame( array( $expected ), $stored );
	}

	private function reset_settings(): array {
		$extra = array(
			'suffix'         => '',
			'date_format'    => 'Ym',
			'date_separator' => '-',
			'reset'          => 'monthly',
			'reset_start'    => 1,
			'period'         => '202612',
		);
		return array_merge( self::SETTINGS, $extra );
	}

	public function test_a_new_period_previews_the_start_number() {
		$jan = ( new \DateTimeImmutable( '2027-01-05 12:00:00', wp_timezone() ) )->getTimestamp();
		$this->assertSame( 'WEB-202701-0001', Preview::label( $this->reset_settings(), 1050, $jan ) );
		$this->assertSame( 'WEB-202612-1051', Preview::label( $this->reset_settings(), 1050, $this->now() ) );
	}

	/**
	 * Reads an option straight from the table, so a write that skips the cache is still seen.
	 *
	 * @param string $name The option name.
	 * @return string|null
	 */
	private function raw_option( string $name ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_the_reset_preview_equals_the_assigner_and_writes_nothing() {
		update_option( 'perfson_counter_period', '202612', false );
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '1050', '', 'no' );
		$settings = $this->reset_settings();
		foreach ( array( 'prefix', 'min_digits', 'date_format', 'date_separator', 'reset', 'reset_start' ) as $name ) {
			update_option( "perfson_$name", $settings[ $name ] );
		}
		update_option( 'perfson_suffix', '' );
		Storage::use_hpos( false );
		$jan = ( new \DateTimeImmutable( '2027-01-05 12:00:00', wp_timezone() ) )->getTimestamp();
		foreach ( array( $jan, $this->now() ) as $at ) {
			$before = array( $this->raw_option( 'perfson_last_number' ), $this->raw_option( 'perfson_counter_period' ) );
			$this->assertSame( array( '1050', '202612' ), $before, 'The seeded counter and period.' );
			$expected = Preview::label( $settings, (int) $before[0], $at );
			$this->assertSame(
				$before,
				array( $this->raw_option( 'perfson_last_number' ), $this->raw_option( 'perfson_counter_period' ) ),
				'The preview wrote the counter or the period.'
			);
			$order = Storage::create_order( 'processing' );
			( new Assigner( null, null, static fn(): int => $at ) )->assign( $order );
			$this->assertSame( array( $expected ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
			$order->delete( true );
			// Reset the state for the second timestamp.
			update_option( 'perfson_last_number', '1050' );
			update_option( 'perfson_counter_period', '202612', false );
		}
	}

	public function test_an_earlier_clock_uses_the_stored_period_date() {
		// Stored period 2027-01 is later than the clock (Dec 2026): the Assigner's rule gives the 0002 of January.
		$settings = array_merge( $this->reset_settings(), array( 'period' => '202701' ) );
		$this->assertSame( 'WEB-202701-0002', Preview::label( $settings, 1, $this->now() ) );
	}

	public function test_a_typed_next_number_with_a_reset_uses_the_clock_date() {
		// A typed number wins over the reset, and its date text comes from the clock (the issue's Decisions).
		$jan      = ( new \DateTimeImmutable( '2027-01-05 12:00:00', wp_timezone() ) )->getTimestamp();
		$settings = array_merge( $this->reset_settings(), array( 'next_number' => 2000 ) );
		$this->assertSame( 'WEB-202701-2000', Preview::label( $settings, 1050, $jan ) );
	}

	public function test_the_settings_read_stays_in_the_query_budget() {
		global $wpdb;
		update_option( 'perfson_reset', 'monthly', false );
		update_option( 'perfson_reset_start', 1, false );
		update_option( 'perfson_counter_period', '202612', false );
		\WC_Install::create_roles();
		wp_roles()->for_site();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		// Warm what WordPress and WooCommerce load for every request (the user, the site admins), then make our own options cold,
		// as RoutesTest does. The count is then a cold read of our options and a warm read of theirs.
		rest_do_request( new WP_REST_Request( 'GET', '/performant-sequential-order-numbers/v1/settings' ) );
		foreach ( array( 'prefix', 'min_digits', 'keep_data', 'suffix', 'date_format', 'date_separator', 'increment', 'reset', 'reset_start', 'counter_period' ) as $name ) {
			wp_cache_delete( "perfson_$name", 'options' );
		}
		$log    = array();
		$record = static function ( $query ) use ( &$log ) {
			$log[] = $query;
			return $query;
		};
		add_filter( 'query', $record );
		$before   = $wpdb->num_queries;
		$response = rest_do_request( new WP_REST_Request( 'GET', '/performant-sequential-order-numbers/v1/settings' ) );
		$used     = $wpdb->num_queries - $before;
		remove_filter( 'query', $record );
		$sql = implode( "\n", $log );
		$this->assertSame( 200, $response->get_status() );
		$this->assertLessThanOrEqual( 10, $used, "The settings GET made $used queries:\n$sql" );
	}

	/**
	 * Removes the options and the user the tests above set. It runs after a failed assertion too, so one
	 * failure cannot leave an option behind for the next test.
	 */
	public function tear_down() {
		foreach ( array( 'last_number', 'counter_period', 'prefix', 'min_digits', 'date_format', 'date_separator', 'reset', 'reset_start', 'suffix' ) as $name ) {
			delete_option( "perfson_$name" );
		}
		Storage::restore();
		wp_set_current_user( 0 );
		parent::tear_down();
	}
}
