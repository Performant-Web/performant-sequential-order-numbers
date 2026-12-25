<?php
/**
 * Assign\Retry: a busy or failed numbering is tried again, 5 times at most (SPEC F7, §12 busy-counter).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Retry;
use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Retry on HPOS and on legacy storage.
 */
class RetryTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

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
	 * A counter at 6, no actions, an empty log.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		$this->clear();
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		remove_all_filters( 'perfson_label' );
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		$this->clear();
		delete_option( self::COUNTER );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Empties the queue and the log.
	 */
	private function clear(): void {
		global $wpdb;
		as_unschedule_all_actions( Retry::HOOK, null, Retry::GROUP );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}perfson_log" );
		$wpdb->query( 'COMMIT' );
	}

	/**
	 * A pending order on the storage.
	 *
	 * @param bool $hpos True for HPOS.
	 * @return \WC_Order
	 */
	private function pending_order( bool $hpos ): \WC_Order {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'pending' );
		$this->order_ids[] = $order->get_id();
		$wpdb              = $GLOBALS['wpdb'];
		$wpdb->query( 'COMMIT' );
		return $order;
	}

	/**
	 * Pending retry actions.
	 *
	 * @return array<int, \ActionScheduler_Action>
	 */
	private function pending(): array {
		return as_get_scheduled_actions(
			array(
				'hook'   => Retry::HOOK,
				'group'  => Retry::GROUP,
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			)
		);
	}

	/**
	 * Log lines of one event.
	 *
	 * @param string $event The event key.
	 * @return string[] Messages.
	 */
	private function lines( string $event ): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT message FROM {$wpdb->prefix}perfson_log WHERE event = %s", $event ) );
	}

	/**
	 * Runs $callback while a second connection holds the counter row.
	 *
	 * @param callable $callback What to run.
	 */
	private function while_held( callable $callback ): void {
		global $wpdb;
		$wpdb->query( 'COMMIT' );
		$other = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli
		$other->query( 'START TRANSACTION' );
		$other->query( "UPDATE {$wpdb->options} SET option_value = option_value WHERE option_name = '" . self::COUNTER . "'" );
		try {
			$callback();
		} finally {
			$other->query( 'ROLLBACK' );
			$other->close();
		}
	}

	/**
	 * Moves the order to Processing through the real hooks, with the counter held.
	 *
	 * @param \WC_Order $order The order.
	 */
	private function process_while_held( \WC_Order $order ): void {
		$this->while_held(
			static function () use ( $order ) {
				$order->set_status( 'processing' );
				$order->save();
			}
		);
	}

	/**
	 * A busy counter: no number, one log line, one action.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_busy_schedules_one_retry( bool $hpos ) {
		$order = $this->pending_order( $hpos );
		$this->process_while_held( $order );

		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame(
			array( sprintf( 'Order %d was not numbered: the counter was busy; trying again in 1 minute.', $order->get_id() ) ),
			$this->lines( 'busy' )
		);
		$actions = $this->pending();
		$this->assertCount( 1, $actions );
		$this->assertSame(
			array(
				'order_id' => $order->get_id(),
				'attempt'  => 1,
			),
			reset( $actions )->get_args()
		);

		// A second change while the action waits adds nothing.
		Triggers::forget();
		$order->set_status( 'on-hold' );
		$order->save();
		$this->process_while_held( $order );
		$this->assertCount( 1, $this->pending() );
		$this->assertCount( 1, $this->lines( 'busy' ) );
	}

	/**
	 * The retry numbers the order once the lock is gone, and only then.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_run_numbers_the_order( bool $hpos ) {
		$order = $this->pending_order( $hpos );
		$this->process_while_held( $order );

		Retry::run( $order->get_id(), 1 );

		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );

		// Numbered already: nothing more.
		$this->clear();
		Retry::run( $order->get_id(), 1 );
		$this->assertSame( '7', Storage::stored_counter() );
		$this->assertCount( 0, $this->pending() );
	}

	/**
	 * An order that is On hold when the retry runs is left alone.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_run_ignores_an_order_that_is_on_hold( bool $hpos ) {
		$order = $this->pending_order( $hpos );
		$this->process_while_held( $order );
		$order->set_status( 'on-hold' );
		$order->save();
		$wpdb = $GLOBALS['wpdb'];
		$wpdb->query( 'COMMIT' );

		Retry::run( $order->get_id(), 1 );

		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( '6', Storage::stored_counter() );
	}

	/**
	 * Five failed runs: one gave_up line and nothing left in the queue.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_gives_up_after_five_runs( bool $hpos ) {
		$order = $this->pending_order( $hpos );
		$this->process_while_held( $order );

		$this->while_held(
			function () use ( $order ) {
				for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
					$this->assertCount( 1, $this->pending(), "before run $attempt" );
					$this->clear_pending_only();
					Retry::run( $order->get_id(), $attempt );
				}
			}
		);

		$this->assertCount( 0, $this->pending() );
		$this->assertSame(
			array( sprintf( 'Order %d was not numbered after 5 tries. It is listed on the Order Numbers screen.', $order->get_id() ) ),
			$this->lines( 'gave_up' )
		);
		$this->assertCount( 1, $this->lines( 'busy' ) );
	}

	/**
	 * Removes the waiting action, as Action Scheduler does when it starts one.
	 */
	private function clear_pending_only(): void {
		as_unschedule_all_actions( Retry::HOOK, null, Retry::GROUP );
	}

	/**
	 * A save that throws is retried too, with a failed line.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_failed_schedules_a_retry( bool $hpos ) {
		$order = $this->pending_order( $hpos );
		add_filter(
			'perfson_label',
			static function () {
				throw new \RuntimeException( 'No.' );
			}
		);
		$order->set_status( 'processing' );
		$order->save();

		$this->assertCount( 1, $this->pending() );
		$this->assertSame(
			array( sprintf( 'Order %d was not numbered: saving the number failed; trying again in 1 minute.', $order->get_id() ) ),
			$this->lines( 'failed' )
		);
	}
}
