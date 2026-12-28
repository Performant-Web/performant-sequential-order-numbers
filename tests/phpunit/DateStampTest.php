<?php
/**
 * The date text of the label (SPEC F12).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Format\DateStamp;
use WP_UnitTestCase;

/**
 * Covers DateStamp::text() in the site's timezone.
 */
class DateStampTest extends WP_UnitTestCase {

	/**
	 * Sets the site timezone.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'timezone_string', 'America/Toronto' );
	}

	/**
	 * Removes the timezone settings.
	 */
	public function tear_down() {
		delete_option( 'gmt_offset' );
		delete_option( 'timezone_string' );
		parent::tear_down();
	}

	/**
	 * Each format at 2026-12-26 23:59 in Toronto (04:59 UTC the next day).
	 *
	 * @return array
	 */
	public function format_cases(): array {
		$at = gmmktime( 4, 59, 0, 12, 27, 2026 );
		return array(
			array( 'Y', '-', $at, '2026-' ),
			array( 'y', '-', $at, '26-' ),
			array( 'Ym', '/', $at, '202612/' ),
			array( 'ym', '', $at, '2612' ),
			array( 'Ymd', '-', $at, '20261226-' ),
			array( 'ymd', '.', $at, '261226.' ),
			array( 'none', '-', $at, '' ),
			array( 'bogus', '-', $at, '' ),
			array( 'Ymd', '-', gmmktime( 3, 30, 0, 3, 9, 2026 ), '20260308-' ),
			array( 'Ymd', '-', gmmktime( 4, 30, 0, 11, 2, 2026 ), '20261101-' ),
		);
	}

	/**
	 * The text is the local date plus the separator.
	 *
	 * @dataProvider format_cases
	 * @param string $format    The format.
	 * @param string $separator The separator.
	 * @param int    $at        The timestamp.
	 * @param string $expected  The expected text.
	 */
	public function test_text( string $format, string $separator, int $at, string $expected ) {
		$this->assertSame( $expected, DateStamp::text( $format, $separator, $at ) );
	}

	/**
	 * A site with only a UTC offset uses it.
	 */
	public function test_gmt_offset_without_a_timezone_string() {
		delete_option( 'timezone_string' );
		update_option( 'gmt_offset', 5.5 );

		// 2026-12-26 20:00 UTC is 2026-12-27 01:30 at +5:30.
		$this->assertSame( '20261227-', DateStamp::text( 'Ymd', '-', gmmktime( 20, 0, 0, 12, 26, 2026 ) ) );
	}

	/**
	 * 23:59 on 31 December in Toronto (04:59 UTC on 1 January) is still 2026 there.
	 *
	 * @return array
	 */
	public function period_cases(): array {
		return array(
			array( 'none', '' ),
			array( 'yearly', '2026' ),
			array( 'monthly', '202612' ),
			array( 'daily', '20261231' ),
			array( 'weekly', '' ),
		);
	}

	/**
	 * The period text for each reset, in the site's timezone.
	 *
	 * @dataProvider period_cases
	 * @param string $reset    The reset.
	 * @param string $expected The period text.
	 */
	public function test_period( string $reset, string $expected ) {
		$this->assertSame( $expected, DateStamp::period( $reset, gmmktime( 4, 59, 0, 1, 1, 2027 ) ) );
	}
}
