<?php
/**
 * The settings screen on the large fixture: the 10-query and 300 ms budgets of SPEC §10.
 *
 * @group large
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\SettingsScreen;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Log\EventLog;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The fixture reads and deletes its own log rows with SQL.
/**
 * Times the screen's work on a large fixture. In the `large` group only, so the gate never times anything;
 * bin/check --full runs it once (SPEC §10).
 */
class SettingsScreenLargeTest extends WP_UnitTestCase {

	private const ROUTE       = '/performant-sequential-order-numbers/v1/settings';
	private const RUNS        = 5;
	private const MEDIAN_MS   = 300;
	private const QUERY_LIMIT = 10;
	// More than the status block's 500-order cap, so the cap is what the screen pays for.
	private const ORDERS   = 600;
	private const LOG_ROWS = 5000; // The event log's own row cap (EventLog::MAX_ROWS).

	/**
	 * Order ids made for the fixture, deleted after the class.
	 *
	 * @var int[]
	 */
	private static array $order_ids = array();

	/**
	 * The highest log row id before the fixture, so only the fixture's rows are deleted.
	 *
	 * @var int
	 */
	private static int $log_floor = 0;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		\WC_Install::create_roles();
		wp_roles()->for_site();
		update_option( 'perfson_reset', 'monthly', false );

		for ( $i = 0; $i < self::ORDERS; $i++ ) {
			self::$order_ids[] = Storage::create_order( 'processing' )->get_id();
		}

		global $wpdb;
		self::$log_floor = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE( MAX( id ), 0 ) FROM %i', Lifecycle::table_name() ) );
		$log             = new EventLog();
		for ( $i = 0; $i < self::LOG_ROWS; $i++ ) {
			$log->record( 'fixture', 'Large fixture row ' . $i );
		}
	}

	public static function tear_down_after_class() {
		global $wpdb;
		foreach ( self::$order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', Lifecycle::table_name(), self::$log_floor ) );
		delete_option( 'perfson_reset' );
		parent::tear_down_after_class();
	}

	public function set_up() {
		parent::set_up();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	/**
	 * The screen's work for one visit: the PHP page and the script's first read of the settings.
	 */
	private function visit(): void {
		ob_start();
		SettingsScreen::render();
		ob_end_clean();
		rest_do_request( new WP_REST_Request( 'GET', self::ROUTE ) );
	}

	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	public function test_the_screen_meets_the_budget_on_the_large_fixture() {
		$this->visit(); // Warm the caches: the budget is for a normal visit, not the first read.

		$millis  = array();
		$queries = array();
		for ( $run = 0; $run < self::RUNS; $run++ ) {
			$before = get_num_queries();
			$start  = microtime( true );
			$this->visit();
			$millis[]  = ( microtime( true ) - $start ) * 1000;
			$queries[] = get_num_queries() - $before;
		}

		$sorted = $millis;
		sort( $sorted );
		$median  = $sorted[ intdiv( self::RUNS, 2 ) ];
		$message = sprintf(
			'median %.0f ms (limit %d); runs in ms: %s; queries per run: %s',
			$median,
			self::MEDIAN_MS,
			implode( ', ', array_map( fn( $ms ) => sprintf( '%.0f', $ms ), $millis ) ),
			implode( ', ', $queries )
		);

		$this->assertLessThanOrEqual( self::QUERY_LIMIT, max( $queries ), $message );
		$this->assertLessThan( self::MEDIAN_MS, $median, $message );
	}
}
