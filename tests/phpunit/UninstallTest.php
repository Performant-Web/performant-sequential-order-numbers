<?php
/**
 * Uninstall removes what SPEC §9 Data says, and never the numbers on orders (Must never 8).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers uninstall.php. Its DROP TABLE commits, so tear_down removes the test order and our options.
 */
class UninstallTest extends WP_UnitTestCase {

	/**
	 * The order holding a number.
	 *
	 * @var int
	 */
	private int $order_id = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( PERFSON_FILE ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, as uninstall_plugin() defines it.
		}

		Lifecycle::activate();
		$this->order_id = self::factory()->post->create( array( 'post_type' => 'shop_order' ) );
		add_post_meta( $this->order_id, '_perfson_number', '1050' );
		add_post_meta( $this->order_id, '_perfson_label', 'INV-1050' );
		update_option( 'perfson_last_number', '1050' );
		update_option( 'perfson_prefix', 'INV-' );
		update_option( 'perfson_min_digits', '4' );
		update_option( 'perfson_suffix', '-W' );
		update_option( 'perfson_date_format', 'Ym' );
		update_option( 'perfson_date_separator', '/' );
		update_option( 'perfson_increment', '5' );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + HOUR_IN_SECONDS, 'perfson_retry_number', array( $this->order_id ), 'perfson' );
		}
	}

	public function tear_down() {
		global $wpdb;
		parent::tear_down();
		wp_delete_post( $this->order_id, true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%'" );
		$wpdb->query( 'COMMIT' );
		// phpcs:enable
		wp_clear_scheduled_hook( Lifecycle::CLEANUP_HOOK );
		wp_cache_flush();
	}

	public function test_without_keep_everything_but_the_order_numbers_goes() {
		$this->uninstall();

		global $wpdb;
		$left = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array(), $left );
		$this->assertFalse( $this->table_exists() );
		$this->assert_always_removed();
		$this->assert_order_meta_unchanged();
	}

	public function test_with_keep_the_settings_counter_and_log_stay() {
		update_option( 'perfson_keep_data', 1 );

		$this->uninstall();

		$this->assertSame( '1050', get_option( 'perfson_last_number' ) );
		$this->assertSame( 'INV-', get_option( 'perfson_prefix' ) );
		$this->assertSame( '4', get_option( 'perfson_min_digits' ) );
		$this->assertSame( '-W', get_option( 'perfson_suffix' ) );
		$this->assertSame( 'Ym', get_option( 'perfson_date_format' ) );
		$this->assertSame( '/', get_option( 'perfson_date_separator' ) );
		$this->assertSame( '5', get_option( 'perfson_increment' ) );
		$this->assertTrue( $this->table_exists() );
		$this->assertFalse( get_option( 'perfson_keep_data' ) );
		$this->assertFalse( get_option( 'perfson_db_version' ) );
		$this->assert_always_removed();
		$this->assert_order_meta_unchanged();
	}

	public function test_the_pending_retry_is_cancelled_with_and_without_keep() {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			$this->markTestSkipped( 'Action Scheduler is not loaded.' );
		}
		foreach ( array( 0, 1 ) as $keep ) {
			update_option( 'perfson_keep_data', $keep );
			as_unschedule_all_actions( '', array(), 'perfson' );
			as_schedule_single_action( time() + HOUR_IN_SECONDS, 'perfson_retry_number', array( $this->order_id ), 'perfson' );
			$this->assertTrue( as_has_scheduled_action( 'perfson_retry_number', null, 'perfson' ), "keep {$keep}: scheduled before" );

			$this->uninstall();

			$this->assertFalse( as_has_scheduled_action( 'perfson_retry_number', null, 'perfson' ), "keep {$keep}: gone after" );
		}
	}

	public function test_the_v03_reset_options_go_without_keep_and_stay_with_keep() {
		update_option( 'perfson_reset', 'monthly' );
		update_option( 'perfson_reset_start', 5 );
		update_option( 'perfson_counter_period', '202612' );

		$this->uninstall();

		$this->assertFalse( get_option( 'perfson_reset' ) );
		$this->assertFalse( get_option( 'perfson_reset_start' ) );
		$this->assertFalse( get_option( 'perfson_counter_period' ) );
		$this->assertSame( '1050', get_post_meta( $this->order_id, '_perfson_number', true ) );

		update_option( 'perfson_keep_data', 1 );
		update_option( 'perfson_reset', 'monthly' );
		update_option( 'perfson_reset_start', 5 );
		update_option( 'perfson_counter_period', '202612' );

		$this->uninstall();

		$this->assertSame( 'monthly', get_option( 'perfson_reset' ) );
		$this->assertSame( '5', get_option( 'perfson_reset_start' ) );
		$this->assertSame( '202612', get_option( 'perfson_counter_period' ) );
	}

	public function test_on_multisite_each_sites_v03_reset_options_go() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite install (bin/check --gate runs it).' );
		}
		$other = self::factory()->blog->create();
		foreach ( array( get_current_blog_id(), $other ) as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			update_option( 'perfson_reset', 'yearly' );
			update_option( 'perfson_reset_start', 3 );
			update_option( 'perfson_counter_period', '2026' );
			restore_current_blog();
		}

		$this->uninstall();

		foreach ( array( get_current_blog_id(), $other ) as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			$this->assertFalse( get_option( 'perfson_reset' ), "blog {$blog_id}" );
			$this->assertFalse( get_option( 'perfson_reset_start' ), "blog {$blog_id}" );
			$this->assertFalse( get_option( 'perfson_counter_period' ), "blog {$blog_id}" );
			restore_current_blog();
		}
	}

	private function uninstall(): void {
		include PERFSON_DIR . '/uninstall.php';
		wp_cache_flush();
	}

	private function assert_always_removed(): void {
		$this->assertFalse( wp_next_scheduled( Lifecycle::CLEANUP_HOOK ) );
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$this->assertFalse( as_has_scheduled_action( 'perfson_retry_number', null, 'perfson' ) );
		}
	}

	private function assert_order_meta_unchanged(): void {
		$this->assertSame( '1050', get_post_meta( $this->order_id, '_perfson_number', true ) );
		$this->assertSame( 'INV-1050', get_post_meta( $this->order_id, '_perfson_label', true ) );
	}

	private function table_exists(): bool {
		global $wpdb;
		$table = Lifecycle::table_name();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
