<?php
/**
 * The last-number counter.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Counter;

use Performant\SequentialOrderNumbers\Format\DateStamp;

/**
 * Takes the next number atomically and raises the counter only upward (SPEC §9, F6).
 *
 * Plain SQL on the options table: the object cache must never decide a number.
 */
final class Counter {

	const OPTION        = 'perfson_last_number';
	const PERIOD_OPTION = 'perfson_counter_period';
	const RESET_OPTION  = 'perfson_reset';
	const START_OPTION  = 'perfson_reset_start';
	const MAX           = 999999999999999;

	/**
	 * Takes the next number. Call inside a Transaction: the UPDATE holds the row lock until commit.
	 *
	 * @param int $increment How much the counter goes up, 1 to 100.
	 * @return int|null The number, or null when the lock wait limit passed.
	 * @throws \InvalidArgumentException When the increment is outside 1 to 100.
	 * @throws TooLongException When the counter plus the increment is longer than 15 digits.
	 * @throws \RuntimeException When the counter row is missing or the database fails.
	 */
	public function take( int $increment = 1 ): ?int {
		$taken = $this->take_with_reset( $increment );
		return null === $taken ? null : $taken['number'];
	}

	/**
	 * Takes the next number and, in the same SELECT under the row lock, reads the reset settings. A site with no
	 * reset options stored (v0.2) then pays no query of its own for them (SPEC §10, F15).
	 *
	 * @param int $increment How much the counter goes up, 1 to 100.
	 * @return array{number: int, reset: string, start: int}|null Null when the lock wait limit passed.
	 * @throws \InvalidArgumentException When the increment is outside 1 to 100.
	 * @throws TooLongException When the counter plus the increment is longer than 15 digits.
	 * @throws \RuntimeException When the counter row is missing or the database fails.
	 */
	private function take_with_reset( int $increment ): ?array {
		global $wpdb;
		if ( $increment < 1 || $increment > 100 ) {
			throw new \InvalidArgumentException( 'The increment must be from 1 to 100.' );
		}
		$this->forget();
		$suppress = $wpdb->suppress_errors( true );
		try {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + %d WHERE option_name = %s AND CAST(option_value AS UNSIGNED) + %d <= %d', $wpdb->options, $increment, self::OPTION, $increment, self::MAX ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$error   = $wpdb->last_error;
			$rows    = ( false === $changed || 0 === $changed ) ? array() : $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name IN (%s, %s, %s)', $wpdb->options, self::OPTION, self::RESET_OPTION, self::START_OPTION ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} finally {
			$wpdb->suppress_errors( $suppress );
		}
		$this->forget();

		if ( false === $changed ) {
			if ( false !== stripos( $error, 'lock wait timeout' ) ) {
				return null;
			}
			throw new \RuntimeException( 'Could not take the next order number: ' . esc_html( $error ) );
		}
		if ( 0 === $changed && null !== $this->stored() ) {
			// Not changed but the row is there: the number would be too long.
			throw new TooLongException( 'The next order number is too long.' );
		}
		$values = array_column( is_array( $rows ) ? $rows : array(), 'option_value', 'option_name' );
		if ( 0 === $changed || ! isset( $values[ self::OPTION ] ) ) {
			throw new \RuntimeException( 'The order number counter is missing.' );
		}
		$reset = isset( $values[ self::RESET_OPTION ] ) ? maybe_unserialize( $values[ self::RESET_OPTION ] ) : 'none';
		$start = isset( $values[ self::START_OPTION ] ) ? maybe_unserialize( $values[ self::START_OPTION ] ) : 1;
		return array(
			'number' => (int) $values[ self::OPTION ],
			'reset'  => is_string( $reset ) ? $reset : 'none',
			'start'  => min( max( 1, is_numeric( $start ) ? (int) $start : 1 ), self::MAX ),
		);
	}

	/**
	 * The decision at a reset, pure (SPEC F15, §9 v0.3). Periods are compared at the shorter length, so a reset
	 * changed without a save (WP-CLI) cuts the longer one.
	 *
	 * @param int    $last           The counter before this number.
	 * @param int    $increment      The increment.
	 * @param string $reset          none, yearly, monthly or daily.
	 * @param int    $start          The start number.
	 * @param string $stored_period  The stored period; empty when none was stored.
	 * @param string $current_period The period of the clock now.
	 * @return array{number: int, period: string} The number to give and the period to store.
	 */
	public static function next( int $last, int $increment, string $reset, int $start, string $stored_period, string $current_period ): array {
		if ( 'none' === $reset || '' === $current_period ) {
			return array(
				'number' => $last + $increment,
				'period' => $stored_period,
			);
		}
		if ( '' === $stored_period || self::compare( $stored_period, $current_period ) < 0 ) {
			return array(
				'number' => $start,
				'period' => $current_period,
			);
		}
		return array(
			'number' => $last + $increment,
			'period' => $stored_period,
		);
	}

