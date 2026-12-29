<?php
/**
 * Admin\Status: the data behind the status block (SPEC F3, F7, F9, §11).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\Status;
use Performant\SequentialOrderNumbers\Log\EventLog;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Status on HPOS and on legacy storage.
 */
class StatusTest extends WP_UnitTestCase {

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
	 * A fresh counter, no prefix, an empty log.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '0', '', 'no' );
		update_option( 'perfson_prefix', '' );
		$this->clear_log();
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		remove_filter( 'woocommerce_order_number', 'strtoupper', 20 );
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		$this->clear_log();
		delete_option( 'perfson_last_number' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Empties the log.
	 */
	private function clear_log(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}perfson_log" );
		$wpdb->query( 'COMMIT' );
	}

	/**
	 * Makes an order, numbered or not.
	 *
	 * @param bool   $hpos     Storage.
	 * @param string $status   Status.
	 * @param bool   $numbered Whether it has a number.
	 * @return \WC_Order
	 */
	private function order( bool $hpos, string $status, bool $numbered = false ): \WC_Order {
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( $status );
		if ( $numbered ) {
			$order->update_meta_data( '_perfson_number', 5 );
			$order->save();
		}
		$this->order_ids[] = $order->get_id();
		$GLOBALS['wpdb']->query( 'COMMIT' );
		return $order;
	}

	/**
	 * The warning codes.
	 *
	 * @param array $state What read() returned.
	 * @return string[]
	 */
	private function codes( array $state ): array {
		return array_column( $state['warnings'], 'code' );
	}

	/**
	 * A new site.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos Storage.
	 */
	public function test_new_site( bool $hpos ): void {
		Storage::use_hpos( $hpos );
		$state = ( new Status() )->read();
		$this->assertSame( 0, $state['last_number'] );
		$this->assertSame( 1, $state['next_number'] );
		$this->assertSame( 'InnoDB', $state['engine'] );
		$this->assertSame( $hpos, $state['hpos'] );
		$this->assertSame( 0, $state['waiting'] );
		$this->assertFalse( $state['waiting_capped'] );
		$this->assertSame( array( 'empty_prefix' ), $this->codes( $state ) );
	}

	/**
	 * Orders waiting.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos Storage.
	 */
	public function test_waiting_orders( bool $hpos ): void {
		update_option( 'perfson_prefix', 'WEB-' );
		$this->order( $hpos, 'processing' );
		$this->order( $hpos, 'processing' );
		$this->order( $hpos, 'completed' );
		$this->order( $hpos, 'processing', true );
		$this->order( $hpos, 'pending' );
		$state = ( new Status() )->read();
		$this->assertSame( 3, $state['waiting'] );
		$this->assertSame( array(), $this->codes( $state ) );
	}

	/**
	 * The waiting count stops at 500 and is flagged as capped; 499 is not flagged.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos Storage.
	 */
	public function test_waiting_count_is_capped_at_500( bool $hpos ): void {
		for ( $i = 0; $i < 501; $i++ ) {
			$this->order( $hpos, 'processing' );
		}
		$state = ( new Status() )->read();
		$this->assertSame( 500, $state['waiting'] );
		$this->assertTrue( $state['waiting_capped'] );

		foreach ( array_splice( $this->order_ids, -2 ) as $id ) {
			wc_get_order( $id )->delete( true );
		}
		$state = ( new Status() )->read();
		$this->assertSame( 499, $state['waiting'] );
		$this->assertFalse( $state['waiting_capped'] );
	}

	/**
	 * A storage engine other than InnoDB.
	 */
	public function test_not_innodb(): void {
		$state = ( new class() extends Status {
			/**
			 * The replaced read.
			 *
			 * @return string|null
			 */
			protected function engine(): ?string {
				return 'MyISAM';
			}
		} )->read();
		$this->assertSame( 'MyISAM', $state['engine'] );
		$this->assertContains( 'not_innodb', $this->codes( $state ) );
		$warning = $state['warnings'][ array_search( 'not_innodb', $this->codes( $state ), true ) ];
		$this->assertSame( 'amber', $warning['level'] );
		$this->assertSame( 'A failed save could leave a hole in the numbers on this database', $warning['message'] );
		$this->assertSame( 'https://performantweb.com/guides', $warning['learn_more'] );
	}

	/**
	 * A gave_up line.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos Storage.
	 */
	public function test_gave_up( bool $hpos ): void {
		$order = $this->order( $hpos, 'processing' );
		( new EventLog() )->record( 'gave_up', 'x', $order->get_id() );
		$state = ( new Status() )->read();
		$this->assertSame( 'gave_up', $state['warnings'][0]['code'] );
		$this->assertSame( 'red', $state['warnings'][0]['level'] );
		$this->assertSame( '1 order is waiting for a number.', $state['warnings'][0]['message'] );
		$this->assertSame( $order->get_id(), $state['gave_up'][0]['order_id'] );
		$this->assertSame( $order->get_edit_order_url(), $state['gave_up'][0]['edit_url'] );

		$order->update_meta_data( '_perfson_number', 1 );
		$order->save();
		$state = ( new Status() )->read();
		$this->assertSame( array(), $state['gave_up'] );
		$this->assertNotContains( 'gave_up', $this->codes( $state ) );
	}

	/**
	 * Another plugin's filter.
	 */
	public function test_conflict(): void {
		add_filter( 'woocommerce_order_number', 'strtoupper', 20 );
		$state = ( new Status() )->read();
		$this->assertContains( 'conflict', $this->codes( $state ) );
		$warning = $state['warnings'][ array_search( 'conflict', $this->codes( $state ), true ) ];
		$this->assertStringContainsString( '(strtoupper)', $warning['message'] );

		remove_filter( 'woocommerce_order_number', 'strtoupper', 20 );
		$this->assertNotContains( 'conflict', $this->codes( ( new Status() )->read() ) );
	}

	/**
	 * The query budget.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos Storage.
	 */
	public function test_at_most_four_queries( bool $hpos ): void {
		Storage::use_hpos( $hpos );
		( new Status() )->read(); // Warms WooCommerce's own option reads, which are not ours to count.
		$log = Storage::query_log(
			static function () {
				( new Status() )->read();
			}
		);
		$this->assertLessThanOrEqual( 4, count( $log ), implode( "\n", $log ) );
	}

	/**
	 * The next number follows the increment.
	 */
	public function test_next_number_is_last_plus_increment(): void {
		update_option( 'perfson_last_number', '1050' );
		update_option( 'perfson_increment', 10 );
		$this->assertSame( 1060, ( new Status() )->read()['next_number'] );
		delete_option( 'perfson_increment' );
	}

	/**
	 * After a period change the next number is the start number; in the same period it is last + increment.
	 */
	public function test_next_number_after_a_period_change(): void {
		update_option( 'perfson_last_number', '1050' );
		update_option( 'perfson_reset', 'yearly' );
		update_option( 'perfson_reset_start', 5 );
		update_option( 'perfson_counter_period', '2001', false );
		$this->assertSame( 5, ( new Status() )->read()['next_number'] );
		update_option( 'perfson_counter_period', wp_date( 'Y' ), false );
		$this->assertSame( 1051, ( new Status() )->read()['next_number'] );
		update_option( 'perfson_reset', 'none' );
		update_option( 'perfson_counter_period', '2001', false );
		$this->assertSame( 1051, ( new Status() )->read()['next_number'] );
		foreach ( array( 'reset', 'reset_start', 'counter_period' ) as $name ) {
			delete_option( "perfson_$name" );
		}
	}

	/**
	 * A next number past 15 digits is a red warning; an increment of 1 at the edge is not.
	 */
	public function test_too_long_next_number_warns_red(): void {
		update_option( 'perfson_last_number', '999999999999995' );
		update_option( 'perfson_increment', 10 );
		$warnings = ( new Status() )->read()['warnings'];
		$found    = array_values( array_filter( $warnings, static fn( $w ) => 'too_long' === $w['code'] ) );
		$this->assertCount( 1, $found );
		$this->assertSame( 'red', $found[0]['level'] );
		$this->assertSame( 'The next number would be longer than 15 digits, so new orders are not numbered.', $found[0]['message'] );
		$this->assertSame( 'Lower the increment.', $found[0]['fix'] );

		update_option( 'perfson_last_number', '999999999999998' );
		update_option( 'perfson_increment', 1 );
		$this->assertNotContains( 'too_long', $this->codes( ( new Status() )->read() ) );
		delete_option( 'perfson_increment' );
	}
}
