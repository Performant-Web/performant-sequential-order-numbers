<?php
/**
 * Probe for SPEC §15 question 2: does WooCommerce's order save end our number transaction?
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The probe runs the transaction statements under test with SQL on purpose (SPEC §15, 2).

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Records the SQL WooCommerce runs while our number transaction is open, on HPOS and on legacy storage.
 */
class TransactionProbeTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Orders made by a test, deleted in tear_down().
	 *
	 * @var \WC_Order[]
	 */
	private $orders = array();

	/**
	 * Both storage engines.
	 *
	 * @return array<string, array{bool}>
	 */
	public static function storage_engines(): array {
		return array(
			'HPOS'   => array( true ),
			'legacy' => array( false ),
		);
	}

	public function set_up() {
		parent::set_up();
		// Our START TRANSACTION commits WP_UnitTestCase's own transaction, so the probe owns its data.
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '0', '', 'no' );
	}

	public function tear_down() {
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		$this->orders = array();
		remove_all_actions( 'woocommerce_order_status_processing' );
		\Performant\SequentialOrderNumbers\Assign\Triggers::init();
		delete_option( self::COUNTER );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Case 1: the statements between our UPDATE and our ROLLBACK, with the meta save inside.
	 *
	 * @dataProvider storage_engines
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_meta_save_inside_our_transaction( bool $hpos ) {
		global $wpdb;
		Storage::use_hpos( $hpos );
		$order = $this->make_order( 'pending' );

		$log = Storage::query_log(
			function () use ( $order, $wpdb ) {
				$wpdb->query( 'START TRANSACTION' );
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s', $wpdb->options, self::COUNTER ) );
				$order->update_meta_data( '_perfson_number', 1 );
				$order->update_meta_data( '_perfson_label', '1' );
				$order->save_meta_data();
				$wpdb->query( 'ROLLBACK' );
			}
		);

		$inside = $this->between( $log, 'UPDATE ', 'ROLLBACK' );
		$this->assertNotEmpty( $inside, 'Our UPDATE was not recorded. Log: ' . implode( ' | ', $log ) );
		$ends = $this->ending_statements( $inside );
		$this->assertSame( array(), $ends, 'Statements between our UPDATE and ROLLBACK: ' . implode( ' | ', $inside ) );
	}

	/**
	 * Case 2: whether the processing hook (where F3 numbers orders) runs inside a WooCommerce transaction.
	 *
	 * @dataProvider storage_engines
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_processing_hook_runs_outside_a_woocommerce_transaction( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->make_order( 'pending' );
		// Our own trigger would open the transaction before the probe's mark.
		remove_all_actions( 'woocommerce_order_status_processing' );
		add_action(
			'woocommerce_order_status_processing',
			static function () {
				Storage::mark( 'woocommerce_order_status_processing' );
			}
		);

		$log = Storage::query_log(
			static function () use ( $order ) {
				$order->set_status( 'processing' );
				$order->save();
			}
		);

		$mark = array_search( 'MARK woocommerce_order_status_processing', $log, true );
		$this->assertNotFalse( $mark, 'The processing hook did not run. Log: ' . implode( ' | ', $log ) );
		$before = array_slice( $log, 0, (int) $mark );
		$after  = array_slice( $log, (int) $mark + 1 );

		$opened = array_values( array_filter( $before, array( $this, 'opens_transaction' ) ) );
		$closed = array_values( array_filter( $after, array( $this, 'closes_transaction' ) ) );
		$this->assertSame( array(), $opened, 'Transaction opened before the hook. Log: ' . implode( ' | ', $log ) );
		$this->assertSame( array(), $closed, 'Transaction closed after the hook. Log: ' . implode( ' | ', $log ) );
	}

	/**
	 * Case 3: after ROLLBACK, the counter and both meta values are as they were before our UPDATE.
	 *
	 * @dataProvider storage_engines
	 * @param bool $hpos Whether HPOS is on.
	 */
	public function test_rollback_restores_counter_and_meta( bool $hpos ) {
		global $wpdb;
		Storage::use_hpos( $hpos );
		$order  = $this->make_order( 'pending' );
		$id     = $order->get_id();
		$during = null;

		Storage::query_log(
			function () use ( $order, $wpdb, &$during ) {
				$wpdb->query( 'START TRANSACTION' );
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s', $wpdb->options, self::COUNTER ) );
				$order->update_meta_data( '_perfson_number', 1 );
				$order->update_meta_data( '_perfson_label', '1' );
				$order->save_meta_data();
				$during = Storage::stored_counter();
				$wpdb->query( 'ROLLBACK' );
			}
		);

		$this->assertSame( '1', $during, 'Our UPDATE did not raise the counter inside the transaction.' );
		$this->assertSame( '0', Storage::stored_counter(), 'The counter was not rolled back.' );
		$this->assertSame( array(), Storage::stored_meta( $id, '_perfson_number' ), 'The number meta survived the rollback.' );
		$this->assertSame( array(), Storage::stored_meta( $id, '_perfson_label' ), 'The label meta survived the rollback.' );
	}

	/**
	 * Makes an order that tear_down() deletes.
	 *
	 * @param string $status The order status.
	 * @return \WC_Order
	 */
	private function make_order( string $status ) {
		$order          = Storage::create_order( $status );
		$this->orders[] = $order;
		return $order;
	}

	/**
	 * Returns the statements from the first one starting with $from up to, not including, the first $to.
	 *
	 * @param string[] $log  The full log.
	 * @param string   $from The prefix that starts the slice.
	 * @param string   $to   The prefix that ends the slice.
	 * @return string[]
	 */
	private function between( array $log, string $from, string $to ): array {
		$slice = array();
		$on    = false;
		foreach ( $log as $sql ) {
			if ( ! $on && 0 === stripos( $sql, $from ) ) {
				$on = true;
			}
			if ( $on && 0 === stripos( $sql, $to ) ) {
				break;
			}
			if ( $on ) {
				$slice[] = $sql;
			}
		}
		return $slice;
	}

	/**
	 * Returns the statements that end our transaction, if any.
	 *
	 * @param string[] $statements The statements to check.
	 * @return string[]
	 */
	private function ending_statements( array $statements ): array {
		return array_values( array_filter( $statements, array( $this, 'ends_transaction' ) ) );
	}

	/**
	 * Whether a statement would end our transaction.
	 *
	 * @param string $sql The statement.
	 * @return bool
	 */
	public function ends_transaction( string $sql ): bool {
		return $this->opens_transaction( $sql ) || $this->closes_transaction( $sql ) || $this->implicit_commit( $sql );
	}

	/**
	 * Whether a statement starts a transaction or changes autocommit.
	 *
	 * @param string $sql The statement.
	 * @return bool
	 */
	public function opens_transaction( string $sql ): bool {
		return (bool) preg_match( '/^\s*(START\s+TRANSACTION|BEGIN|SET\s+(SESSION\s+|@@SESSION\.)?autocommit)/i', $sql );
	}

	/**
	 * Whether a statement commits or rolls back.
	 *
	 * @param string $sql The statement.
	 * @return bool
	 */
	public function closes_transaction( string $sql ): bool {
		return (bool) preg_match( '/^\s*(COMMIT|ROLLBACK)/i', $sql );
	}

	/**
	 * Whether a statement commits implicitly in MySQL and MariaDB.
	 *
	 * @param string $sql The statement.
	 * @return bool
	 */
	public function implicit_commit( string $sql ): bool {
		return (bool) preg_match( '/^\s*(CREATE|ALTER|DROP|RENAME|TRUNCATE|LOCK\s+TABLES|UNLOCK\s+TABLES)\b/i', $sql );
	}
}
