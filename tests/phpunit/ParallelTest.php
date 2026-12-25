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
 * Starts 20 PHP processes that each number one order.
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
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( 'perfson_last_number' );
		delete_option( 'perfson_prefix' );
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

		$start     = microtime( true ) + 8;
		$script    = __DIR__ . '/fixtures/parallel-worker.php';
		$processes = array();
		foreach ( $this->order_ids as $id ) {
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
		$this->assertSame( array_fill( 0, self::PROCESSES, 'numbered' ), $outputs );

		$numbers = array();
		foreach ( $this->order_ids as $id ) {
			$numbers[] = (int) Storage::stored_meta( $id, '_perfson_number' )[0];
		}
		sort( $numbers );
		$this->assertSame( range( 101, 100 + self::PROCESSES ), $numbers );
		$this->assertSame( (string) ( 100 + self::PROCESSES ), Storage::stored_counter() );
	}
}
