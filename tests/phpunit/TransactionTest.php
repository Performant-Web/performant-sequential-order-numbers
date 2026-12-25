<?php
/**
 * Tests for the transaction wrapper.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Counter\Transaction;
use WP_UnitTestCase;

/**
 * Covers Transaction.
 */
class TransactionTest extends WP_UnitTestCase {

	const OPTION = 'perfson_last_number';

	public function set_up() {
		parent::set_up();
		delete_option( self::OPTION );
		add_option( self::OPTION, '5', '', 'no' );
	}

	public function tear_down() {
		delete_option( self::OPTION );
		parent::tear_down();
	}

	private function wait_limit(): string {
		global $wpdb;
		return (string) $wpdb->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' );
	}

	public function test_rollback_restores_the_counter_and_the_wait_limit() {
		$before      = $this->wait_limit();
		$transaction = new Transaction();
		$this->assertTrue( $transaction->begin() );
		$this->assertSame( '5', $this->wait_limit() );
		$this->assertSame( 6, ( new Counter() )->take() );
		$this->assertTrue( $transaction->rollback() );
		$this->assertSame( 5, ( new Counter() )->last() );
		$this->assertSame( $before, $this->wait_limit() );
	}

	public function test_commit_keeps_the_number_and_restores_the_wait_limit() {
		$before      = $this->wait_limit();
		$transaction = new Transaction();
		$transaction->begin();
		( new Counter() )->take();
		$this->assertTrue( $transaction->commit() );
		$this->assertSame( 6, ( new Counter() )->last() );
		$this->assertSame( $before, $this->wait_limit() );
	}

	public function test_overhead_is_at_most_four_statements() {
		global $wpdb;
		$counter = new Counter();
		$start   = $wpdb->num_queries;
		$tx      = new Transaction();
		$tx->begin();
		$counter->take();
		$tx->commit();
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $start );
	}
}
