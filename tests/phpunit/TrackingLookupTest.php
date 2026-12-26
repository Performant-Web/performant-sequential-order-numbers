<?php
/**
 * Search\TrackingLookup: the Track your order form accepts the label (SPEC §9, F5).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Tests use WooCommerce's and WordPress's own hooks and globals.
// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Tests set request data.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Search\TrackingLookup;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers TrackingLookup on HPOS and on legacy storage.
 */
class TrackingLookupTest extends WP_UnitTestCase {

	/**
	 * Orders made by the test.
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
	 * Deletes the orders, clears the request and restores storage.
	 */
	public function tear_down() {
		remove_filter( 'woocommerce_shortcode_order_tracking_order_id', array( TrackingLookup::class, 'resolve' ) );
		$_REQUEST = array();
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Makes a labelled order with a billing email.
	 *
	 * @param string $label The label, or '' for none.
	 * @return int The order id.
	 */
	private function make_order( string $label ): int {
		$order = Storage::create_order( 'pending' );
		$order->set_billing_email( 'a@example.com' );
		if ( '' !== $label ) {
			$order->update_meta_data( Assigner::LABEL_META, $label );
		}
		$order->save();
		$this->order_ids[] = $order->get_id();
		return $order->get_id();
	}

	/**
	 * Labels resolve, anything else passes through.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_resolve( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$id    = $this->make_order( 'WEB-1042' );
		$plain = $this->make_order( '' );

		$this->assertSame( $id, TrackingLookup::resolve( 'WEB-1042' ) );
		$this->assertSame( $id, TrackingLookup::resolve( '#WEB-1042' ) );
		$this->assertSame( $id, TrackingLookup::resolve( ' WEB-1042 ' ) );
		$this->assertSame( 'WEB-9999', TrackingLookup::resolve( 'WEB-9999' ) );
		$this->assertSame( (string) $plain, TrackingLookup::resolve( (string) $plain ) );
		$this->assertSame( 0, TrackingLookup::resolve( 0 ) );
	}

	/**
	 * The highest id wins when two orders share a label.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_highest_id_wins( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->make_order( 'WEB-1' );
		$second = $this->make_order( 'WEB-1' );
		$this->assertSame( $second, TrackingLookup::resolve( 'WEB-1' ) );
	}

	/**
	 * The shortcode shows the order for the right email only.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_shortcode_checks_email( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$this->make_order( 'WEB-1042' );
		TrackingLookup::init();
		// The form template reads the current post.
		$this->go_to( get_permalink( self::factory()->post->create() ) );

		$_REQUEST = array(
			'orderid'                          => 'WEB-1042',
			'order_email'                      => 'a@example.com',
			'woocommerce-order-tracking-nonce' => wp_create_nonce( 'woocommerce-order_tracking' ),
		);
		$this->assertStringContainsString( 'Order #', $this->output() );

		$_REQUEST['order_email'] = 'b@example.com';
		$this->assertStringContainsString( 'the order could not be found', $this->output() );
	}

	/**
	 * The tracking shortcode's output.
	 *
	 * @return string
	 */
	private function output(): string {
		ob_start();
		\WC_Shortcode_Order_Tracking::output( array() );
		return (string) ob_get_clean();
	}
}
