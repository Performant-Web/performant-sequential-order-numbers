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

	/**
	 * The period a reset compares (F15): the year, month or day at the moment given, in the site's timezone.
	 *
	 * @param string $reset     One of Rules::RESETS.
	 * @param int    $timestamp Unix timestamp.
	 * @return string E.g. 2026, 202612 or 20261228; empty for none.
	 */
	public static function period( string $reset, int $timestamp ): string {
		$formats = array(
			'yearly'  => 'Y',
			'monthly' => 'Ym',
			'daily'   => 'Ymd',
		);
		return isset( $formats[ $reset ] ) ? (string) wp_date( $formats[ $reset ], $timestamp ) : '';
	}

	/**
	 * The first moment of a stored period (year, month or day), in the site's timezone, for the date text of an
	 * earlier clock (F15).
	 *
	 * @param string $period E.g. 2027, 202701 or 20270105.
	 * @return int|null Unix timestamp, or null when the text is not a period.
	 */
	public static function period_start( string $period ): ?int {
		if ( ! preg_match( '/^(\d{4})(\d{2})?(\d{2})?$/', $period, $m ) ) {
			return null;
		}
		$date = sprintf( '%04d-%02d-%02d 00:00:00', (int) $m[1], isset( $m[2] ) ? max( 1, (int) $m[2] ) : 1, isset( $m[3] ) ? max( 1, (int) $m[3] ) : 1 );
		$time = date_create_immutable( $date, wp_timezone() );
		return $time ? $time->getTimestamp() : null;
	}
}
