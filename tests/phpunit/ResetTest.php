<?php
/**
 * The reset by year, month or day inside the numbering transaction (SPEC F15, §12 reset, rollback-reset).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Drives the Assigner with a clock, on both storages.
 */
class ResetTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';
	const PERIOD  = 'perfson_counter_period';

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
	 * Monthly reset, YYYYMM, counter 1050 in December 2026.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '1050', '', 'no' );
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
		update_option( 'perfson_date_format', 'Ym' );
		update_option( 'perfson_date_separator', '-' );
		update_option( 'perfson_reset', 'monthly' );
		update_option( self::PERIOD, '202612', false );
	}

	/**
	 * Removes what the test committed.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		foreach ( array( self::COUNTER, self::PERIOD, 'perfson_prefix', 'perfson_min_digits', 'perfson_date_format', 'perfson_date_separator', 'perfson_reset', 'perfson_reset_start', 'timezone_string' ) as $name ) {
			delete_option( $name );
		}
		remove_all_filters( 'perfson_label' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Numbers a new order at a local time; returns the label.
	 *
	 * @param bool   $hpos True for HPOS.
	 * @param string $local Local time in Toronto, e.g. 2027-01-02 10:00.
	 * @return string
	 */
	private function number_at( bool $hpos, string $local ): string {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'processing' );
		$this->order_ids[] = $order->get_id();
		$at                = ( new \DateTimeImmutable( $local, new \DateTimeZone( 'America/Toronto' ) ) )->getTimestamp();
		$clock             = static function () use ( $at ) {
			return $at;
		};
		$result            = ( new Assigner( null, null, $clock ) )->assign( $order );
		return 'numbered' === $result ? (string) $order->get_meta( '_perfson_label' ) : $result;
	}

	/**
	 * The first order of a later month gets the start number; the next one rises.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_the_first_order_of_a_new_month_gets_the_start( bool $hpos ) {
		$this->assertSame( 'WEB-202612-1051', $this->number_at( $hpos, '2026-12-31 12:00' ) );
		$this->assertSame( 'WEB-202701-0001', $this->number_at( $hpos, '2027-01-02 10:00' ) );
		$this->assertSame( '1', get_option( self::COUNTER ) );
		$this->assertSame( 'WEB-202701-0002', $this->number_at( $hpos, '2027-01-03 10:00' ) );
		$this->assertSame( '202701', get_option( self::PERIOD ) );
	}

	/**
	 * A daily reset at midnight in the site's timezone.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_daily_reset_follows_the_site_timezone( bool $hpos ) {
		update_option( 'perfson_reset', 'daily' );
		update_option( 'perfson_date_format', 'Ymd' );
		update_option( self::PERIOD, '20261231', false );
		$this->assertSame( 'WEB-20261231-1051', $this->number_at( $hpos, '2026-12-31 23:59' ) );
		$this->assertSame( 'WEB-20270101-0001', $this->number_at( $hpos, '2027-01-01 00:01' ) );
	}

	/**
	 * A period with no orders still resets, and Start applies only at the reset.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_skipped_periods_reset_and_start_applies_at_the_reset( bool $hpos ) {
		update_option( 'perfson_reset_start', 500 );
		$this->assertSame( 'WEB-202612-1051', $this->number_at( $hpos, '2026-12-05 10:00' ) );
		$this->assertSame( 'WEB-202703-0500', $this->number_at( $hpos, '2027-03-05 10:00' ) );
		$this->assertSame( 'WEB-202703-0501', $this->number_at( $hpos, '2027-03-06 10:00' ) );
	}

	/**
	 * An earlier clock keeps the stored period and its date; the counter rises.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_an_earlier_clock_keeps_the_stored_period( bool $hpos ) {
		update_option( self::COUNTER, '1', false );
		update_option( self::PERIOD, '202701', false );
		$this->assertSame( 'WEB-202701-0002', $this->number_at( $hpos, '2026-12-10 10:00' ) );
		$this->assertSame( '202701', get_option( self::PERIOD ) );
		$this->assertSame( '2', get_option( self::COUNTER ) );
	}

	/**
	 * With reset none the period row is never touched.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_reset_none_never_reads_the_period( bool $hpos ) {
		update_option( 'perfson_reset', 'none' );
		$seen = array();
		$spy  = static function ( $query ) use ( &$seen ) {
			if ( false !== strpos( $query, self::PERIOD ) ) {
				$seen[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $spy );
		$this->assertSame( 'WEB-202701-1051', $this->number_at( $hpos, '2027-01-02 10:00' ) );
		remove_filter( 'query', $spy );
		$this->assertSame( array(), $seen );
		$this->assertSame( '202612', get_option( self::PERIOD ) );
	}

	/**
	 * An exception after the reset puts the counter and the period back.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_rollback_restores_counter_and_period( bool $hpos ) {
		add_filter(
			'perfson_label',
			static function () {
				throw new \RuntimeException( 'refused' );
			}
		);
		$this->assertSame( 'failed', $this->number_at( $hpos, '2027-01-02 10:00' ) );
		remove_all_filters( 'perfson_label' );
		global $wpdb;
		$counter = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::COUNTER ) );
		$period  = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::PERIOD ) );
		$this->assertSame( '1050', $counter );
		$this->assertSame( '202612', $period );
	}

	/**
	 * No label repeats across a reset, even after deletes.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_no_label_repeats_across_a_reset( bool $hpos ) {
		$labels   = array();
		$labels[] = $this->number_at( $hpos, '2026-12-31 12:00' );
		$labels[] = $this->number_at( $hpos, '2027-01-02 10:00' );
		wp_delete_post( $this->order_ids[0], true );
		$labels[] = $this->number_at( $hpos, '2027-01-03 10:00' );
		wc_get_order( $this->order_ids[1] )->delete( false ); // Trash.
		$labels[] = $this->number_at( $hpos, '2027-01-04 10:00' );
		wc_get_order( $this->order_ids[2] )->update_status( 'cancelled' );
		$labels[] = $this->number_at( $hpos, '2027-02-03 10:00' );
		$labels[] = $this->number_at( $hpos, '2027-02-04 10:00' );
		$this->assertSame( count( $labels ), count( array_unique( $labels ) ) );
	}

	/**
	 * A Start change mid-period changes nothing until the next reset (F15).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS.
	 */
	public function test_a_start_change_mid_period_applies_at_the_next_reset( bool $hpos ) {
		update_option( 'perfson_reset_start', 1 );
		$this->assertSame( 'WEB-202612-1051', $this->number_at( $hpos, '2026-12-10 10:00' ) );
		update_option( 'perfson_reset_start', 100 );
		$this->assertSame( 'WEB-202612-1052', $this->number_at( $hpos, '2026-12-20 10:00' ) );
		$this->assertSame( 'WEB-202701-0100', $this->number_at( $hpos, '2027-01-02 10:00' ) );
	}
}
