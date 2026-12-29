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
	 * @param array<string, mixed> $settings prefix, suffix, min_digits, date_format, date_separator, increment, optional next_number, reset, reset_start, period (the stored one).
	 * @param int                  $last     The counter the caller already read.
	 * @param int                  $now      Unix timestamp used for the date.
	 * @return string|null
	 */
	public static function label( array $settings, int $last, int $now ): ?string {
		$next = self::next( $settings, $last, $now );
		if ( $next['number'] > Counter::MAX ) {
			return null;
		}
		return Label::build(
			(string) $settings['prefix'],
			$next['number'],
			(int) $settings['min_digits'],
			(string) $settings['suffix'],
			DateStamp::text( (string) $settings['date_format'], (string) $settings['date_separator'], $next['time'] )
		);
	}

	/**
	 * The number the next order would get and the moment its date text is made from: the same decision as the
	 * counter's, with nothing written (F15). A typed next number applies as saving it does (it writes the
	 * current period).
	 *
	 * @param array<string, mixed> $settings As label().
	 * @param int                  $last     The counter.
	 * @param int                  $now      Unix timestamp.
	 * @return array{number: int, time: int}
	 */
	public static function next( array $settings, int $last, int $now ): array {
		if ( isset( $settings['next_number'] ) ) {
			return array(
				'number' => (int) $settings['next_number'],
				'time'   => $now,
			);
		}
		$reset    = (string) ( $settings['reset'] ?? 'none' );
		$stored   = (string) ( $settings['period'] ?? '' );
		$current  = DateStamp::period( $reset, $now );
		$start    = min( max( 1, (int) ( $settings['reset_start'] ?? 1 ) ), Counter::MAX );
		$decision = Counter::next( $last, (int) $settings['increment'], $reset, $start, $stored, $current );
		$time     = $now;
		if ( '' !== $decision['period'] && Counter::compare( $decision['period'], $current ) > 0 ) {
			// The clock is earlier than the stored period: its date is used, as the Assigner does.
			$time = DateStamp::period_start( $decision['period'] ) ?? $now;
		}
		return array(
			'number' => $decision['number'],
			'time'   => $time,
		);
	}
}
