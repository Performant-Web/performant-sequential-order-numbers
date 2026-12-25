<?php
/**
 * Plugin Name:       Performant Sequential Order Numbers
 * Description:       Order numbers that count up one by one, with your prefix and starting number, shown everywhere WooCommerce shows an order number.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-sequential-order-numbers
 *
 * @package Performant\SequentialOrderNumbers
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFSON_VERSION', '0.1.0' );
define( 'PERFSON_FILE', __FILE__ );
define( 'PERFSON_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\SequentialOrderNumbers\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\SequentialOrderNumbers\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\SequentialOrderNumbers\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\SequentialOrderNumbers\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\SequentialOrderNumbers\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\SequentialOrderNumbers\Plugin::class, 'boot' ) );
