<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfson_like  = '%' . $wpdb->esc_like( 'perfson' ) . '%';
$perfson_found = array();
$perfson_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfson_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfson_found[] = $where . ':' . $name;
	}
};

$perfson_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfson_sites as $perfson_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfson_site );
	}
	$perfson_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfson_like ) );
	$perfson_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfson_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfson_hooks ) {
		foreach ( array_keys( (array) $perfson_hooks ) as $perfson_hook ) {
			if ( false !== strpos( (string) $perfson_hook, 'perfson' ) ) {
				$perfson_found[] = 'cron:' . $perfson_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfson_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfson' ) . '%' ) );
	$perfson_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfson_groups ) ) ) ) {
		$perfson_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfson_groups} WHERE slug LIKE %s", $perfson_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfson_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfson_like ) );
}
$perfson_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfson_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfson*' ) as $perfson_path ) {
	$perfson_found[] = 'uploads:' . basename( (string) $perfson_path );
}

$perfson_found = array_values( array_unique( $perfson_found ) );
sort( $perfson_found );
echo wp_json_encode( $perfson_found );
