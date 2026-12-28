<?php
/**
 * Uninstall, on each site of a network (SPEC §9 Data, §14).
 *
 * Always removes the "keep" choice, the schema version, the nightly clean-up and our Action Scheduler actions.
 * Unless "keep" is ticked, also removes the counter, the prefix, the minimum digits, the suffix, date format, separator, increment, the reset rule, reset start, the counter period and the log table.
 * Never removes the number and label stored on orders (Must never 8).
 *
 * @package Performant\SequentialOrderNumbers
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here. The plugin isn't loaded.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$perfson_uninstall_site = static function () {
	global $wpdb;

	$perfson_keep = (bool) get_option( 'perfson_keep_data' );

	delete_option( 'perfson_keep_data' );
	delete_option( 'perfson_db_version' );
	wp_clear_scheduled_hook( 'perfson_log_cleanup' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'perfson' );
	}

	if ( $perfson_keep ) {
		return;
	}
	delete_option( 'perfson_last_number' );
	delete_option( 'perfson_prefix' );
	delete_option( 'perfson_min_digits' );
	delete_option( 'perfson_suffix' );
	delete_option( 'perfson_date_format' );
	delete_option( 'perfson_date_separator' );
	delete_option( 'perfson_increment' );
	delete_option( 'perfson_reset' );
	delete_option( 'perfson_reset_start' );
	delete_option( 'perfson_counter_period' );
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}perfson_log`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; a name can't be a placeholder.
};

if ( ! is_multisite() ) {
	$perfson_uninstall_site();
	return;
}

$perfson_page = 0;
$perfson_full = true;
while ( $perfson_full ) {
	$perfson_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 100,
			'offset' => $perfson_page * 100,
		)
	);
	foreach ( $perfson_ids as $perfson_id ) {
		switch_to_blog( (int) $perfson_id );
		$perfson_uninstall_site();
		restore_current_blog();
	}
	$perfson_full = 100 === count( $perfson_ids );
	++$perfson_page;
}
