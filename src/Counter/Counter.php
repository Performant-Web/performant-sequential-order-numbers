<?php
/**
 * The last-number counter.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Counter;

/**
 * Takes the next number atomically and raises the counter only upward (SPEC §9, F6).
 *
 * Plain SQL on the options table: the object cache must never decide a number.
 */
final class Counter {

	const OPTION = 'perfson_last_number';
	const MAX    = 999999999999999;

	/**
	 * Takes the next number. Call inside a Transaction: the UPDATE holds the row lock until commit.
	 *
	 * @return int|null The number, or null when the lock wait limit passed.
	 * @throws \RuntimeException When the counter row is missing or the database fails.
	 */
	public function take(): ?int {
		global $wpdb;
		$this->forget();
		$suppress = $wpdb->suppress_errors( true );
		try {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s', $wpdb->options, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$error   = $wpdb->last_error;
			$value   = ( false === $changed || 0 === $changed ) ? null : $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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
		if ( 0 === $changed || null === $value ) {
			throw new \RuntimeException( 'The order number counter is missing.' );
		}
		return (int) $value;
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
