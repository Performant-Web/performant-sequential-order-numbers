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

	/**
	 * Checks a suffix is accepted and cleaned.
	 *
	 * @dataProvider accepted_suffixes
	 *
	 * @param string $raw      The suffix as entered.
	 * @param string $expected The suffix stored.
	 */
	public function test_accepts_suffix( string $raw, string $expected ) {
		$this->assertSame( $expected, Rules::suffix( $raw ) );
	}

	/**
	 * Accepted suffixes.
	 *
	 * @return array
	 */
	public function accepted_suffixes(): array {
		return array(
			array( '-W', '-W' ),
			array( '', '' ),
			array( '2026', '2026' ),
			array( '  /B ', '/B' ),
			array( str_repeat( 'A', 20 ), str_repeat( 'A', 20 ) ),
		);
	}

	/**
	 * Checks a v0.2 setting is refused with its code, status 400 and field.
	 *
	 * @dataProvider refused_v02
	 *
	 * @param string $method The Rules method.
	 * @param mixed  $raw    The value as entered.
	 * @param string $code   The error code.
	 * @param string $field  The field named.
	 */
	public function test_refuses_v02_settings( string $method, $raw, string $code, string $field ) {
		$result = Rules::$method( $raw );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame(
			array(
				'status' => 400,
				'field'  => $field,
			),
			$result->get_error_data()
		);
	}

	/**
	 * Refused v0.2 values.
	 *
	 * @return array
	 */
	public function refused_v02(): array {
		$cases = array(
			array( 'suffix', str_repeat( 'A', 21 ), 'perfson_suffix_length', 'suffix' ),
			array( 'suffix', 'W<', 'perfson_suffix_characters', 'suffix' ),
			array( 'suffix', 'W$', 'perfson_suffix_characters', 'suffix' ),
		);
		foreach ( array( 'YYYY', 'd', '' ) as $raw ) {
			$cases[] = array( 'date_format', $raw, 'perfson_date_format_invalid', 'date_format' );
		}
		foreach ( array( '|', '--' ) as $raw ) {
			$cases[] = array( 'date_separator', $raw, 'perfson_date_separator_invalid', 'date_separator' );
		}
		foreach ( array( '0', '101', '2.5', '-1', 'x', '' ) as $raw ) {
			$cases[] = array( 'increment', $raw, 'perfson_increment_invalid', 'increment' );
		}
		return $cases;
	}

	public function test_accepts_every_date_format_and_separator() {
		foreach ( array( 'none', 'Y', 'y', 'Ym', 'ym', 'Ymd', 'ymd' ) as $format ) {
			$this->assertSame( $format, Rules::date_format( $format ) );
		}
		foreach ( array( '', '-', '_', '/', '.' ) as $separator ) {
			$this->assertSame( $separator, Rules::date_separator( $separator ) );
		}
	}

	public function test_accepts_increment_from_1_to_100() {
		$this->assertSame( 1, Rules::increment( 1 ) );
		$this->assertSame( 100, Rules::increment( '100' ) );
		$this->assertSame( 5, Rules::increment( ' 5 ' ) );
	}

	public function test_suffix_messages() {
		$this->assertSame( 'The suffix can be at most 20 characters.', Rules::suffix( str_repeat( 'A', 21 ) )->get_error_message() );
		$this->assertSame( 'The suffix can only use letters, digits, spaces and - _ / . #', Rules::suffix( 'W<' )->get_error_message() );
	}

	/**
	 * With a step above 1 the refusal uses the F13 words.
	 */
	public function test_step_refusals_use_the_f13_words() {
		$this->assertSame( '1055 or a higher number is already counted. Enter 1060 or more.', Rules::next_number( '1055', 1050, 10 )->get_error_message() );
		$this->assertSame( 'Enter 10 or more.', Rules::next_number( '1', 0, 10 )->get_error_message() );
		$this->assertSame( '1040 or a higher number was already given. Enter 1051 or more.', Rules::next_number( '1040', 1050, 1 )->get_error_message() );
	}

	/**
	 * With a step the lowest accepted number is the counter plus the step.
	 */
	public function test_step_accepts_counter_plus_step_or_more() {
		$this->assertSame( 1060, Rules::next_number( '1060', 1050, 10 ) );
		$this->assertSame( 1070, Rules::next_number( '1070', 1050, 10 ) );
		$this->assertSame( 10, Rules::next_number( '10', 0, 10 ) );
	}
}
