<?php
/**
 * Validates the numbering settings. Each method returns the clean value or a WP_Error that names the field.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Settings;

use WP_Error;

/**
 * Refusals carry the reason in plain words (SPEC F1) and the field, so the screen and REST can show them.
 */
final class Rules {

	/**
	 * The date formats for the label (SPEC F12), as wp_date() formats; none is not in the list.
	 */
	public const DATE_FORMATS = array( 'Y', 'y', 'Ym', 'ym', 'Ymd', 'ymd' );

	private const MAX_PREFIX_LENGTH = 20;

	private const PREFIX_PATTERN = '/^[\p{L}0-9 \-_\/.#]*$/u';

	public const SEPARATORS = array( '', '-', '_', '/', '.' );

	private const MAX_INCREMENT = 100;

	private const MAX_NUMBER_DIGITS = 15;

	private const MAX_MIN_DIGITS = 12;

	/**
	 * The resets (SPEC F15), with the date formats each one needs: the date must be at least as fine as the reset.
	 */
	private const RESET_NEEDS = array(
		'none'    => array(),
		'yearly'  => array( 'Y', 'y', 'Ym', 'ym', 'Ymd', 'ymd' ),
		'monthly' => array( 'Ym', 'ym', 'Ymd', 'ymd' ),
		'daily'   => array( 'Ymd', 'ymd' ),
	);

	/**
	 * Checks the prefix. Length and characters are checked on the raw text, before sanitising, so a
	 * stripped "<" or "$" is refused rather than silently dropped.
	 *
	 * @param string $raw The prefix as entered.
	 * @return string|WP_Error
	 */
	public static function prefix( string $raw ) {
		$text = trim( $raw );
		if ( mb_strlen( $text ) > self::MAX_PREFIX_LENGTH ) {
			return self::error(
				'perfson_prefix_length',
				__( 'The prefix can be at most 20 characters.', 'performant-sequential-order-numbers' ),
				'prefix'
			);
		}
		if ( 1 !== preg_match( self::PREFIX_PATTERN, $text ) ) {
			return self::error(
				'perfson_prefix_characters',
				__( 'The prefix can only use letters, digits, spaces and - _ / . #', 'performant-sequential-order-numbers' ),
				'prefix'
			);
		}
		return sanitize_text_field( $text );
	}

	/**
	 * Checks the suffix: the same rules as the prefix, so it stays safe in a label.
	 *
	 * @param string $raw The suffix as entered.
	 * @return string|WP_Error
	 */
	public static function suffix( string $raw ) {
		$text = trim( $raw );
		if ( mb_strlen( $text ) > self::MAX_PREFIX_LENGTH ) {
			return self::error(
				'perfson_suffix_length',
				__( 'The suffix can be at most 20 characters.', 'performant-sequential-order-numbers' ),
				'suffix'
			);
		}
		if ( 1 !== preg_match( self::PREFIX_PATTERN, $text ) ) {
			return self::error(
				'perfson_suffix_characters',
				__( 'The suffix can only use letters, digits, spaces and - _ / . #', 'performant-sequential-order-numbers' ),
				'suffix'
			);
		}
		return sanitize_text_field( $text );
	}

	/**
	 * Checks the date format: one of the stored values.
	 *
	 * @param mixed $raw The value as sent.
	 * @return string|WP_Error
	 */
	public static function date_format( $raw ) {
		if ( ! is_string( $raw ) || ( 'none' !== $raw && ! in_array( $raw, self::DATE_FORMATS, true ) ) ) {
			return self::error(
				'perfson_date_format_invalid',
				__( 'Choose a date format from the list.', 'performant-sequential-order-numbers' ),
				'date_format'
			);
		}
		return $raw;
	}

	/**
	 * Checks the date separator: one of the fixed list.
	 *
	 * @param mixed $raw The value as sent.
	 * @return string|WP_Error
	 */
	public static function date_separator( $raw ) {
		if ( ! is_string( $raw ) || ! in_array( $raw, self::SEPARATORS, true ) ) {
			return self::error(
				'perfson_date_separator_invalid',
				__( 'Choose a separator from the list.', 'performant-sequential-order-numbers' ),
				'date_separator'
			);
		}
		return $raw;
	}

	/**
	 * Checks the increment: a whole number from 1 to 100.
	 *
	 * @param string|int $raw The increment as entered.
	 * @return int|WP_Error
	 */
	public static function increment( $raw ) {
		$text = trim( (string) $raw );
		if ( 1 !== preg_match( '/^[0-9]{1,3}$/', $text ) || (int) $text < 1 || (int) $text > self::MAX_INCREMENT ) {
			return self::error(
				'perfson_increment_invalid',
				__( 'The increment must be a whole number from 1 to 100.', 'performant-sequential-order-numbers' ),
				'increment'
			);
		}
		return (int) $text;
	}

	/**
	 * Checks the next number: a whole number from 1 to 15 digits, at least the counter plus the increment.
	 *
	 * @param string|int $raw       The next number as entered.
	 * @param int        $last      The counter: the last number given.
	 * @param int        $increment The step, 1 to 100.
	 * @return int|WP_Error
	 */
	public static function next_number( $raw, int $last, int $increment = 1 ) {
		$text = trim( (string) $raw );
		if ( 1 !== preg_match( '/^[0-9]{1,' . self::MAX_NUMBER_DIGITS . '}$/', $text ) || (int) $text < 1 ) {
			return self::error(
				'perfson_next_number_invalid',
				__( 'The next number must be a whole number from 1 to 999999999999999.', 'performant-sequential-order-numbers' ),
				'next_number'
			);
		}
		$number = (int) $text;
		$lowest = $last + $increment;
		if ( $number < $lowest ) {
			return self::error( 'perfson_next_number_too_low', self::too_low_message( $number, $last, $increment ), 'next_number' );
		}
		return $number;
	}

