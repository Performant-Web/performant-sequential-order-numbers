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

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// Installs or migrates a site that missed activation, or whose table failed (SPEC §14).
		add_action( 'admin_init', array( Lifecycle::class, 'maybe_upgrade' ) );
		// After WordPress creates the new site's own tables, at priority 10.
		add_action( 'wp_initialize_site', array( Lifecycle::class, 'initialize_site' ), 100 );
		add_action( 'wp_uninitialize_site', array( Lifecycle::class, 'uninitialize_site' ) );

		Rest\Routes::init();
		Log\EventLog::init();
		Admin\SettingsScreen::init();
		Admin\Diagnostics::init();
		Assign\Triggers::init();
		Assign\Retry::init();
		Display\NumberFilter::init();
		Search\AdminSearch::init();
		Search\TrackingLookup::init();
		Audit\DeletionWatch::init();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfson_loaded' );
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
