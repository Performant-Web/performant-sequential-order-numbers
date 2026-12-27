<?php
/**
 * The label the next order would get, for the settings screen (SPEC F14).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Format;

use Performant\SequentialOrderNumbers\Counter\Counter;

/**
 * Built by Label with the same code as a real number. No database, no counter write, no perfson_label filter
 * (its callbacks receive an order and there is none).
 */
final class Preview {

	/**
	 * The next label, or null when the next number passes the counter's limit.
	 *
	 * @param array<string, mixed> $settings prefix, suffix, min_digits, date_format, date_separator, increment, optional next_number.
	 * @param int                  $last     The counter the caller already read.
	 * @param int                  $now      Unix timestamp used for the date.
	 * @return string|null
	 */
	public static function label( array $settings, int $last, int $now ): ?string {
		$next = isset( $settings['next_number'] ) ? (int) $settings['next_number'] : $last + (int) $settings['increment'];
		if ( $next > Counter::MAX ) {
			return null;
		}
		return Label::build(
			(string) $settings['prefix'],
			$next,
			(int) $settings['min_digits'],
			(string) $settings['suffix'],
			DateStamp::text( (string) $settings['date_format'], (string) $settings['date_separator'], $now )
		);
	}
}