	/**
	 * Checks the minimum digits: a whole number from 1 to 12.
	 *
	 * @param string|int $raw The minimum digits as entered.
	 * @return int|WP_Error
	 */
	public static function min_digits( $raw ) {
		$text = trim( (string) $raw );
		if ( 1 !== preg_match( '/^[0-9]{1,2}$/', $text ) || (int) $text < 1 || (int) $text > self::MAX_MIN_DIGITS ) {
			return self::error(
				'perfson_min_digits_invalid',
				__( 'Minimum digits must be a whole number from 1 to 12.', 'performant-sequential-order-numbers' ),
				'min_digits'
			);
		}
		return (int) $text;
	}

	/**
	 * Checks the reset: one of the fixed list.
	 *
	 * @param mixed $raw The value as sent.
	 * @return string|WP_Error
	 */
	public static function reset( $raw ) {
		if ( ! is_string( $raw ) || ! isset( self::RESET_NEEDS[ $raw ] ) ) {
			return self::error( 'perfson_reset_invalid', __( 'Choose a reset from the list.', 'performant-sequential-order-numbers' ), 'reset' );
		}
		return $raw;
	}

	/**
	 * Checks the start: a whole number from 1 to 15 digits, like the next number.
	 *
	 * @param mixed $raw The start as entered.
	 * @return int|WP_Error
	 */
	public static function reset_start( $raw ) {
		$text = is_int( $raw ) || is_string( $raw ) ? trim( (string) $raw ) : '';
		if ( 1 !== preg_match( '/^[0-9]{1,' . self::MAX_NUMBER_DIGITS . '}$/', $text ) || (int) $text < 1 ) {
			return self::error(
				'perfson_reset_start_invalid',
				__( 'The start must be a whole number from 1 to 999999999999999.', 'performant-sequential-order-numbers' ),
				'reset_start'
			);
		}
		return (int) $text;
	}

	/**
	 * Checks the reset against the date and the separator that will be saved (F15, SPEC §15 q10). The refusal
	 * names the field the owner changed: the reset if it changed, else the date or the separator.
	 *
	 * @param string $reset     The reset after the save.
	 * @param string $format    The date format after the save.
	 * @param string $separator The separator after the save.
	 * @param string $changed   The field to blame when the reset itself did not change: date_format or date_separator.
	 * @return true|WP_Error
	 */
	public static function reset_pair( string $reset, string $format, string $separator, string $changed = 'reset' ) {
		if ( 'none' === $reset || ! isset( self::RESET_NEEDS[ $reset ] ) ) {
			return true;
		}
		if ( ! in_array( $format, self::RESET_NEEDS[ $reset ], true ) ) {
			$reasons = array(
				'none'    => '',
				'yearly'  => __( 'A yearly reset needs the year in the date.', 'performant-sequential-order-numbers' ),
				'monthly' => __( 'A monthly reset needs the month in the date.', 'performant-sequential-order-numbers' ),
				'daily'   => __( 'A daily reset needs the day in the date.', 'performant-sequential-order-numbers' ),
			);
			return self::error( 'perfson_reset_needs_date', $reasons[ $reset ], 'reset' === $changed ? 'reset' : 'date_format' );
		}
		if ( '' === $separator ) {
			// Every separator is a non-digit, so date texts of different lengths can't run into the number (§6.2).
			return self::error(
				'perfson_reset_needs_separator',
				__( 'A reset needs a separator after the date.', 'performant-sequential-order-numbers' ),
				'reset' === $changed ? 'reset' : 'date_separator'
			);
		}
		return true;
	}

	/**
	 * The reason a next number is too low: the v0.1 words with a step of 1, F13's with a bigger step.
	 *
	 * @param int $number    The number entered.
	 * @param int $last      The counter.
	 * @param int $increment The step.
	 * @return string
	 */
	private static function too_low_message( int $number, int $last, int $increment ): string {
		if ( 1 === $increment ) {
			/* translators: 1: the number entered, 2: the lowest number that is accepted. */
			return sprintf( __( '%1$d or a higher number was already given. Enter %2$d or more.', 'performant-sequential-order-numbers' ), $number, $last + 1 );
		}
		if ( 0 === $last ) {
			/* translators: %d: the lowest number that is accepted. */
			return sprintf( __( 'Enter %d or more.', 'performant-sequential-order-numbers' ), $increment );
		}
		/* translators: 1: the number entered, 2: the lowest number that is accepted. */
		return sprintf( __( '%1$d or a higher number is already counted. Enter %2$d or more.', 'performant-sequential-order-numbers' ), $number, $last + $increment );
	}

	/**
	 * Builds the error in the shape the REST routes return (status 400 and the field).
	 *
	 * @param string $code    Machine code, prefixed perfson_.
	 * @param string $message Plain-words reason.
	 * @param string $field   The setting refused.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message, string $field ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
