<?php
/**
 * The event log (the plugin's copy of CORE C6).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Log;

use Performant\SequentialOrderNumbers\Lifecycle;

/**
 * Writes and reads log lines in the perfson_log table, and trims it nightly by age and by row count (STANDARDS N8).
 */
final class EventLog {

	/**
	 * Lines older than this many days are removed.
	 */
	public const RETENTION_DAYS = 365;

	/**
	 * At most this many lines are kept.
	 */
	public const MAX_ROWS = 5000;

	/**
	 * Rows removed per DELETE.
	 */
	public const BATCH_SIZE = 500;

	/**
	 * Seconds of work per clean-up run; the next night continues (SPEC §10).
	 */
	public const TIME_LIMIT = 20;

	/**
	 * Hook the nightly clean-up.
	 */
	public static function init(): void {
		add_action( Lifecycle::CLEANUP_HOOK, array( self::class, 'run_cleanup' ) );
	}

	/**
	 * The scheduled event's callback. WordPress passes no argument; the time is read here.
	 */
	public static function run_cleanup(): void {
		( new self() )->cleanup();
	}

	/**
	 * Write one line.
	 *
	 * @param string $event    Short key, at most 20 characters.
	 * @param string $message  The finished, translated sentence; cut to 255 characters.
	 * @param int    $order_id The order, or 0.
	 * @param string $label    The order's label, or empty.
	 * @param int    $user_id  The user, or 0. Never a name or an email.
	 * @return bool Whether the line was stored.
	 */
	public function record( string $event, string $message, int $order_id = 0, string $label = '', int $user_id = 0 ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors();
		$result   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table.
			Lifecycle::table_name(),
			array(
				'logged_at' => gmdate( 'Y-m-d H:i:s' ),
				'event'     => mb_substr( $event, 0, 20 ),
				'order_id'  => max( 0, $order_id ),
				'label'     => mb_substr( $label, 0, 100 ),
				'user_id'   => max( 0, $user_id ),
				'message'   => mb_substr( $message, 0, 255 ),
			),
			array( '%s', '%s', '%d', '%s', '%d', '%s' )
		);
		$wpdb->suppress_errors( $suppress );
		return false !== $result && $result > 0;
	}

	/**
	 * The newest lines, newest first.
	 *
	 * @param int    $limit How many.
	 * @param string $event Only lines with this event key; all lines when empty.
	 * @return array<int, array<string, mixed>> Rows with id, logged_at, event, order_id, label, user_id, message.
	 */
	public function recent( int $limit = 20, string $event = '' ): array {
		global $wpdb;
		$table    = (string) esc_sql( Lifecycle::table_name() );
		$suppress = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; its name can't be a placeholder.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, logged_at, event, order_id, label, user_id, message FROM `{$table}` WHERE ( %s = '' OR event = %s ) ORDER BY id DESC LIMIT %d", $event, $event, max( 1, $limit ) ), ARRAY_A );
		$wpdb->suppress_errors( $suppress );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Remove lines older than the retention, then the oldest ones beyond the row cap, in batches.
	 *
	 * @param int|null $now Unix time to measure from; now when null.
	 */
	public function cleanup( ?int $now = null ): void {
		global $wpdb;
		$now      = $now ?? time();
		$deadline = microtime( true ) + self::TIME_LIMIT;
		$table    = (string) esc_sql( Lifecycle::table_name() );
		$cutoff   = gmdate( 'Y-m-d H:i:s', $now - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$suppress = $wpdb->suppress_errors();

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE logged_at < %s ORDER BY id ASC LIMIT %d", $cutoff, self::BATCH_SIZE ) );
		} while ( is_int( $deleted ) && self::BATCH_SIZE === $deleted && microtime( true ) < $deadline );

		if ( is_int( $deleted ) && microtime( true ) < $deadline ) {
			$this->trim_to_cap( $table, $deadline );
		}
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Remove the oldest lines until MAX_ROWS remain, or the deadline passes.
	 *
	 * @param string $table    The escaped table name.
	 * @param float  $deadline Microtime to stop at.
	 */
	private function trim_to_cap( string $table, float $deadline ): void {
		global $wpdb;
		// %i takes the identifier escaped, which Plugin Check needs to see; the name stays our own table.
		$excess = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) - self::MAX_ROWS; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table, counted once per trim.
		while ( $excess > 0 && microtime( true ) < $deadline ) {
			$batch = min( self::BATCH_SIZE, $excess );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table.
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i ORDER BY id ASC LIMIT %d', $table, $batch ) );
			if ( ! is_int( $deleted ) || $deleted < 1 ) {
				return;
			}
			$excess -= $deleted;
		}
	}
}
