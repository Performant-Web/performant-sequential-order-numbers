<?php
/**
 * Install, upgrade and deactivate (SPEC §14, CORE C12). Uninstall is uninstall.php.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers;

/**
 * Creates the options and the log table on each site, runs migrations, and schedules the nightly clean-up.
 */
final class Lifecycle {

	/**
	 * The schema version the code expects; raise it when the table or the options change.
	 */
	public const DB_VERSION = '1';

	public const CLEANUP_HOOK = 'perfson_log_cleanup';

	public const DB_VERSION_OPTION = 'perfson_db_version';

	public const COUNTER_OPTION = 'perfson_last_number';

	/**
	 * Options created at install when missing, with their defaults, not autoloaded. The counter is set apart (install()).
	 */
	private const DEFAULTS = array(
		'perfson_prefix'     => '',
		'perfson_min_digits' => 1,
		'perfson_keep_data'  => 0,
	);

	/**
	 * The meta key holding an order's number (SPEC §9 Data).
	 */
	private const NUMBER_META = '_perfson_number';

	/**
	 * Sites read per page when the plugin is network activated or deactivated.
	 */
	private const SITES_PER_PAGE = 100;

	/**
	 * Activation: set up this site, or each site when network activated.
	 *
	 * @param bool $network_wide Whether the plugin is being network activated.
	 */
	public static function activate( $network_wide = false ): void {
		self::on_each_site( (bool) $network_wide, array( self::class, 'install' ) );
	}

	/**
	 * Deactivation: removes the nightly clean-up and keeps all data (SPEC §14).
	 *
	 * @param bool $network_wide Whether the plugin is being network deactivated.
	 */
	public static function deactivate( $network_wide = false ): void {
		self::on_each_site(
			(bool) $network_wide,
			static function (): void {
				wp_clear_scheduled_hook( self::CLEANUP_HOOK );
			}
		);
	}

	/**
	 * Admin_init: installs or migrates this site when its schema is missing or older than the code's.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( self::DB_VERSION_OPTION, '' );
		if ( '' === $installed || version_compare( $installed, self::DB_VERSION, '<' ) ) {
			self::install();
		}
	}

	/**
	 * Set up the current site. Idempotent: it only adds what is missing.
	 */
	public static function install(): void {
		if ( false === get_option( self::COUNTER_OPTION ) ) {
			// After an uninstall without "keep", orders still hold their numbers: never start below them (Must never 2).
			add_option( self::COUNTER_OPTION, (string) self::highest_stored_number(), '', false );
		}
		foreach ( self::DEFAULTS as $name => $value ) {
			if ( false === get_option( $name ) ) {
				add_option( $name, $value, '', false );
			}
		}

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}

		// Written last, and only once the table is there, so a failed table is tried again on the next admin_init.
		// Autoloaded, unlike the others: admin_init reads it on every admin request, which must add no query (SPEC §10).
		if ( self::create_table() ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
		}
	}

	/**
	 * Wp_initialize_site: set up a new site when the plugin is active on the whole network.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function initialize_site( \WP_Site $site ): void {
		if ( ! self::is_network_active() ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Wp_uninitialize_site: drop a deleted site's log table. WordPress removes the site's options itself.
	 *
	 * @param \WP_Site $site The site being deleted.
	 */
	public static function uninitialize_site( \WP_Site $site ): void {
		global $wpdb;
		$table = (string) esc_sql( $wpdb->get_blog_prefix( (int) $site->blog_id ) . 'perfson_log' );
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table; a name can't be a placeholder.
	}

	/**
	 * This site's log table (C6, one per site).
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfson_log';
	}

	/**
	 * Create or update the log table with dbDelta, then check it exists (STANDARDS §5.1).
	 *
	 * @return bool Whether the table is there.
	 */
	private static function create_table(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table = self::table_name();
		// dbDelta's format: two spaces after PRIMARY KEY, one column or key per line.
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  logged_at datetime NOT NULL,
  event varchar(20) NOT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  label varchar(100) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  message varchar(255) NOT NULL,
  PRIMARY KEY  (id),
  KEY logged_at (logged_at)
) {$wpdb->get_charset_collate()};"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A schema check; caching it would hide a failure.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The highest number stored on any order of this site, HPOS and legacy storage; 0 when none.
	 */
	private static function highest_stored_number(): int {
		global $wpdb;
		$highest = 0;
		// WooCommerce's order meta table may not exist (legacy storage, never switched): its error is expected.
		$suppress = $wpdb->suppress_errors();
		foreach ( array( $wpdb->postmeta, $wpdb->prefix . 'wc_orders_meta' ) as $table ) {
			$table = (string) esc_sql( (string) $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Once, at install; the table name is ours to build.
			$max     = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM `{$table}` WHERE meta_key = %s", self::NUMBER_META ) );
			$highest = max( $highest, (int) $max );
		}
		$wpdb->suppress_errors( $suppress );
		return $highest;
	}

	/**
	 * Run a callback on this site, or on every site of the network when $network_wide.
	 *
	 * @param bool     $network_wide Whether to run on every site.
	 * @param callable $callback     Runs with the site switched in.
	 */
	private static function on_each_site( bool $network_wide, callable $callback ): void {
		if ( ! is_multisite() || ! $network_wide ) {
			$callback();
			return;
		}
		$page = 0;
		$full = true;
		while ( $full ) {
			$ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => self::SITES_PER_PAGE,
					'offset' => $page * self::SITES_PER_PAGE,
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				$callback();
				restore_current_blog();
			}
			$full = count( $ids ) === self::SITES_PER_PAGE;
			++$page;
		}
	}

	/**
	 * Whether the plugin is active on the whole network.
	 */
	private static function is_network_active(): bool {
		$plugins = get_site_option( 'active_sitewide_plugins', array() );
		return is_array( $plugins ) && isset( $plugins[ plugin_basename( PERFSON_FILE ) ] );
	}
}
