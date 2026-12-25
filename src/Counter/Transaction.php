<?php
/**
 * The database transaction around taking a number.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Counter;

/**
 * Starts, commits and rolls back a transaction, with a short lock wait limit for the session.
 */
final class Transaction {

	/**
	 * Seconds to wait for the counter's row lock.
	 *
	 * @var int
	 */
	private $wait_seconds;

	/**
	 * Constructor.
	 *
	 * @param int $wait_seconds Seconds to wait for a lock before giving up.
	 */
	public function __construct( int $wait_seconds = 5 ) {
		$this->wait_seconds = max( 1, $wait_seconds );
	}

	/**
	 * Saves the session's wait limit, sets ours and starts the transaction.
	 *
	 * @return bool False when the database reported an error.
	 */
	public function begin(): bool {
		global $wpdb;
		$set = $wpdb->query( sprintf( 'SET @perfson_wait = @@SESSION.innodb_lock_wait_timeout, SESSION innodb_lock_wait_timeout = %d', $this->wait_seconds ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- A session setting, an integer.
		return false !== $set && false !== $wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Commits, then restores the wait limit.
	 *
	 * @return bool False when the commit failed.
	 */
	public function commit(): bool {
		return $this->finish( 'COMMIT' );
	}

	/**
	 * Rolls back (which also restores the counter), then restores the wait limit.
	 *
	 * @return bool False when the rollback failed.
	 */
	public function rollback(): bool {
		return $this->finish( 'ROLLBACK' );
	}

	/**
	 * Ends the transaction; the wait limit is restored even when that fails.
	 *
	 * @param string $statement COMMIT or ROLLBACK.
	 * @return bool
	 */
	private function finish( string $statement ): bool {
		global $wpdb;
		try {
			$ended = false !== $wpdb->query( $statement ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- A fixed keyword.
		} finally {
			$restored = $wpdb->query( 'SET SESSION innodb_lock_wait_timeout = @perfson_wait' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $ended && false !== $restored;
	}
}
