<?php
/**
 * One process of ParallelTest: loads WordPress against the test database and numbers one order.
 *
 * Usage: php parallel-worker.php <order_id> <start_time> [<unix_timestamp>]. The optional timestamp is the
 * Assigner's clock (a test seam; time() when absent). Prints the outcome of assign() and the
 * milliseconds the counter row was held (an upper bound: from the first query after the counter UPDATE to the return of assign()).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.NamingConventions.PrefixAllGlobals -- A command line script, not plugin code.

$perfson_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';
require $perfson_dir . '/wp-tests-config.php';
require_once ABSPATH . 'wp-includes/plugin.php';

add_action(
	'muplugins_loaded',
	static function () {
		$woocommerce = dirname( __DIR__, 4 ) . '/woocommerce/woocommerce.php';
		require $woocommerce;
		require dirname( __DIR__, 3 ) . '/performant-sequential-order-numbers.php';
	}
);

$_SERVER['HTTP_HOST'] = WP_TESTS_DOMAIN;
require ABSPATH . 'wp-settings.php';

// Everyone starts at the same moment, so the processes meet at the counter.
$perfson_start = (float) $argv[2];
while ( microtime( true ) < $perfson_start ) {
	usleep( 200 );
}

// Measured here, never in product code.
$perfson_taken = null;
add_filter(
	'query',
	static function ( $query ) use ( &$perfson_taken ) {
		if ( null === $perfson_taken ) {
			$perfson_taken = false; // Armed by the counter UPDATE below.
		}
		if ( false === $perfson_taken && false !== strpos( $query, 'UPDATE' ) && false !== strpos( $query, 'perfson_last_number' ) ) {
			$perfson_taken = 0; // The next call is the first one after the UPDATE.
		} elseif ( 0 === $perfson_taken ) {
			$perfson_taken = microtime( true );
		}
		return $query;
	}
);

$perfson_order   = wc_get_order( (int) $argv[1] );
$perfson_clock   = isset( $argv[3] ) ? static function () use ( $argv ) {
	return (int) $argv[3];
} : null;
$perfson_outcome = ( new Performant\SequentialOrderNumbers\Assign\Assigner( null, null, $perfson_clock ) )->assign( $perfson_order );
$perfson_held    = $perfson_taken ? round( ( microtime( true ) - $perfson_taken ) * 1000, 1 ) : 0;
echo $perfson_outcome . ' ' . $perfson_held;
