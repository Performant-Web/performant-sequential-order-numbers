<?php
/**
 * Tests for the settings screen.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\SettingsScreen;
use WP_UnitTestCase;

/**
 * Covers Admin\SettingsScreen.
 */
class SettingsScreenTest extends WP_UnitTestCase {

	private const HANDLE = 'perfson-settings-screen';

	public function set_up() {
		parent::set_up();
		\WC_Install::create_roles();
		wp_roles()->for_site();
		$this->reset_menus();
	}

	public function tear_down() {
		$this->reset_menus();
		wp_dequeue_script( self::HANDLE );
		wp_deregister_script( self::HANDLE );
		unset( $GLOBALS['pagenow'], $GLOBALS['plugin_page'] );
		parent::tear_down();
	}

	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the tests reset the admin menu globals they fill.
	private function reset_menus(): void {
		$GLOBALS['submenu']              = array();
		$GLOBALS['_wp_submenu_nopriv']   = array();
		$GLOBALS['_registered_pages']    = array();
		$GLOBALS['_parent_pages']        = array();
		$GLOBALS['admin_page_hooks']     = array();
		$GLOBALS['_wp_real_parent_file'] = array();
	}

	// phpcs:enable

	private function as_role( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		SettingsScreen::add_menu();
	}

	private function our_submenu(): array {
		$entries = $GLOBALS['submenu']['woocommerce'] ?? array();
		return array_values( array_filter( $entries, fn( $entry ) => SettingsScreen::SLUG === $entry[2] ) );
	}

	public function test_shop_manager_gets_the_submenu() {
		$this->as_role( 'shop_manager' );
		$entries = $this->our_submenu();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'Order Numbers', $entries[0][0] );
		$this->assertSame( 'manage_woocommerce', $entries[0][1] );
	}

	public function test_customer_gets_no_submenu_and_the_page_is_refused() {
		$this->as_role( 'customer' );
		$this->assertSame( array(), $this->our_submenu() );

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- what admin.php sets for this page.
		$GLOBALS['pagenow']     = 'admin.php';
		$GLOBALS['plugin_page'] = SettingsScreen::SLUG;
		// phpcs:enable
		$this->assertFalse( user_can_access_admin_page() );
	}

	public function test_script_loads_on_our_screen_only() {
		$this->as_role( 'shop_manager' );
		$suffix = get_plugin_page_hookname( SettingsScreen::SLUG, 'woocommerce' );

		foreach ( array( 'edit.php', 'index.php' ) as $other ) {
			SettingsScreen::enqueue( $other );
			$this->assertFalse( wp_script_is( self::HANDLE, 'enqueued' ), $other );
		}

		SettingsScreen::enqueue( $suffix );
		$this->assertTrue( wp_script_is( self::HANDLE, 'enqueued' ) );
		$deps = wp_scripts()->registered[ self::HANDLE ]->deps;
		foreach ( array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ) as $dep ) {
			$this->assertContains( $dep, $deps );
		}
	}

	public function test_script_is_served_from_assets_js_so_bin_check_lints_it() {
		$this->as_role( 'shop_manager' );
		SettingsScreen::enqueue( get_plugin_page_hookname( SettingsScreen::SLUG, 'woocommerce' ) );

		$src = wp_scripts()->registered[ self::HANDLE ]->src;
		$this->assertStringEndsWith( 'assets/js/settings-screen.js', $src );
	}

	public function test_render_prints_heading_and_root() {
		ob_start();
		SettingsScreen::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<h1>Order Numbers</h1>', $html );
		$this->assertStringContainsString( 'id="perfson-settings"', $html );
	}
}
