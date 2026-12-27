<?php
/**
 * Tests for Format\Label::build().
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Format\Label;
use WP_UnitTestCase;

/**
 * Covers the label built from prefix, number and minimum digits (SPEC F2).
 */
class LabelTest extends WP_UnitTestCase {

	/**
	 * Checks one label.
	 *
	 * @dataProvider label_cases
	 *
	 * @param string $prefix     The prefix.
	 * @param int    $number     The order number.
	 * @param int    $min_digits Minimum digits.
	 * @param string $expected   The label expected.
	 */
	public function test_builds_the_label( string $prefix, int $number, int $min_digits, string $expected ) {
		$this->assertSame( $expected, Label::build( $prefix, $number, $min_digits ) );
	}

	/**
	 * Checks one label with a suffix after the number (SPEC F11).
	 *
	 * @dataProvider label_with_suffix_cases
	 *
	 * @param string $prefix     The prefix.
	 * @param int    $number     The order number.
	 * @param int    $min_digits Minimum digits.
	 * @param string $suffix     The suffix.
	 * @param string $expected   The label expected.
	 */
	public function test_builds_the_label_with_a_suffix( string $prefix, int $number, int $min_digits, string $suffix, string $expected ) {
		$this->assertSame( $expected, Label::build( $prefix, $number, $min_digits, $suffix ) );
	}

	/**
	 * Cases from SPEC F2.
	 *
	 * @return array
	 */
	public function label_cases(): array {
		return array(
			array( 'WEB-', 7, 4, 'WEB-0007' ),
			array( 'WEB-', 12345, 4, 'WEB-12345' ),
			array( '', 1001, 1, '1001' ),
			array( 'A', 999999999999999, 12, 'A999999999999999' ),
		);
	}

	/**
	 * Cases from SPEC F11.
	 *
	 * @return array
	 */
	public function label_with_suffix_cases(): array {
		return array(
			array( 'WEB-', 7, 4, '-W', 'WEB-0007-W' ),
			array( 'WEB-', 12345, 4, '-W', 'WEB-12345-W' ),
			array( '', 7, 1, '2026', '72026' ),
			array( 'WEB-', 7, 4, '', 'WEB-0007' ),
		);
	}

	/**
	 * The date text goes between the prefix and the number (SPEC F12).
	 */
	public function test_label_with_a_date() {
		$this->assertSame( 'WEB-202612-0007', Label::build( 'WEB-', 7, 4, '', '202612-' ) );
		$this->assertSame( 'WEB-202612-0007-W', Label::build( 'WEB-', 7, 4, '-W', '202612-' ) );
	}
}
