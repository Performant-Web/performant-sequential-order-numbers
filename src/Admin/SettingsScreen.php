<?php
/**
 * The settings screen.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Admin;

/**
 * WooCommerce → Order Numbers (SPEC F1, §9 Admin UI). The PHP prints the heading and a root; the script
 * reads and saves the settings through the REST routes, so this request runs no query of ours (§10).
 */
final class SettingsScreen {

	public const SLUG = 'perfson-order-numbers';

	private const HANDLE = 'perfson-settings-screen';

	/**
	 * The screen's hook suffix, once the submenu is added.
	 *
	 * @var string
	 */
	private static string $hook_suffix = '';

	/**
	 * Whether WooCommerce is loaded.
	 *
	 * @var bool
	 */
	private static bool $woocommerce = true;

	/**
	 * Hook the screen.
	 *
	 * @param bool $woocommerce Whether WooCommerce is loaded; if not, the screen only says why it is empty.
	 */
	public static function init( bool $woocommerce = true ): void {
		self::$woocommerce = $woocommerce;
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the one submenu under WooCommerce.
	 */
	public static function add_menu(): void {
		$suffix = add_submenu_page(
			'woocommerce',
			__( 'Order Numbers', 'performant-sequential-order-numbers' ),
			__( 'Order Numbers', 'performant-sequential-order-numbers' ),
			'manage_woocommerce', // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers it.
			self::SLUG,
			array( self::class, 'render' )
		);

		self::$hook_suffix = is_string( $suffix ) ? $suffix : '';
	}

	/**
	 * Load the script on this screen only (§10).
	 *
	 * @param string $hook_suffix The current admin page's hook suffix.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( ! self::$woocommerce || '' === self::$hook_suffix || $hook_suffix !== self::$hook_suffix ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/settings-screen.js', PERFSON_FILE ),
			array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' ),
			PERFSON_VERSION,
			true
		);
		wp_enqueue_style( 'wp-components' );
		wp_set_script_translations( self::HANDLE, 'performant-sequential-order-numbers' );
		wp_add_inline_script( self::HANDLE, Diagnostics::script() );
	}

	/**
	 * Print the heading and the root the script renders into.
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Order Numbers', 'performant-sequential-order-numbers' ) . '</h1>';
		if ( ! self::$woocommerce ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'WooCommerce is not active. Order numbers are given and shown only while WooCommerce is active. Orders keep the numbers they already have.', 'performant-sequential-order-numbers' ) . '</p></div></div>';
			return;
		}
		echo '<div id="perfson-settings"></div>';
		Diagnostics::render();
		echo '</div>';
	}
}
