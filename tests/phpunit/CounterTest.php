<?php
/**
 * Tests for the counter.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Counter\TooLongException;
use Performant\SequentialOrderNumbers\Counter\Transaction;
use WP_UnitTestCase;

/**
 * Covers Counter.
 */
class CounterTest extends WP_UnitTestCase {

	const OPTION = 'perfson_last_number';

	public function set_up() {
		parent::set_up();
		$this->set_counter( '0' );
	}

	public function tear_down() {
		delete_option( self::OPTION );
		parent::tear_down();
	}

	private function set_counter( string $value ) {
		delete_option( self::OPTION );
		add_option( self::OPTION, $value, '', 'no' );
	}

	private function stored(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) );
	}

	public function test_take_returns_the_next_number() {
		$this->set_counter( '6' );
		$counter = new Counter();
		$this->assertSame( 7, $counter->take() );
		$this->assertSame( 7, $counter->last() );
	}

	public function test_take_goes_up_by_the_increment() {
		$this->set_counter( '1050' );
		$this->assertSame( 1060, ( new Counter() )->take( 10 ) );
		$this->assertSame( '1060', $this->stored() );
		$this->assertSame( 1061, ( new Counter() )->take() );
	}

	public function test_take_refuses_a_number_longer_than_15_digits() {
		$this->set_counter( '999999999999994' );
		$counter = new Counter();
		$this->assertSame( 999999999999999, $counter->take( 5 ) );
		$this->expectException( TooLongException::class );
		try {
			$counter->take( 1 );
		} finally {
			$this->assertSame( '999999999999999', $this->stored() );
		}
	}

	/**
	 * At a period change the counter plus the increment is still checked against 15 digits (SPEC F13): nothing changes.
	 */
	public function test_a_period_change_at_15_digits_is_refused() {
		$this->set_counter( '999999999999999' );
		update_option( 'perfson_counter_period', '202612', false );
		update_option( 'perfson_reset', 'monthly' );
		$transaction = new Transaction();
		$transaction->begin();
		try {
			( new Counter() )->take_in_period( 1, (int) strtotime( '2027-01-15 12:00:00 UTC' ) );
			$this->fail( 'The 15-digit refusal was expected.' );
		} catch ( TooLongException $e ) {
			$this->assertSame( '999999999999999', $this->stored() );
			$this->assertSame( '202612', get_option( 'perfson_counter_period' ) );
		} finally {
			$transaction->rollback();
			delete_option( 'perfson_counter_period' );
			delete_option( 'perfson_reset' );
		}
	}

	public function test_take_refuses_an_increment_outside_1_to_100() {
		foreach ( array( 0, 101 ) as $bad ) {
			try {
				( new Counter() )->take( $bad );
				$this->fail( 'Expected an exception for ' . $bad );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertSame( '0', $this->stored() );
			}
		}
	}

	public function test_take_has_no_exponent_at_15_digits() {
		$this->set_counter( '999999999999998' );
		$this->assertSame( 999999999999999, ( new Counter() )->take() );
		$this->assertSame( '999999999999999', $this->stored() );
	}

	public function test_take_ignores_the_object_cache() {
		$this->set_counter( '10' );
		wp_cache_set( self::OPTION, '500', 'options' );
		$this->assertSame( 11, ( new Counter() )->take() );
		$this->assertFalse( wp_cache_get( self::OPTION, 'options' ) );
	}

	public function test_raise_to_only_raises() {
		$this->set_counter( '1040' );
		$counter = new Counter();
		$this->assertTrue( $counter->raise_to( 1050 ) );
		$this->assertSame( '1050', $this->stored() );
		$this->assertFalse( $counter->raise_to( 1040 ) );
		$this->assertFalse( $counter->raise_to( 1050 ) );
		$this->assertSame( '1050', $this->stored() );
	}

	public function test_raise_to_rejects_out_of_range() {
		$this->expectException( \InvalidArgumentException::class );
		( new Counter() )->raise_to( 1000000000000000 );
	}

	public function test_missing_row() {
		delete_option( self::OPTION );
		$counter = new Counter();
		$this->assertSame( 0, $counter->last() );
		$this->expectException( \RuntimeException::class );
		$counter->take();
	}

	public function test_busy_returns_null_and_leaves_the_counter() {
		global $wpdb;
		$this->set_counter( '20' );
		$wpdb->query( 'COMMIT' ); // The second connection must see the row.
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$other->query( 'START TRANSACTION' );
		$other->query( $other->prepare( 'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s', $wpdb->options, self::OPTION ) );

		$transaction = new Transaction( 1 );
		$transaction->begin();
		$result = ( new Counter() )->take();
		$transaction->rollback();
		$other->query( 'ROLLBACK' );

		$this->assertNull( $result );
		$this->assertSame( '20', $this->stored() );
	}

	/**
	 * The pure reset decision, every branch (SPEC F15).
	 */
	public function test_next_decides_each_branch() {
		$cases = array(
			'none'              => array( array( 10, 2, 'none', 1, '202612', '202701' ), 12, '202612' ),
			'later period'      => array( array( 1050, 1, 'monthly', 5, '202612', '202701' ), 5, '202701' ),
			'nothing stored'    => array( array( 7, 1, 'monthly', 1, '', '202701' ), 1, '202701' ),
			'same period'       => array( array( 7, 3, 'monthly', 1, '202701', '202701' ), 10, '202701' ),
			'earlier clock'     => array( array( 7, 1, 'monthly', 1, '202701', '202612' ), 8, '202701' ),
			'longer stored cut' => array( array( 7, 1, 'yearly', 1, '202701', '2027' ), 8, '202701' ),
			'yearly later'      => array( array( 7, 1, 'yearly', 1, '202612', '2027' ), 1, '2027' ),
		);
		foreach ( $cases as $name => $case ) {
			$got = Counter::next( ...$case[0] );
			$this->assertSame( $case[1], $got['number'], $name );
			$this->assertSame( $case[2], $got['period'], $name );
		}
	}
}
