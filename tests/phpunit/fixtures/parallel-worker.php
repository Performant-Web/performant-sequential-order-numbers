<?php
/**
 * One process of ParallelTest: loads WordPress against the test database and numbers one order.
 *
 * Usage: php parallel-worker.php <order_id> <start_time>. Prints the outcome of assign().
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

$perfson_order = wc_get_order( (int) $argv[1] );
echo ( new Performant\SequentialOrderNumbers\Assign\Assigner() )->assign( $perfson_order );
