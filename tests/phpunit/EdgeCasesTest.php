<?php
/**
 * Order-flow edge cases from SPEC §12: REST set_paid, two status changes in one request, a custom status,
 * 15-digit labels and a refused meta write.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Triggers;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Each case runs on HPOS and on legacy storage; the refused meta write needs a legacy filter.
 */
class EdgeCasesTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Orders made by the test.
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * Products made by the test.
	 *
	 * @var int[]
	 */
	private $product_ids = array();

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
	 * Counter at 6, prefix WEB-, 4 digits.
	 */
	public function set_up() {
		parent::set_up();
		Triggers::forget();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
	}

	/**
	 * Removes what was committed.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		foreach ( $this->product_ids as $id ) {
			wp_delete_post( $id, true );
		}
		delete_option( self::COUNTER );
		delete_option( 'perfson_prefix' );
		delete_option( 'perfson_min_digits' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes an order.
	 *
	 * @param string $status The status.
	 * @return \WC_Order
	 */
	private function order( string $status = 'pending' ): \WC_Order {
		$order             = Storage::create_order( $status, true );
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * The stored number or null.
	 *
	 * @param int $id The order id.
	 * @return string|null
	 */
	private function number( int $id ): ?string {
		$values = Storage::stored_meta( $id, '_perfson_number' );
		return $values ? $values[0] : null;
	}

	/**
	 * The stored label or null.
	 *
	 * @param int $id The order id.
	 * @return string|null
	 */
	private function label( int $id ): ?string {
		$values = Storage::stored_meta( $id, '_perfson_label' );
		return $values ? $values[0] : null;
	}

	/**
	 * Registers the wc-shipped status.
	 */
	private function register_shipped(): void {
		register_post_status( 'wc-shipped', array( 'label' => 'Shipped' ) );
		add_filter(
			'wc_order_statuses',
			static function ( $statuses ) {
				$statuses['wc-shipped'] = 'Shipped';
				return $statuses;
			}
		);
	}

	/**
	 * POST /wc/v3/orders with set_paid gives the order one number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_rest_set_paid_numbers_once( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Edge product' );
		$product->set_regular_price( '10' );
		$product->save();
		$this->product_ids[] = $product->get_id();
		// The test database may lack WooCommerce's roles; this test is about numbering, not permissions.
		add_filter( 'user_has_cap', static fn( $caps ) => array_fill_keys( array_keys( wc_get_order_statuses() ), true ) + $caps + array_fill_keys( array( 'create_shop_orders', 'edit_shop_orders', 'publish_shop_orders', 'read_shop_orders', 'edit_others_shop_orders', 'manage_woocommerce' ), true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wc/v3/orders' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'set_paid'   => true,
					'line_items' => array(
						array(
							'product_id' => $product->get_id(),
							'quantity'   => 1,
						),
					),
				)
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$id                = (int) $response->get_data()['id'];
		$this->order_ids[] = $id;

		$this->assertSame( 'processing', wc_get_order( $id )->get_status() );
		$this->assertSame( array( '7' ), Storage::stored_meta( $id, '_perfson_number' ) );
		$this->assertSame( array( 'WEB-0007' ), Storage::stored_meta( $id, '_perfson_label' ) );
		$this->assertSame( '7', Storage::stored_counter() );
	}

	/**
	 * Processing then Completed in one request keeps the first number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_processing_then_completed_in_one_request( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->order();
		$order->update_status( 'processing' );
		$order->update_status( 'completed' );

		$id = $order->get_id();
		$this->assertSame( array( '7' ), Storage::stored_meta( $id, '_perfson_number' ) );
		$this->assertSame( 'WEB-0007', $this->label( $id ) );
		$this->assertSame( '7', Storage::stored_counter() );
	}

	/**
	 * Pending to a custom status gives no number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_custom_status_from_pending_gives_none( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->register_shipped();
		$order = $this->order();
		$order->update_status( 'shipped' );

		$this->assertNull( $this->number( $order->get_id() ) );
		$this->assertSame( '6', Storage::stored_counter() );
	}

	/**
	 * A numbered order keeps its number through a custom status and Completed.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbered_order_through_custom_status_keeps_number( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->register_shipped();
		$order = $this->order();
		$order->update_status( 'processing' );
		$order->update_status( 'shipped' );
		$order->update_status( 'completed' );

		$id = $order->get_id();
		$this->assertSame( array( '7' ), Storage::stored_meta( $id, '_perfson_number' ) );
		$this->assertSame( 'WEB-0007', $this->label( $id ) );
		$this->assertSame( '7', Storage::stored_counter() );
	}

	/**
	 * Pending, custom status, Completed: numbered at Completed.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_custom_status_then_completed_is_numbered( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->register_shipped();
		$order = $this->order();
		$order->update_status( 'shipped' );
		$this->assertNull( $this->number( $order->get_id() ) );
		$order->update_status( 'completed' );

		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( '7', Storage::stored_counter() );
	}

	/**
	 * Minimum digits 12 with a counter at 15 digits: a full label, no exponent.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_fifteen_digit_label( bool $hpos ) {
		Storage::use_hpos( $hpos );
		update_option( self::COUNTER, '99999999999998' );
		update_option( 'perfson_min_digits', 12 );
		$order = $this->order();
		$order->update_status( 'processing' );

		$id = $order->get_id();
		$this->assertSame( array( '99999999999999' ), Storage::stored_meta( $id, '_perfson_number' ) );
		$this->assertSame( 'WEB-99999999999999', $this->label( $id ) );
		$this->assertSame( '99999999999999', Storage::stored_counter() );
	}

	/**
	 * Another plugin refuses the number meta: both values stored and the counter moved, or neither.
	 */
	public function test_refused_meta_write_never_takes_a_number_without_storing_it() {
		Storage::use_hpos( false );
		$refuse = static function ( $check, $object_id, $meta_key ) {
			return '_perfson_number' === $meta_key ? false : $check;
		};
		add_filter( 'add_post_metadata', $refuse, 10, 3 );
		add_filter( 'update_post_metadata', $refuse, 10, 3 );
		$order = $this->order();
		$order->update_status( 'processing' );
		remove_filter( 'add_post_metadata', $refuse, 10 );
		remove_filter( 'update_post_metadata', $refuse, 10 );

		$id      = $order->get_id();
		$number  = Storage::stored_meta( $id, '_perfson_number' );
		$label   = Storage::stored_meta( $id, '_perfson_label' );
		$counter = Storage::stored_counter();
		if ( $number ) {
			$this->assertSame( array( '7' ), $number );
			$this->assertSame( array( 'WEB-0007' ), $label );
			$this->assertSame( '7', $counter );
		} else {
			$this->assertSame( array(), $label, 'A label without a number.' );
			$this->assertSame( '6', $counter, 'A number was taken and not stored.' );
		}
	}
}
