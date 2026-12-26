<?php
/**
 * Tests for running without WooCommerce.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\SettingsScreen;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Plugin;
use WP_UnitTestCase;

/**
 * Covers Plugin::hook( false ) and the screen's notice (SPEC §12).
 */
class WooCommerceInactiveTest extends WP_UnitTestCase {

	private const HOOKS = array(
		'woocommerce_new_order',
		'woocommerce_order_status_processing',
		'woocommerce_order_status_completed',
		'woocommerce_order_number',
		'woocommerce_shop_order_search_fields',
		'woocommerce_order_table_search_query_meta_keys',
		'woocommerce_before_delete_order',
		'rest_api_init',
		'admin_init',
	);

	private const NOTICE = 'WooCommerce is not active. Order numbers are given and shown only while WooCommerce is active. Orders keep the numbers they already have.';

	public function tear_down() {
		SettingsScreen::init( true );
		wp_dequeue_script( 'perfson-settings-screen' );
		wp_deregister_script( 'perfson-settings-screen' );
		parent::tear_down();
	}

	private function remove_ours( string $hook ): void {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) ) {
			return;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( $this->is_ours( $callback['function'] ) ) {
					remove_filter( $hook, $callback['function'], $priority );
				}
			}
		}
	}

	private function is_ours( $cb ): bool {
		return is_array( $cb ) && is_string( $cb[0] ) && str_starts_with( $cb[0], 'Performant\\SequentialOrderNumbers\\' );
	}

	private function has_ours( string $hook ): bool {
		global $wp_filter;
		foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( $this->is_ours( $callback['function'] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	private function clear_ours(): void {
		foreach ( array_merge( self::HOOKS, array( Lifecycle::CLEANUP_HOOK ) ) as $hook ) {
			$this->remove_ours( $hook );
		}
	}

	public function test_nothing_that_needs_woocommerce_is_hooked() {
		$this->clear_ours();
		Plugin::hook( false );
		foreach ( self::HOOKS as $hook ) {
			$this->assertFalse( $this->has_ours( $hook ), $hook );
		}
		$this->assertNotFalse( has_action( Lifecycle::CLEANUP_HOOK, array( \Performant\SequentialOrderNumbers\Log\EventLog::class, 'run_cleanup' ) ) );
	}

	public function test_screen_says_why_and_loads_no_script() {
		SettingsScreen::init( false );
		ob_start();
		SettingsScreen::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( '<h1>Order Numbers</h1>', $html );
		$this->assertStringContainsString( self::NOTICE, $html );
		$this->assertStringNotContainsString( 'perfson-settings', $html );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		SettingsScreen::add_menu();
		SettingsScreen::enqueue( 'woocommerce_page_' . SettingsScreen::SLUG );
		$this->assertFalse( wp_script_is( 'perfson-settings-screen', 'enqueued' ) );
	}

	public function test_hooking_with_woocommerce_hooks_the_same_as_today() {
		set_current_screen( 'dashboard' ); // AdminSearch hooks in the admin only.
		$this->clear_ours();
		Plugin::hook( true );
		foreach ( self::HOOKS as $hook ) {
			$this->assertTrue( $this->has_ours( $hook ), $hook );
		}
	}
}
