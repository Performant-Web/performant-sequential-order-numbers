<?php
/**
 * Tests for Settings\Rules (SPEC F1).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Settings\Rules;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers the validation of the prefix, next number and minimum digits.
 */
class RulesTest extends WP_UnitTestCase {

	/**
	 * Checks a prefix is accepted and cleaned.
	 *
	 * @dataProvider accepted_prefixes
	 *
	 * @param string $raw      The prefix as entered.
	 * @param string $expected The prefix stored.
	 */
	public function test_accepts_prefix( string $raw, string $expected ) {
		$this->assertSame( $expected, Rules::prefix( $raw ) );
	}

	/**
	 * Accepted prefixes.
	 *
	 * @return array
	 */
	public function accepted_prefixes(): array {
		return array(
			array( 'WEB-', 'WEB-' ),
			array( '', '' ),
			array( 'Shop 2/', 'Shop 2/' ),
			array( '#A.b_c', '#A.b_c' ),
			array( 'Ünïcode-', 'Ünïcode-' ),
			array( '2026', '2026' ),
			array( '  WEB-  ', 'WEB-' ),
		);
	}

	/**
	 * Twenty characters is the longest accepted prefix.
	 */
	public function test_twenty_characters_is_accepted() {
		$this->assertSame( str_repeat( 'A', 20 ), Rules::prefix( str_repeat( 'A', 20 ) ) );
	}

	/**
	 * Checks a prefix is refused with its code, status 400 and field.
	 *
	 * @dataProvider refused_prefixes
	 *
	 * @param string $raw  The prefix as entered.
	 * @param string $code The error code expected.
	 */
	public function test_refuses_prefix( string $raw, string $code ) {
		$result = Rules::prefix( $raw );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( 'prefix', $result->get_error_data()['field'] );
	}

	/**
	 * Refused prefixes.
	 *
	 * @return array
	 */
	public function refused_prefixes(): array {
		return array(
			array( str_repeat( 'A', 21 ), 'perfson_prefix_length' ),
			array( 'WEB<', 'perfson_prefix_characters' ),
			array( 'WEB$', 'perfson_prefix_characters' ),
			array( 'WEB%', 'perfson_prefix_characters' ),
		);
	}

	/**
	 * Checks an accepted next number.
	 *
	 * @dataProvider accepted_next_numbers
	 *
	 * @param string|int $raw      The next number as entered.
	 * @param int        $last     The counter.
	 * @param int        $expected The number expected.
	 */
	public function test_accepts_next_number( $raw, int $last, int $expected ) {
		$this->assertSame( $expected, Rules::next_number( $raw, $last ) );
	}

	/**
	 * Accepted next numbers.
	 *
	 * @return array
	 */
	public function accepted_next_numbers(): array {
		return array(
			array( '1001', 0, 1001 ),
			array( '1051', 1050, 1051 ),
			array( 1001, 0, 1001 ),
		);
	}

	/**
	 * Checks a malformed next number is refused.
	 *
	 * @dataProvider invalid_next_numbers
	 *
	 * @param string $raw The next number as entered.
	 */
	public function test_refuses_malformed_next_number( string $raw ) {
		$result = Rules::next_number( $raw, 0 );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfson_next_number_invalid', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( 'next_number', $result->get_error_data()['field'] );
	}

	/**
	 * Malformed next numbers.
	 *
	 * @return array
	 */
	public function invalid_next_numbers(): array {
		return array(
			array( '0' ),
			array( '-5' ),
			array( '1.5' ),
			array( 'abc' ),
			array( '' ),
			array( '1234567890123456' ),
		);
	}

	/**
	 * A number at or below the counter is refused with the SPEC F1 sentence.
	 */
	public function test_refuses_number_already_given() {
		$result = Rules::next_number( '1040', 1050 );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfson_next_number_too_low', $result->get_error_code() );
		$this->assertSame(
			'1040 or a higher number was already given. Enter 1051 or more.',
			$result->get_error_message()
		);
	}

	/**
	 * The counter's own number is refused too.
	 */
	public function test_refuses_number_equal_to_counter() {
		$result = Rules::next_number( '1050', 1050 );
		$this->assertSame( 'perfson_next_number_too_low', $result->get_error_code() );
	}

	/**
	 * Checks minimum digits in range are accepted.
	 *
	 * @dataProvider accepted_min_digits
	 *
	 * @param string|int $raw      The minimum digits as entered.
	 * @param int        $expected The value stored.
	 */
	public function test_accepts_min_digits( $raw, int $expected ) {
		$this->assertSame( $expected, Rules::min_digits( $raw ) );
	}

	/**
	 * Accepted minimum digits.
	 *
	 * @return array
	 */
	public function accepted_min_digits(): array {
		return array(
			array( '1', 1 ),
			array( '12', 12 ),
		);
	}

	/**
	 * Checks minimum digits out of range are refused.
	 *
	 * @dataProvider refused_min_digits
	 *
	 * @param string $raw The minimum digits as entered.
	 */
	public function test_refuses_min_digits( string $raw ) {
		$result = Rules::min_digits( $raw );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfson_min_digits_invalid', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertSame( 'min_digits', $result->get_error_data()['field'] );
	}

	/**
	 * Refused minimum digits.
	 *
	 * @return array
	 */
	public function refused_min_digits(): array {
		return array(
			array( '0' ),
			array( '13' ),
			array( '2.5' ),
			array( 'x' ),
		);
	}
}
