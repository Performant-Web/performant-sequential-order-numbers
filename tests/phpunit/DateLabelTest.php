<?php
/**
 * The date in the label, written by the Assigner (SPEC F12, §12 date-label).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers the label with a date on HPOS and on legacy storage.
 */
class DateLabelTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Every test runs once on each order storage.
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
	 * Orders made by the test, deleted afterwards (the Assigner commits).
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * A counter at 6, the prefix WEB-, four digits.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'perfson_date_format', 'Ym' );
		update_option( 'perfson_date_separator', '-' );
	}

	/**
	 * Removes what the Assigner committed.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( self::COUNTER );
		delete_option( 'perfson_prefix' );
		delete_option( 'perfson_min_digits' );
		delete_option( 'perfson_date_format' );
		delete_option( 'perfson_date_separator' );
		delete_option( 'timezone_string' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes a processing order on the given storage.
	 *
	 * @param bool $hpos True for HPOS.
	 * @return \WC_Order
	 */
	private function order( bool $hpos ): \WC_Order {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'processing' );
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * An assigner whose clock reads the given UTC time.
	 *
	 * @param int $at Unix timestamp.
	 * @return Assigner
	 */
	private function assigner_at( int $at ): Assigner {
		return new Assigner(
			null,
			null,
			static function () use ( $at ) {
				return $at;
			}
		);
	}

	/**
	 * The label gets the local date; saving again or completing leaves it alone.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_the_label_gets_the_date_and_keeps_it( bool $hpos ) {
		$order = $this->order( $hpos );

		// 2026-12-26 23:59 in Toronto.
		$this->assertSame( 'numbered', $this->assigner_at( gmmktime( 4, 59, 0, 12, 27, 2026 ) )->assign( $order ) );
		$this->assertSame( array( 'WEB-202612-0007' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );

		$order->save();
		$order->set_status( 'completed' );
		$order->save();
		$this->assertSame( 'already', $this->assigner_at( gmmktime( 12, 0, 0, 2, 1, 2027 ) )->assign( $order ) );
		$this->assertSame( array( 'WEB-202612-0007' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}

	/**
	 * The date is the day the number is given, not the creation day; the number does not restart.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_the_date_is_the_day_given_and_the_count_continues( bool $hpos ) {
		$first  = $this->order( $hpos );
		$second = $this->order( $hpos );
		$this->assigner_at( gmmktime( 15, 0, 0, 12, 31, 2026 ) )->assign( $first );
		$this->assigner_at( gmmktime( 15, 0, 0, 1, 2, 2027 ) )->assign( $second );

		$this->assertSame( array( 'WEB-202612-0007' ), Storage::stored_meta( $first->get_id(), '_perfson_label' ) );
		$this->assertSame( array( 'WEB-202701-0008' ), Storage::stored_meta( $second->get_id(), '_perfson_label' ) );
	}

	/**
	 * Date none ignores the separator.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_date_none_gives_the_plain_label( bool $hpos ) {
		update_option( 'perfson_date_format', 'none' );
		$order = $this->order( $hpos );

		$this->assigner_at( gmmktime( 15, 0, 0, 12, 31, 2026 ) )->assign( $order );

		$this->assertSame( array( 'WEB-0007' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}
}
