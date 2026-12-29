<?php
/**
 * F15 (SPEC §12 parallel-reset): 20 processes whose clocks straddle a period boundary get 20 different labels.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Processes and SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * 10 workers at 23:59:59 on 31 December 2026 and 10 at 00:00:01 on 1 January 2027, Toronto time.
 */
class ParallelResetTest extends WP_UnitTestCase {

	const OPTIONS = array( 'perfson_last_number', 'perfson_counter_period', 'perfson_reset', 'perfson_date_format', 'perfson_date_separator', 'perfson_increment', 'perfson_reset_start', 'timezone_string' );

	/**
	 * Order ids made by the test.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Removes the committed orders and options.
	 */
	public function tear_down() {
		global $wpdb;
		$wpdb->query( 'COMMIT' );
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		foreach ( self::OPTIONS as $name ) {
			delete_option( $name );
		}
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Twenty numbered orders, twenty different labels, and the period moved on.
	 */
	public function test_twenty_processes_across_a_period_boundary_get_twenty_different_labels() {
		global $wpdb;
		if ( ! function_exists( 'proc_open' ) ) {
			$this->markTestSkipped( 'proc_open is not available.' );
		}
		Storage::use_hpos( false ); // The suite's HPOS tables are temporary; a child process can't see them.
		foreach ( self::OPTIONS as $name ) {
			delete_option( $name );
		}
		add_option( 'perfson_last_number', '1050', '', 'no' );
		add_option( 'perfson_counter_period', '20261230', '', 'no' );
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'perfson_reset', 'daily' );
		update_option( 'perfson_date_format', 'Ymd' );
		update_option( 'perfson_date_separator', '-' );
		update_option( 'perfson_increment', 1 );

		$zone   = new \DateTimeZone( 'America/Toronto' );
		$before = ( new \DateTimeImmutable( '2026-12-31 23:59:59', $zone ) )->getTimestamp();
		$after  = ( new \DateTimeImmutable( '2027-01-01 00:00:01', $zone ) )->getTimestamp();
		$clocks = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$this->order_ids[] = Storage::create_order( 'processing' )->get_id();
			$clocks[]          = $i < 10 ? $before : $after;
		}
		$wpdb->query( 'COMMIT' ); // The children must see the orders and the counter.

		foreach ( $this->run_workers( $this->order_ids, $clocks ) as $output ) {
			$this->assertSame( 'numbered', explode( ' ', $output )[0], $output );
		}

		$labels = array();
		foreach ( $this->order_ids as $id ) {
			$labels[] = Storage::stored_meta( $id, '_perfson_label' )[0] ?? '';
		}
		$this->assertCount( 20, array_filter( $labels ), 'Every order is numbered.' );
		$this->assertCount( 20, array_unique( $labels ), 'No label is given twice: ' . implode( ', ', $labels ) );

		// Proves the workers used the test clocks: a worker that ignored its clock would get the real day's date.
		// Which December worker gets which date is not asserted; every January worker must give a January label.
		$january = 0;
		foreach ( $labels as $label ) {
			$this->assertSame( 1, preg_match( '/^(20261231|20270101)-/', $label ), 'Unexpected date in label: ' . $label );
			if ( 0 === strpos( $label, '20270101-' ) ) {
				++$january;
			}
		}
		$this->assertGreaterThanOrEqual( 10, $january, 'Labels with the 1 January date: ' . $january );
		$this->assertSame( '20270101', (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'perfson_counter_period'" ) );
	}

	/**
	 * Starts one worker per order at the same moment, each with its own clock, and returns their outputs.
	 *
	 * @param int[] $ids    Order ids.
	 * @param int[] $clocks Unix timestamp for each worker.
	 * @return string[]
	 */
	private function run_workers( array $ids, array $clocks ): array {
		$start     = microtime( true ) + 8;
		$script    = __DIR__ . '/fixtures/parallel-worker.php';
		$processes = array();
		foreach ( $ids as $i => $id ) {
			$pipes       = array();
			$command     = array( PHP_BINARY, $script, (string) $id, (string) $start, (string) $clocks[ $i ] );
			$descriptors = array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			);
			$process     = proc_open( $command, $descriptors, $pipes ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
			$processes[] = array( $process, $pipes );
		}
		$outputs = array();
		foreach ( $processes as $pair ) {
			$outputs[] = trim( (string) stream_get_contents( $pair[1][1] ) ) . trim( (string) stream_get_contents( $pair[1][2] ) );
			proc_close( $pair[0] );
		}
		return $outputs;
	}
}
