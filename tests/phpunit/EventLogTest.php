<?php
/**
 * The event log: write, read, nightly clean-up (SPEC §9, §10).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Log\EventLog;
use WP_UnitTestCase;

/**
 * Covers Log\EventLog on a real table (CREATE and DROP commit, so tear_down cleans up).
 */
class EventLogTest extends WP_UnitTestCase {

	/**
	 * DELETE statements seen by the query filter.
	 *
	 * @var int
	 */
	private int $deletes = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->recreate_table();
	}

	public function tear_down() {
		global $wpdb;
		parent::tear_down();
		$wpdb->suppress_errors( true ); // The missing-table test drops it.
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table_name() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( false );
	}

	public function test_record_stores_one_row_and_recent_returns_it() {
		$log = new EventLog();
		$this->assertTrue( $log->record( 'busy', 'Order 57 was not numbered: the counter was busy; trying again in 1 minute.', 57 ) );

		$rows = $log->recent( 1 );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'busy', $rows[0]['event'] );
		$this->assertSame( '57', (string) $rows[0]['order_id'] );
		$this->assertLessThan( 5, abs( time() - strtotime( $rows[0]['logged_at'] . ' UTC' ) ) );
	}

	public function test_recent_returns_the_newest_first_up_to_the_limit() {
		$log = new EventLog();
		for ( $i = 1; $i <= 25; $i++ ) {
			$log->record( 'retry', "Line $i" );
		}
		$rows = $log->recent( 20 );
		$this->assertCount( 20, $rows );
		$this->assertSame( 'Line 25', $rows[0]['message'] );
		$this->assertSame( 'Line 6', $rows[19]['message'] );
	}

	public function test_a_long_message_is_cut_to_255_characters() {
		$log = new EventLog();
		$log->record( 'busy', str_repeat( 'a', 300 ) );
		$this->assertSame( 255, strlen( $log->recent( 1 )[0]['message'] ) );
	}

	public function test_a_missing_table_gives_false_empty_and_no_warning() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table_name() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$log     = new EventLog();
		$notices = array();
		$printed = '';
		$before  = $this->suppress_state();
		$shown   = $wpdb->show_errors( true );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The test records any PHP warning to assert there is none.
		set_error_handler(
			static function ( $errno, $message ) use ( &$notices ) {
				$notices[] = $message;
				return true;
			}
		);
		ob_start();
		try {
			$this->assertFalse( $log->record( 'busy', 'x' ) );
			$this->assertSame( array(), $log->recent() );
			$log->cleanup();
		} finally {
			$printed = (string) ob_get_clean();
			restore_error_handler();
			$wpdb->show_errors( $shown );
		}

		$this->assertSame( array(), $notices, 'EventLog raised a PHP warning or notice on a missing table.' );
		$this->assertSame( '', $printed, 'wpdb printed its error instead of EventLog suppressing it.' );
		$this->assertSame( $before, $this->suppress_state(), 'EventLog did not restore the suppress_errors value.' );
	}

	public function test_cleanup_removes_old_rows_then_keeps_the_newest_5000_in_batches_of_500() {
		global $wpdb;
		$now   = 1800000000;
		$table = Lifecycle::table_name();
		$old   = gmdate( 'Y-m-d H:i:s', $now - 400 * DAY_IN_SECONDS );
		$new   = gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		$this->insert_rows( $table, 3000, $old );
		$this->insert_rows( $table, 7000, $new );
		$this->assertSame( 10000, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );

		$top = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		add_filter( 'query', array( $this, 'count_deletes' ) );
		( new EventLog() )->cleanup( $now );
		remove_filter( 'query', array( $this, 'count_deletes' ) );

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE logged_at < '" . gmdate( 'Y-m-d H:i:s', $now - 365 * DAY_IN_SECONDS ) . "'" ) );
		$this->assertSame( 5000, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) );
		$this->assertSame( $top, (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ) );
		$this->assertSame( $top - 4999, (int) $wpdb->get_var( "SELECT MIN(id) FROM {$table}" ) );
		// phpcs:enable
		$this->assertGreaterThanOrEqual( 10, $this->deletes, 'At least 6 batches for the old rows and 4 for the excess.' );
	}

	public function test_the_cleanup_is_hooked_to_the_nightly_event() {
		$this->assertNotFalse( has_action( Lifecycle::CLEANUP_HOOK, array( EventLog::class, 'run_cleanup' ) ) );
	}

	/**
	 * Read suppress_errors without changing it: the getter sets the flag, so put the old value back.
	 *
	 * @return bool
	 */
	private function suppress_state(): bool {
		global $wpdb;
		$state = (bool) $wpdb->suppress_errors();
		$wpdb->suppress_errors( $state );
		return $state;
	}

	public function count_deletes( $sql ) {
		if ( 0 === strpos( ltrim( $sql ), 'DELETE' ) ) {
			++$this->deletes;
			$this->assertMatchesRegularExpression( '/LIMIT 500$/', trim( $sql ) );
		}
		return $sql;
	}

	private function insert_rows( string $table, int $count, string $when ): void {
		global $wpdb;
		$values = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$values[] = "('{$when}','x','m')";
			if ( 1000 === count( $values ) || $i === $count - 1 ) {
				$wpdb->query( "INSERT INTO {$table} (logged_at, event, message) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB
				$values = array();
			}
		}
	}

	private function recreate_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table_name() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		Lifecycle::install();
	}
}
