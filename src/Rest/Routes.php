<?php
/**
 * The settings REST routes.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Rest;

use Performant\SequentialOrderNumbers\Admin\Status;
use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Settings\Rules;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET and POST /settings under performant-sequential-order-numbers/v1 (SPEC F1, §9).
 */
final class Routes {

	private const NAMESPACE = 'performant-sequential-order-numbers/v1';

	/**
	 * Hook the routes.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	/**
	 * Register the two routes.
	 */
	public static function register(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get' ),
					'permission_callback' => array( self::class, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'save' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => array(
						'prefix'         => array( 'type' => 'string' ),
						'next_number'    => array( 'type' => array( 'string', 'integer' ) ),
						'min_digits'     => array( 'type' => 'integer' ),
						'suffix'         => array( 'type' => 'string' ),
						'date_format'    => array( 'type' => 'string' ),
						'date_separator' => array( 'type' => 'string' ),
						'increment'      => array( 'type' => array( 'string', 'integer' ) ),
						'keep_data'      => array( 'type' => 'boolean' ),
					),
				),
			)
		);
	}

	/**
	 * Only people who manage the shop may read or change the settings.
	 *
	 * @return true|WP_Error
	 */
	public static function can_manage() {
		if ( current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce registers it.
			return true;
		}
		return new WP_Error(
			'perfson_forbidden',
			__( 'You are not allowed to change the order number settings.', 'performant-sequential-order-numbers' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get(): WP_REST_Response {
		return new WP_REST_Response( self::current() );
	}

	/**
	 * POST /settings: validate everything, raise the counter, then save the rest.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( WP_REST_Request $request ) {
		$counter = new Counter();
		$last    = $counter->last();
		$clean   = array();

		if ( $request->has_param( 'prefix' ) ) {
			$clean['perfson_prefix'] = Rules::prefix( (string) $request->get_param( 'prefix' ) );
		}
		if ( $request->has_param( 'min_digits' ) ) {
			$clean['perfson_min_digits'] = Rules::min_digits( $request->get_param( 'min_digits' ) );
		}
		$v02 = array(
			'suffix'         => 'suffix',
			'date_format'    => 'date_format',
			'date_separator' => 'date_separator',
			'increment'      => 'increment',
		);
		foreach ( $v02 as $field => $method ) {
			if ( $request->has_param( $field ) ) {
				$raw                       = $request->get_param( $field );
				$clean[ "perfson_$field" ] = 'suffix' === $field ? Rules::suffix( (string) $raw ) : Rules::$method( $raw );
			}
		}
		if ( isset( $clean['perfson_increment'] ) && is_wp_error( $clean['perfson_increment'] ) ) {
			return $clean['perfson_increment'];
		}
		$increment = (int) ( $clean['perfson_increment'] ?? get_option( 'perfson_increment', 1 ) );
		$increment = ( $increment < 1 || $increment > 100 ) ? 1 : $increment;
		$next      = null;
		if ( $request->has_param( 'next_number' ) ) {
			$raw = $request->get_param( 'next_number' );
			// The number the screen already shows is "no change", not a refusal.
			if ( trim( (string) $raw ) !== (string) ( $last + $increment ) ) {
				$checked = Rules::next_number( $raw, $last, $increment );
				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
				$next = $checked;
			}
		}
		foreach ( $clean as $value ) {
			if ( is_wp_error( $value ) ) {
				return $value;
			}
		}

		if ( null !== $next && ! $counter->raise_to( $next - $increment ) ) {
			// A checkout took numbers since we read the counter.
			$again = Rules::next_number( $next, $counter->last(), $increment );
			if ( is_wp_error( $again ) ) {
				return $again;
			}
		}

		foreach ( $clean as $option => $value ) {
			update_option( $option, $value, false );
		}
		if ( $request->has_param( 'keep_data' ) ) {
			update_option( 'perfson_keep_data', $request->get_param( 'keep_data' ) ? 1 : 0, false );
		}
		return new WP_REST_Response( self::current() );
	}

	/**
	 * The settings as the GET and POST routes return them.
	 *
	 * @return array<string, mixed>
	 */
	private static function current(): array {
		$last      = ( new Counter() )->last();
		$increment = (int) get_option( 'perfson_increment', 1 );
		return array(
			'prefix'           => (string) get_option( 'perfson_prefix', '' ),
			'next_number'      => $last + $increment,
			'min_digits'       => (int) get_option( 'perfson_min_digits', 1 ),
			'suffix'           => (string) get_option( 'perfson_suffix', '' ),
			'date_format'      => (string) get_option( 'perfson_date_format', 'none' ),
			'date_separator'   => (string) get_option( 'perfson_date_separator', '' ),
			'increment'        => $increment,
			'keep_data'        => (bool) get_option( 'perfson_keep_data', false ),
			'last_number'      => $last,
			'highest_order_id' => self::highest_order_id(),
			'status'           => ( new Status() )->read(),
		);
	}

	/**
	 * The highest order id in any status, trash included; null when there is no order. Works on HPOS and legacy.
	 *
	 * @return int|null
	 */
	private static function highest_order_id(): ?int {
		$ids = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'limit'   => 1,
				'orderby' => 'ID',
				'order'   => 'DESC',
				'return'  => 'ids',
				'status'  => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) ),
			)
		);
		return empty( $ids ) ? null : (int) reset( $ids );
	}
}
