<?php
/**
 * Activation, migrations, deactivation and multisite set-up (SPEC §14, §11).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle. The log table is a real one, not the suite's temporary table, because the code checks it
 * with SHOW TABLES, which doesn't list temporary tables. A CREATE or DROP commits, so tear_down cleans up.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const OPTIONS = array( 'perfson_last_number', 'perfson_prefix', 'perfson_min_digits', 'perfson_keep_data', 'perfson_db_version' );

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	public function tear_down() {
		global $wpdb;
		parent::tear_down();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%'" );
		$wpdb->query( 'COMMIT' );
		// phpcs:enable
		wp_cache_flush();
	}

	public function test_activation_creates_the_options_autoload_off_and_the_table_with_its_key() {
		$this->drop_table();

		Lifecycle::activate();

		foreach ( self::OPTIONS as $name ) {
			$this->assertNotFalse( get_option( $name ), $name );
		}
		foreach ( array_diff( self::OPTIONS, array( 'perfson_db_version' ) ) as $name ) {
			$this->assertContains( $this->autoload( $name ), array( 'off', 'no' ), $name );
		}
		// Read on every admin request by admin_init, so autoloaded: no added query on admin screens (SPEC §10).
		$this->assertContains( $this->autoload( 'perfson_db_version' ), array( 'on', 'yes' ) );
		$this->assertSame( '0', get_option( 'perfson_last_number' ) );
		$this->assertSame( '', get_option( 'perfson_prefix' ) );
		$this->assertSame( '1', (string) get_option( 'perfson_min_digits' ) );
		$this->assertSame( '0', (string) get_option( 'perfson_keep_data' ) );
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfson_db_version' ) );
		$this->assertTrue( $this->table_exists() );
		$this->assertContains( 'logged_at', $this->index_names() );
	}

	public function test_a_fresh_install_writes_db_version_2() {
		$this->drop_table();

		Lifecycle::activate();

		$this->assertSame( '2', get_option( 'perfson_db_version' ) );
	}

	public function test_activation_starts_the_counter_at_the_highest_number_on_a_legacy_order() {
		$this->ensure_table();
		$order_id = self::factory()->post->create( array( 'post_type' => 'shop_order' ) );
		add_post_meta( $order_id, '_perfson_number', '1050' );

		Lifecycle::activate();

		$this->assertSame( '1050', get_option( 'perfson_last_number' ) );
	}

	public function test_activation_starts_the_counter_at_the_highest_number_on_an_hpos_order() {
		global $wpdb;
		$table = $wpdb->prefix . 'wc_orders_meta';
		if ( ! function_exists( 'wc_get_container' ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		// WooCommerce's order tables, as temporary tables (the suite's way): its install doesn't create them.
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		$this->ensure_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->insert(
			$table,
			array(
				'order_id'   => 987654,
				'meta_key'   => '_perfson_number',
				'meta_value' => '1050',
			)
		);
		// phpcs:enable

		Lifecycle::activate();

		$this->assertSame( '1050', get_option( 'perfson_last_number' ) );
	}

	public function test_activation_keeps_an_existing_counter() {
		$this->ensure_table();
		$order_id = self::factory()->post->create( array( 'post_type' => 'shop_order' ) );
		add_post_meta( $order_id, '_perfson_number', '1050' );
		add_option( 'perfson_last_number', '1060', '', false );

		Lifecycle::activate();

		$this->assertSame( '1060', get_option( 'perfson_last_number' ) );
	}

	public function test_activating_twice_changes_nothing_and_schedules_the_cleanup_once() {
		Lifecycle::activate();
		$before = $this->our_options();
		Lifecycle::activate();

		$this->assertSame( $before, $this->our_options() );
		$this->assertSame( 1, $this->cleanup_event_count() );
	}

	public function test_a_failed_table_check_leaves_the_version_unset() {
		$this->drop_table();
		$no_create = static function ( $query ) {
			return str_contains( (string) $query, 'CREATE TABLE' ) ? 'SELECT 1' : $query;
		};
		add_filter( 'query', $no_create );

		Lifecycle::activate();
		remove_filter( 'query', $no_create );

		$this->assertFalse( get_option( 'perfson_db_version' ) );
		$this->assertFalse( $this->table_exists() );

		// The next admin_init tries again.
		Lifecycle::maybe_upgrade();
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfson_db_version' ) );
	}

	public function test_admin_init_installs_a_site_without_a_version() {
		$this->assertSame( 10, has_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) ) );
		Lifecycle::maybe_upgrade();
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfson_db_version' ) );
	}

	public function test_deactivation_clears_the_cleanup_and_keeps_the_data() {
		Lifecycle::activate();
		$before = $this->our_options();

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( Lifecycle::CLEANUP_HOOK ) );
		$this->assertSame( $before, $this->our_options() );
		$this->assertTrue( $this->table_exists() );
	}

	public function test_network_activation_sets_up_each_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_id = self::factory()->blog->create();

		Lifecycle::activate( true );

		foreach ( array( get_current_blog_id(), $site_id ) as $id ) {
			switch_to_blog( $id );
			$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfson_db_version' ), "site {$id}" );
			$this->assertTrue( $this->table_exists(), "site {$id}" );
			restore_current_blog();
		}
		wp_delete_site( $site_id );
	}

	public function test_a_new_site_is_set_up_and_a_deleted_site_loses_its_table() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$network_plugins = get_site_option( 'active_sitewide_plugins', array() );
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFSON_FILE ) => time() ) + (array) $network_plugins );

		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		$this->assertSame( Lifecycle::DB_VERSION, get_option( 'perfson_db_version' ) );
		$this->assertTrue( $this->table_exists() );
		$table = Lifecycle::table_name();
		restore_current_blog();

		wp_delete_site( $site_id );
		update_site_option( 'active_sitewide_plugins', $network_plugins );

		$this->assertFalse( $this->table_exists( $table ) );
	}

	private function ensure_table(): void {
		if ( ! $this->table_exists() ) {
			Lifecycle::install();
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_clear_scheduled_hook( Lifecycle::CLEANUP_HOOK );
			wp_cache_flush();
		}
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . Lifecycle::table_name() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	private function table_exists( string $table = '' ): bool {
		global $wpdb;
		$table = '' === $table ? Lifecycle::table_name() : $table;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function index_names(): array {
		global $wpdb;
		return $wpdb->get_col( 'SHOW INDEX FROM ' . Lifecycle::table_name(), 2 ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	private function autoload( string $name ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function our_options(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%' ORDER BY option_name", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function cleanup_event_count(): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks[ Lifecycle::CLEANUP_HOOK ] ) ? count( $hooks[ Lifecycle::CLEANUP_HOOK ] ) : 0;
		}
		return $count;
	}
}
