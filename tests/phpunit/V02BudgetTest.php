<?php
/**
 * With every v0.2 setting on, the v0.1 budgets and promises hold (SPEC §10 v0.2, §12 v0.2, Must never 9).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests call WooCommerce's and WordPress's own hooks and globals.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Display\NumberFilter;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Suffix -W, date Ymd, separator -, increment 5; HPOS and legacy storage.
 */
class V02BudgetTest extends WP_UnitTestCase {

	/**
	 * Orders made by the test, deleted afterwards.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Outside requests seen.
	 *
	 * @var string[]
	 */
	private $http = array();

	/**
	 * Both storages.
	 *
	 * @return array<string, array{bool}>
	 */
	public function storage_modes(): array {
		return array(
			'legacy posts' => array( false ),
			'HPOS'         => array( true ),
		);
	}

	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
		update_option( 'perfson_suffix', '-W' );
		update_option( 'perfson_date_format', 'Ymd' );
		update_option( 'perfson_date_separator', '-' );
		update_option( 'perfson_increment', 5 );
		NumberFilter::init();
		$this->http = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->http[] = $url;
				return new \WP_Error( 'perfson_test_blocked', 'Blocked.' );
			},
			10,
			3
		);
	}

	public function tear_down() {
		NumberFilter::init();
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		foreach ( array( 'last_number', 'prefix', 'min_digits', 'suffix', 'date_format', 'date_separator', 'increment' ) as $name ) {
			delete_option( "perfson_$name" );
		}
		Storage::restore();
		parent::tear_down();
	}

	private function numbered_order(): \WC_Order {
		$order             = Storage::create_order( 'processing' );
		$this->order_ids[] = $order->get_id();
		$this->assertSame( Assigner::NUMBERED, ( new Assigner() )->assign( $order ) );
		return wc_get_order( $order->get_id() );
	}

	private function count_both( callable $callback ): array {
		$with = count( Storage::query_log( $callback ) );
		remove_filter( 'woocommerce_order_number', array( NumberFilter::class, 'filter' ), 10 );
		try {
			$without = count( Storage::query_log( $callback ) );
		} finally {
			NumberFilter::init();
		}
		return array( $with, $without );
	}

	/**
	 * The thank-you page adds no query.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_thank_you_adds_no_queries( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$id   = $this->numbered_order()->get_id();
		$page = function () use ( $id ) {
			ob_start();
			do_action( 'woocommerce_thankyou', $id );
			wc_get_template( 'checkout/thankyou.php', array( 'order' => wc_get_order( $id ) ) );
			ob_end_clean();
		};
		$page(); // Warm caches.
		$counts = $this->count_both( $page );
		$this->assertSame( $counts[1], $counts[0] );
	}

	/**
	 * A list of 50 numbered orders adds at most 2 queries.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_orders_list_adds_at_most_two_queries( bool $hpos ) {
		Storage::use_hpos( $hpos );
		for ( $i = 0; $i < 50; $i++ ) {
			$this->numbered_order();
		}
		$list   = function () {
			wp_cache_flush();
			$orders = wc_get_orders(
				array(
					'limit'   => 50,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
			foreach ( $orders as $order ) {
				$order->get_order_number();
			}
		};
		$counts = $this->count_both( $list );
		$this->assertLessThanOrEqual( $counts[1] + 2, $counts[0] );
	}

	/**
	 * Numbering runs at most 9 queries, and makes no outside request.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbering_stays_in_budget_and_calls_no_one( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'processing' );
		$this->order_ids[] = $order->get_id();
		// Options are read before the count, as in AssignerTest.
		foreach ( array( 'prefix', 'min_digits', 'suffix', 'date_format', 'date_separator', 'increment', 'reset' ) as $name ) {
			get_option( "perfson_$name" );
		}
		$begin = static function () {
			Storage::mark( 'save begins' );
		};
		$end   = static function () {
			Storage::mark( 'save ends' );
		};
		add_action( 'woocommerce_before_order_object_save', $begin );
		add_action( 'woocommerce_after_order_object_save', $end );
		try {
			$log = Storage::query_log(
				static function () use ( $order ) {
					( new Assigner() )->assign( $order );
				}
			);
		} finally {
			remove_action( 'woocommerce_before_order_object_save', $begin );
			remove_action( 'woocommerce_after_order_object_save', $end );
		}
		// What runs inside a save of the order is WooCommerce's own work, as in AssignerTest.
		$ours   = array();
		$inside = false;
		foreach ( $log as $sql ) {
			if ( 'MARK save begins' === $sql ) {
				$inside = true;
			} elseif ( 'MARK save ends' === $sql ) {
				$inside = false;
			} elseif ( ! $inside ) {
				$ours[] = $sql;
			}
		}
		$this->assertNotEmpty( Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
		$this->assertSame( array(), $this->http );
	}

	/**
	 * Display, GET /settings with the preview, and an upgrade make no outside request.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_display_settings_and_upgrade_call_no_one( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$order->get_order_number();

		\WC_Install::create_roles();
		wp_roles()->for_site();
		do_action( 'rest_api_init' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/performant-sequential-order-numbers/v1/settings' ) );
		$this->assertSame( 200, $response->get_status() );

		update_option( 'perfson_db_version', '1' );
		Lifecycle::maybe_upgrade();

		$this->assertSame( array(), $this->http );
	}
}
