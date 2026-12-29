<?php
/**
 * Gives one order its number (SPEC §9, "How a number is given").
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Assign;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Counter\TooLongException;
use Performant\SequentialOrderNumbers\Counter\Transaction;
use Performant\SequentialOrderNumbers\Format\DateStamp;
use Performant\SequentialOrderNumbers\Format\Label;

/**
 * Takes a number and writes the two meta values in one transaction; any failure puts the number back.
 */
final class Assigner {

	const NUMBERED = 'numbered';
	const ALREADY  = 'already';
	const BUSY     = 'busy';
	const FAILED   = 'failed';
	const TOO_LONG = 'too_long';

	const NUMBER_META = '_perfson_number';
	const LABEL_META  = '_perfson_label';

	/**
	 * The counter.
	 *
	 * @var Counter
	 */
	private $counter;

	/**
	 * The transaction wrapper.
	 *
	 * @var Transaction
	 */
	private $transaction;

	/**
	 * Returns the Unix time the number is given at.
	 *
	 * @var \Closure
	 */
	private $now;

	/**
	 * Constructor.
	 *
	 * @param Counter|null     $counter     The counter; the default one when null.
	 * @param Transaction|null $transaction The transaction; one with the 5 second wait when null.
	 * @param \Closure|null    $now         Returns a Unix timestamp; time() when null (a test seam).
	 */
	public function __construct( ?Counter $counter = null, ?Transaction $transaction = null, ?\Closure $now = null ) {
		$this->now         = $now ?? static function (): int {
			return time();
		};
		$this->counter     = $counter ?? new Counter();
		$this->transaction = $transaction ?? new Transaction();
	}

	/**
	 * Numbers one order. Never throws.
	 *
	 * @param \WC_Order $order The order; the caller has already decided it may be numbered.
	 * @return string One of numbered, already, busy, failed, too_long.
	 * @throws \RuntimeException Never leaves this method: every failure inside is caught and answered with failed.
	 */
	public function assign( \WC_Order $order ): string {
		// Read before the transaction opens, with the prefix: the settings add no query inside it.
		// One query for any of them that is not cached, so an option a v0.2 site lacks costs none of its own (SPEC §10).
		wp_prime_option_caches( array( 'perfson_prefix', 'perfson_min_digits', 'perfson_suffix', 'perfson_increment', 'perfson_date_format', 'perfson_date_separator', 'perfson_reset', 'perfson_reset_start' ) );
		$prefix     = (string) get_option( 'perfson_prefix', '' );
		$min_digits = (int) get_option( 'perfson_min_digits', 1 );
		$suffix     = (string) get_option( 'perfson_suffix', '' );
		$increment  = (int) get_option( 'perfson_increment', 1 );
		$increment  = ( $increment < 1 || $increment > 100 ) ? 1 : $increment;
		// The date text is made here, before the transaction opens, even if the lock wait crosses midnight (F12).
		$format    = (string) get_option( 'perfson_date_format', 'none' );
		$separator = (string) get_option( 'perfson_date_separator', '' );
		$time      = (int) ( $this->now )();
		$date      = DateStamp::text( $format, $separator, $time );
		$reset     = (string) get_option( 'perfson_reset', 'none' );
		$start     = 'none' === $reset ? 1 : max( 1, (int) get_option( 'perfson_reset_start', 1 ) );
		$period    = DateStamp::period( $reset, $time );

		$started = false;
		try {
			$started = $this->transaction->begin();
			if ( ! $started ) {
				return self::FAILED;
			}
			$outcome = $this->write( $order, array( $prefix, $min_digits, $suffix, $date, $increment, $reset, $start, $period, $format, $separator ), $label, $number );
			if ( self::NUMBERED !== $outcome ) {
				$this->transaction->rollback();
				return $outcome;
			}
			if ( ! $this->transaction->commit() ) {
				throw new \RuntimeException( 'The order number could not be saved.' );
			}
		} catch ( TooLongException $e ) {
			$this->undo( $order, $started );
			return self::TOO_LONG;
		} catch ( \Throwable $e ) {
			$this->undo( $order, $started );
			return self::FAILED;
		}

		do_action( 'perfson_order_numbered', $order->get_id(), $number, $label );
		return self::NUMBERED;
	}

