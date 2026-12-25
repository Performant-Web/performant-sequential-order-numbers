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
}
