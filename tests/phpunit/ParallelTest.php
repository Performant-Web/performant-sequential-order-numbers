<?php
/**
 * Must never 1, F6: 20 orders in 20 simultaneous processes get 20 consecutive numbers.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Processes and SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Starts 20 PHP processes that each number one order, and two processes one order.
 */
class ParallelTest extends WP_UnitTestCase {

	const PROCESSES = 20;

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
		delete_option( 'perfson_increment' );
		$wpdb->query( 'COMMIT' ); // The workers of the next test must not see this test's increment.
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( 'perfson_last_number' );
		delete_option( 'perfson_prefix' );
		delete_option( 'perfson_increment' );
		delete_option( 'perfson_min_digits' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * The numbers are unique and consecutive, and the counter equals the highest.
	 */
	public function test_twenty_processes_get_twenty_consecutive_numbers() {
		global $wpdb;
		// Legacy storage: the test suite's HPOS tables are temporary, a child process can't see them.
		Storage::use_hpos( false );
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '100', '', 'no' );
		for ( $i = 0; $i < self::PROCESSES; $i++ ) {
			$this->order_ids[] = Storage::create_order( 'processing' )->get_id();
		}
		$wpdb->query( 'COMMIT' ); // The children must see the orders and the counter.

		$outputs = $this->run_workers( $this->order_ids );
		$held    = array();
		foreach ( $outputs as $output ) {
			$parts  = explode( ' ', $output );
			$held[] = (float) ( $parts[1] ?? -1 );
			$this->assertSame( 'numbered', $parts[0], $output );
		}

		sort( $held );
		$p95 = $held[ (int) ceil( 0.95 * count( $held ) ) - 1 ]; // Nearest rank: the 19th of 20.
		fwrite( STDERR, sprintf( "\nCounter lock hold, p95 of %d: %s ms on %s\n", count( $held ), $p95, $wpdb->db_server_info() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		$this->assertLessThanOrEqual( 50, $p95, 'SPEC §10: the counter lock is held at most 50 ms at the 95th percentile.' );

		$numbers = array();
		foreach ( $this->order_ids as $id ) {
			$numbers[] = (int) Storage::stored_meta( $id, '_perfson_number' )[0];
		}
		sort( $numbers );
		$this->assertSame( range( 101, 100 + self::PROCESSES ), $numbers );
		$this->assertSame( (string) ( 100 + self::PROCESSES ), Storage::stored_counter() );
	}

	/**
	 * Increment 5: 20 different numbers, each 5 apart.
	 */
	public function test_twenty_processes_at_increment_5_get_numbers_5_apart() {
		global $wpdb;
		Storage::use_hpos( false );
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '100', '', 'no' );
		update_option( 'perfson_increment', 5 );
		for ( $i = 0; $i < self::PROCESSES; $i++ ) {
			$this->order_ids[] = Storage::create_order( 'processing' )->get_id();
		}
		$wpdb->query( 'COMMIT' );

		foreach ( $this->run_workers( $this->order_ids ) as $output ) {
			$this->assertSame( 'numbered', explode( ' ', $output )[0], $output );
		}
		$numbers = array();
		foreach ( $this->order_ids as $id ) {
			$numbers[] = (int) Storage::stored_meta( $id, '_perfson_number' )[0];
		}
		sort( $numbers );
		$this->assertSame( range( 105, 200, 5 ), $numbers );
		$this->assertSame( '200', Storage::stored_counter() );
	}

	/**
	 * Two requests for one order: one numbers it, the other finds it numbered (F2).
	 */
	public function test_one_order_in_two_processes_gets_one_number() {
		global $wpdb;
		Storage::use_hpos( false );
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '100', '', 'no' );
		$id                = Storage::create_order( 'processing' )->get_id();
		$this->order_ids[] = $id;
		$wpdb->query( 'COMMIT' );

		$outcomes = array();
		foreach ( $this->run_workers( array( $id, $id ) ) as $output ) {
			$outcomes[] = explode( ' ', $output )[0];
		}
		sort( $outcomes );
		$this->assertSame( array( 'already', 'numbered' ), $outcomes );
		$this->assertCount( 1, Storage::stored_meta( $id, '_perfson_number' ) );
		$this->assertCount( 1, Storage::stored_meta( $id, '_perfson_label' ) );
		$this->assertSame( '101', Storage::stored_counter() );
	}

	/**
	 * Starts one worker per order id at the same moment and returns their outputs.
	 *
	 * @param int[] $ids Order ids.
	 * @return string[]
	 */
	private function run_workers( array $ids ): array {
		$start     = microtime( true ) + 8;
		$script    = __DIR__ . '/fixtures/parallel-worker.php';
		$processes = array();
		foreach ( $ids as $id ) {
			$pipes       = array();
			$command     = array( PHP_BINARY, $script, (string) $id, (string) $start );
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