	/**
	 * Compares two periods as text at the shorter length.
	 *
	 * @param string $a A period.
	 * @param string $b A period.
	 * @return int Negative when $a is earlier, 0 when the same, positive when later.
	 */
	public static function compare( string $a, string $b ): int {
		$length = min( strlen( $a ), strlen( $b ) );
		return strcmp( substr( $a, 0, $length ), substr( $b, 0, $length ) );
	}

	/**
	 * Takes the next number and settles the period, in the open transaction, under the counter's row lock. The reset
	 * and its start are read with the counter (SPEC §9 v0.3); the period only when a reset is on (F15).
	 *
	 * @param int $increment How much the counter goes up, 1 to 100.
	 * @param int $time      The clock, read by the caller before the transaction opened (F12).
	 * @return array{number: int, period: string, current: string}|null Null when the lock wait limit passed. The
	 *         periods are empty with reset none; current is the clock's period.
	 * @throws \InvalidArgumentException When the increment is outside 1 to 100.
	 * @throws TooLongException When the number would be longer than 15 digits.
	 * @throws \RuntimeException When the counter row is missing or the database fails.
	 */
	public function take_in_period( int $increment, int $time ): ?array {
		$taken = $this->take_with_reset( $increment );
		if ( null === $taken ) {
			return null;
		}
		$current = DateStamp::period( $taken['reset'], $time );
		if ( 'none' === $taken['reset'] || '' === $current ) {
			return array(
				'number'  => $taken['number'],
				'period'  => '',
				'current' => '',
			);
		}
		$stored   = $this->stored_period();
		$decision = self::next( $taken['number'] - $increment, $increment, $taken['reset'], $taken['start'], $stored, $current );
		if ( $decision['number'] !== $taken['number'] ) {
			$this->set_counter( $decision['number'] );
		}
		if ( $decision['period'] !== $stored ) {
			$this->write_period( $decision['period'] );
		}
		return $decision + array( 'current' => $current );
	}

	/**
	 * The stored period, read from the table (never the cache), under the counter's lock.
	 *
	 * @return string
	 */
	private function stored_period(): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::PERIOD_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Sets the counter to the start number at a reset.
	 *
	 * @param int $number The start number.
	 * @throws \RuntimeException When the database fails.
	 */
	private function set_counter( int $number ): void {
		global $wpdb;
		$this->forget();
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %d WHERE option_name = %s', $wpdb->options, $number, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->forget();
		if ( false === $changed ) {
			throw new \RuntimeException( 'Could not reset the order number counter.' );
		}
	}

	/**
	 * Writes the period in one statement, creating the row when missing.
	 *
	 * @param string $period The period text.
	 * @throws \RuntimeException When the database fails.
	 */
	private function write_period( string $period ): void {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s) ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = VALUES(autoload)', $wpdb->options, self::PERIOD_OPTION, $period, 'no' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::PERIOD_OPTION, 'options' );
		// Only our own key leaves the caches: dropping notoptions or alloptions whole costs other reads a query (SPEC §10).
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ self::PERIOD_OPTION ] ) ) {
			unset( $missing[ self::PERIOD_OPTION ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && array_key_exists( self::PERIOD_OPTION, $all ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
		if ( false === $done ) {
			throw new \RuntimeException( 'Could not store the order number period.' );
		}
	}

	/**
	 * The raw counter row, or null when it is missing.
	 *
	 * @return string|null
	 */
	private function stored(): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The counter as stored; 0 when the row is missing.
	 *
	 * @return int
	 */
	public function last(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT CAST(option_value AS UNSIGNED) FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Raises the counter to $last, only if that is higher than what is stored.
	 *
	 * @param int $last New value, 0 to 999999999999999.
	 * @return bool True only when the counter changed.
	 * @throws \InvalidArgumentException When $last is outside the range.
	 */
	public function raise_to( int $last ): bool {
		global $wpdb;
		if ( $last < 0 || $last > self::MAX ) {
			throw new \InvalidArgumentException( 'The counter must be from 0 to 999999999999999.' );
		}
		$this->forget();
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %d WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d', $wpdb->options, $last, self::OPTION, $last ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->forget();
		return 1 === $changed;
	}

	/**
	 * Drops the cached copy of the option.
	 */
	private function forget(): void {
		wp_cache_delete( self::OPTION, 'options' );
	}
}
