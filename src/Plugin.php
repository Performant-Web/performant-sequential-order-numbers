<?php
/**
 * Plugin entry point.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::hook( class_exists( 'WooCommerce', false ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfson_loaded' );
	}

	/**
	 * Hook the components. Without WooCommerce only what doesn't need it is hooked (SPEC §12): the log
	 * clean-up, the multisite site hooks and the screen that says why there is nothing to show.
	 *
	 * @param bool $woocommerce Whether WooCommerce is loaded.
	 */
	public static function hook( bool $woocommerce ): void {
		// After WordPress creates the new site's own tables, at priority 10.
		add_action( 'wp_initialize_site', array( Lifecycle::class, 'initialize_site' ), 100 );
		add_action( 'wp_uninitialize_site', array( Lifecycle::class, 'uninitialize_site' ) );
		Log\EventLog::init();
		Admin\SettingsScreen::init( $woocommerce );

		if ( ! $woocommerce ) {
			return;
		}

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		// Installs or migrates a site that missed activation, or whose table failed (SPEC §14).
		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );

		Rest\Routes::init();
		Admin\Diagnostics::init();
		Assign\Triggers::init();
		Assign\Retry::init();
		Display\NumberFilter::init();
		Search\AdminSearch::init();
		Search\TrackingLookup::init();
		Audit\DeletionWatch::init();
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFSON_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFSON_FILE, true );
		}
	}
}
