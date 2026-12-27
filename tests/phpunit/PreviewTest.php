<?php
/**
 * The preview of the next label (SPEC F14, §12 preview).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Format\Preview;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Format\Preview.
 */
class PreviewTest extends WP_UnitTestCase {

	private const SETTINGS = array(
		'prefix'         => 'WEB-',
		'suffix'         => '-W',
		'min_digits'     => 4,
		'date_format'    => 'Ym',
		'date_separator' => '-',
		'increment'      => 1,
	);

	/**
	 * Noon on 2026-12-26 in the site timezone.
	 *
	 * @return int
	 */
	private function now(): int {
		return ( new \DateTimeImmutable( '2026-12-26 12:00:00', wp_timezone() ) )->getTimestamp();
	}

	public function test_the_label_for_a_counter_of_6() {
		$this->assertSame( 'WEB-202612-0007-W', Preview::label( self::SETTINGS, 6, $this->now() ) );
	}

	public function test_the_increment_is_added() {
		$settings = array_merge( self::SETTINGS, array( 'increment' => 10 ) );
		$this->assertSame( 'WEB-202612-1060-W', Preview::label( $settings, 1050, $this->now() ) );
	}

	public function test_a_given_next_number_wins() {
		$settings = array_merge( self::SETTINGS, array( 'next_number' => 2000 ) );
		$this->assertSame( 'WEB-202612-2000-W', Preview::label( $settings, 6, $this->now() ) );
	}

	public function test_a_counter_at_the_limit_gives_null() {
		$this->assertNull( Preview::label( self::SETTINGS, Counter::MAX, $this->now() ) );
	}

	public function test_defaults_give_the_v01_label() {
		$settings = array(
			'prefix'         => 'A-',
			'suffix'         => '',
			'min_digits'     => 3,
			'date_format'    => 'none',
			'date_separator' => '',
			'increment'      => 1,
		);
		$this->assertSame( 'A-008', Preview::label( $settings, 7, $this->now() ) );
	}

	public function test_it_equals_the_label_the_assigner_stores() {
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '6', '', 'no' );
		foreach ( self::SETTINGS as $name => $value ) {
			update_option( "perfson_$name", $value );
		}
		$now      = $this->now();
		$expected = Preview::label( self::SETTINGS, 6, $now );
		Storage::use_hpos( false );
		$order = Storage::create_order( 'processing' );

		( new Assigner( null, null, static fn(): int => $now ) )->assign( $order );
		$stored = Storage::stored_meta( $order->get_id(), '_perfson_label' );

		$order->delete( true );
		delete_option( 'perfson_last_number' );
		foreach ( array_keys( self::SETTINGS ) as $name ) {
			delete_option( "perfson_$name" );
		}
		Storage::restore();
		$this->assertSame( array( $expected ), $stored );
	}
}