	/**
	 * Steps 3 to 6 of "How a number is given", inside the open transaction.
	 *
	 * @param \WC_Order         $order  The order.
	 * @param array<int, mixed> $parts  Prefix, minimum digits, suffix, date text, increment, reset, start, current period, date format, separator.
	 * @param string            $label  Set to the stored label.
	 * @param int|null          $number Set to the number taken.
	 * @return string numbered, already or busy.
	 * @throws \RuntimeException When the number meta was not stored.
	 */
	private function write( \WC_Order $order, array $parts, &$label, &$number ): string {
		$taken = $this->counter->take_in_period( (int) $parts[4], (string) $parts[5], (int) $parts[6], (string) $parts[7] );
		if ( null === $taken ) {
			return self::BUSY;
		}
		$number = $taken['number'];
		if ( '' !== $taken['period'] && Counter::compare( $taken['period'], (string) $parts[7] ) > 0 ) {
			// The clock is earlier than the stored period: its date is used, so no label repeats (F15).
			$start_time = DateStamp::period_start( $taken['period'] );
			$parts[3]   = null === $start_time ? $parts[3] : DateStamp::text( (string) $parts[8], (string) $parts[9], $start_time );
		}
		// After take(): only the counter's row lock puts two requests for one order in a line (F2).
		if ( $this->has_number( $order->get_id() ) ) {
			return self::ALREADY;
		}
		$label = (string) apply_filters( 'perfson_label', Label::build( $parts[0], $number, $parts[1], $parts[2], $parts[3] ), $number, $order );
		$order->update_meta_data( self::NUMBER_META, $number );
		$order->update_meta_data( self::LABEL_META, $label );
		$order->save_meta_data();
		// Another plugin can refuse a meta write without an error; a number not stored is put back (F3).
		if ( ! $this->was_stored( $order ) ) {
			throw new \RuntimeException( 'The order number was not stored.' );
		}
		return self::NUMBERED;
	}

	/**
	 * True when the number meta got a row id from the save. A refused write leaves it empty, with no query to find out.
	 *
	 * @param \WC_Order $order The order, just saved.
	 * @return bool
	 */
	private function was_stored( \WC_Order $order ): bool {
		// The stub gives get_meta() one parameter; WC_Data takes three.
		// phpcs:ignore Squiz.Commenting.InlineComment.InvalidEndChar
		// @phpstan-ignore arguments.count
		foreach ( $order->get_meta( self::NUMBER_META, false ) as $meta ) {
			$data = $meta->get_data();
			return ! empty( $data['id'] );
		}
		return false;
	}

	/**
	 * Locking read of the order's number from the meta table in use.
	 *
	 * @param int $order_id The order id.
	 * @return bool
	 */
	private function has_number( int $order_id ): bool {
		global $wpdb;
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$table  = $wpdb->prefix . 'wc_orders_meta';
			$column = 'order_id';
		} else {
			$table  = $wpdb->postmeta;
			$column = 'post_id';
		}
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT meta_key FROM %i WHERE %i = %d AND meta_key = %s LIMIT 1 FOR UPDATE', $table, $column, $order_id, self::NUMBER_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Rolls back and makes the order object match the database again.
	 *
	 * @param \WC_Order $order   The order.
	 * @param bool      $started True when the transaction began.
	 */
	private function undo( \WC_Order $order, bool $started ): void {
		try {
			if ( $started ) {
				$this->transaction->rollback();
			}
			$order->delete_meta_data( self::NUMBER_META );
			$order->delete_meta_data( self::LABEL_META );
			$order->read_meta_data( true );
		} catch ( \Throwable $e ) {
			return; // Nothing more can be done; the caller gets "failed" and retries.
		}
	}
}
