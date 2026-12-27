<?php
/**
 * The suffix after the number, written by the Assigner (SPEC F11, §9 v0.2).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers the label with a suffix on HPOS and on legacy storage.
 */
class SuffixTest extends WP_UnitTestCase {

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
		delete_option( 'perfson_suffix' );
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
		delete_option( 'perfson_suffix' );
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
	 * With suffix -W the label gets the suffix; the number stays 7.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_the_label_gets_the_suffix( bool $hpos ) {
		update_option( 'perfson_suffix', '-W' );
		$order = $this->order( $hpos );

		$this->assertSame( 'numbered', ( new Assigner() )->assign( $order ) );

		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( array( 'WEB-0007-W' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}

	/**
	 * A changed suffix leaves the labels already given as they were.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_changed_suffix_keeps_existing_labels( bool $hpos ) {
		update_option( 'perfson_suffix', '-W' );
		$first = $this->order( $hpos );
		( new Assigner() )->assign( $first );

		update_option( 'perfson_suffix', '-X' );
		$second = $this->order( $hpos );
		( new Assigner() )->assign( $second );

		$this->assertSame( array( 'WEB-0007-W' ), Storage::stored_meta( $first->get_id(), '_perfson_label' ) );
		$this->assertSame( array( 'WEB-0008-X' ), Storage::stored_meta( $second->get_id(), '_perfson_label' ) );
	}

	/**
	 * With no suffix option the label is the v0.1 label.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_no_suffix_option_gives_the_v01_label( bool $hpos ) {
		$order = $this->order( $hpos );

		( new Assigner() )->assign( $order );

		$this->assertSame( array( 'WEB-0007' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}
}
