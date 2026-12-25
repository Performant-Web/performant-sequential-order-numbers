<?php
/**
 * Display\NumberFilter: the stored label shows on every surface F4 lists (SPEC §9, §12 display).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests call WooCommerce's and WordPress's own hooks and globals.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Display\NumberFilter;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers NumberFilter on HPOS and on legacy storage.
 */
class DisplayTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';
	const LABEL   = 'WEB-0007';

	/**
	 * Orders made by the test, deleted afterwards (the Assigner commits).
	 *
	 * @var int[]
	 */
	private $order_ids = array();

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

	/**
	 * A counter at 6, prefix WEB-, four digits.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
		NumberFilter::init();
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		NumberFilter::init();
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		delete_option( self::COUNTER );
		delete_option( 'perfson_prefix' );
		delete_option( 'perfson_min_digits' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order and numbers it through the Assigner.
	 *
	 * @param string $status The status.
	 * @return \WC_Order
	 */
	private function numbered_order( string $status = 'processing' ): \WC_Order {
		$order             = Storage::create_order( $status );
		$this->order_ids[] = $order->get_id();
		$this->assertSame( Assigner::NUMBERED, ( new Assigner() )->assign( $order ) );
		return wc_get_order( $order->get_id() );
	}

	/**
	 * Runs $callback with the filter off.
	 *
	 * @param callable $callback The code.
	 * @return mixed
	 */
	private function without_filter( callable $callback ) {
		remove_filter( 'woocommerce_order_number', array( NumberFilter::class, 'filter' ), 10 );
		try {
			return $callback();
		} finally {
			NumberFilter::init();
		}
	}

	/**
	 * Counts the queries $callback runs, once with the filter and once without.
	 *
	 * @param callable $callback The code.
	 * @return int[] Queries with the filter, then without.
	 */
	private function count_both( callable $callback ): array {
		$with = count( Storage::query_log( $callback ) );

		$off     = function () use ( $callback ) {
			$this->without_filter( $callback );
		};
		$without = count( Storage::query_log( $off ) );
		return array( $with, $without );
	}

	/**
	 * The label is returned, and stays when the prefix changes.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_label_is_returned_and_stable( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$this->assertSame( self::LABEL, $order->get_order_number() );
		update_option( 'perfson_prefix', 'NEW-' );
		$this->assertSame( self::LABEL, wc_get_order( $order->get_id() )->get_order_number() );
	}

	/**
	 * Orders without a label, and refunds, keep WooCommerce's value.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_unnumbered_and_refund_unchanged( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$plain             = Storage::create_order( 'pending' );
		$this->order_ids[] = $plain->get_id();
		$this->assertSame( (string) $plain->get_id(), $plain->get_order_number() );

		$order  = $this->numbered_order();
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 1,
			)
		);
		$this->assertNotWPError( $refund );
		$refund->update_meta_data( Assigner::LABEL_META, 'X-1' );
		$shown = apply_filters( 'woocommerce_order_number', (string) $refund->get_id(), $refund );
		$this->assertSame( (string) $refund->get_id(), $shown, 'A refund keeps WooCommerce\'s value.' );
	}

	/**
	 * REST field number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_rest_number( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'user_has_cap', fn( $caps ) => array_merge( $caps, array_fill_keys( array( 'manage_woocommerce', 'read_private_shop_orders', 'read_shop_order', 'read' ), true ) ) );
		$GLOBALS['wp_rest_server'] = new \WP_REST_Server();
		do_action( 'rest_api_init' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3/orders/' . $order->get_id() ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( self::LABEL, $response->get_data()['number'] );
	}

	/**
	 * Every core email that shows an order number carries the label (SPEC §15, 6).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_emails( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$order->set_billing_email( 'buyer@example.com' );
		$order->save();
		$sent = array();

		add_filter(
			'pre_wp_mail',
			function ( $short_circuit, $atts ) use ( &$sent ) {
				$sent[] = $atts['subject'] . "\n" . ( is_array( $atts['message'] ) ? implode( "\n", $atts['message'] ) : $atts['message'] );
				return true;
			},
			10,
			2
		);
		$missing = array();
		$bodies  = array();
		$id      = $order->get_id();
		$emails  = WC()->mailer()->get_emails();
		$calls   = array(
			'WC_Email_New_Order'                 => array( $id, $order ),
			'WC_Email_Cancelled_Order'           => array( $id, $order ),
			'WC_Email_Failed_Order'              => array( $id, $order ),
			'WC_Email_Customer_On_Hold_Order'    => array( $id, $order ),
			'WC_Email_Customer_Processing_Order' => array( $id, $order ),
			'WC_Email_Customer_Completed_Order'  => array( $id, $order ),
			'WC_Email_Customer_Refunded_Order'   => array( $id, false ),
			'WC_Email_Customer_Invoice'          => array( $id, $order ),
			'WC_Email_Customer_Note'             => array(
				array(
					'order_id'      => $id,
					'customer_note' => 'Hello',
				),
			),
		);
		foreach ( $calls as $class => $args ) {
			$sent = array();
			$this->assertArrayHasKey( $class, $emails, $class );
			$emails[ $class ]->trigger( ...$args );
			$this->assertCount( 1, $sent, $class . ' sent one email' );
			if ( false === strpos( $sent[0], self::LABEL ) ) {
				$missing[]        = $class;
				$bodies[ $class ] = $sent[0];
			}
		}
		// SPEC §15, 6: these templates show no order number at all, so there is nothing to replace.
		$this->assertSame( array( 'WC_Email_Customer_On_Hold_Order', 'WC_Email_Customer_Completed_Order', 'WC_Email_Customer_Note' ), $missing, wp_json_encode( $bodies ) );
	}

	/**
	 * Notes, My Account and the thank-you page.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_note_account_and_thank_you( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$order->update_status( 'completed' );
		$notes = implode( "\n", wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
		// WooCommerce's status note names no order number; it must not show the id as one either.
		$this->assertStringContainsString( 'Order status changed', $notes );
		$this->assertStringNotContainsString( '#' . $order->get_id(), $notes );

		ob_start();
		wc_get_template(
			'myaccount/orders.php',
			array(
				'current_page'    => 1,
				'customer_orders' => (object) array(
					'orders'        => array( $order->get_id() ),
					'max_num_pages' => 1,
				),
				'has_orders'      => true,
				'wp_button_class' => '',
			)
		);
		$this->assertStringContainsString( self::LABEL, ob_get_clean() );

		ob_start();
		do_action( 'woocommerce_thankyou', $order->get_id() );
		wc_get_template( 'checkout/thankyou.php', array( 'order' => $order ) );
		$this->assertStringContainsString( self::LABEL, ob_get_clean() );
	}

	/**
	 * Ids and URLs are the same as with the filter removed.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_ids_and_urls_unchanged( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$get   = function () use ( $order ) {
			return array( $order->get_id(), $order->get_edit_order_url(), $order->get_view_order_url() );
		};
		$this->assertSame( $this->without_filter( $get ), $get() );
	}

	/**
	 * The thank-you page costs no extra query (§10).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_thank_you_adds_no_queries( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->numbered_order();
		$id    = $order->get_id();
		$page  = function () use ( $id ) {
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
	 * Fifty numbered orders in WooCommerce's default list order cost at most 2 more queries (§10).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_orders_list_adds_at_most_two_queries( bool $hpos ) {
		Storage::use_hpos( $hpos );
		for ( $i = 0; $i < 50; $i++ ) {
			$this->numbered_order();
		}
		$list = function () {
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
			return $orders;
		};

		$counts = $this->count_both( $list );
		$this->assertLessThanOrEqual( $counts[1] + 2, $counts[0] );
	}
}
