<?php
/**
 * The date text between the prefix and the number (SPEC F12).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Format;

use Performant\SequentialOrderNumbers\Settings\Rules;

/**
 * Pure apart from wp_date(): no database. The date is the site's local date at the moment given.
 */
final class DateStamp {

	/**
	 * The date and its separator, or an empty string for none.
	 *
	 * @param string $format    One of Rules::DATE_FORMATS, or none.
	 * @param string $separator The separator after the date; ignored when there is no date.
	 * @param int    $timestamp Unix timestamp of the moment the number is given.
	 * @return string
	 */
	public static function text( string $format, string $separator, int $timestamp ): string {
		if ( ! in_array( $format, Rules::DATE_FORMATS, true ) ) {
			return '';
		}
		return wp_date( $format, $timestamp ) . $separator;
	}
}
