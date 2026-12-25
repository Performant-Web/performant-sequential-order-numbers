<?php
/**
 * Assign\Eligibility: which orders may get a number (SPEC §9, issue #13).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Eligibility;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Assign\Eligibility on HPOS and on legacy storage.
 */
class EligibilityTest extends WP_UnitTestCase {

	/**
	 * Every test runs once on each order storage.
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
	 * Removes our filters and puts back the order storage the suite had.
	 */
	public function tear_down() {
		remove_all_filters( 'perfson_should_number_order' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * A new processing order with no number is eligible.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_new_shop_order_is_eligible( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( 'processing' );

		$this->assertTrue( Eligibility::allows( $order ) );
	}

	/**
	 * A refund is never eligible.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_refund_is_not_eligible( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order  = Storage::create_order( 'completed' );
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 1,
			)
		);

		$this->assertFalse( Eligibility::allows( $refund ) );
	}

	/**
	 * An order that already has a number is not eligible again.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_an_order_that_has_a_number_is_not_eligible( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( 'processing' );
		$order->update_meta_data( '_perfson_number', '5' );
		$order->save();

		$this->assertFalse( Eligibility::allows( $order ) );
	}

	/**
	 * Without WooCommerce Subscriptions the renewal check falls back to the meta it writes.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_renewal_marked_by_meta_is_not_eligible_without_subscriptions( bool $hpos ) {
		if ( function_exists( 'wcs_order_contains_renewal' ) ) {
			$this->markTestSkipped( 'WooCommerce Subscriptions is loaded, so its own check is used instead.' );
		}
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( 'processing' );
		$order->update_meta_data( '_subscription_renewal', '123' );
		$order->save();

		$this->assertFalse( Eligibility::allows( $order ) );
	}

	/**
	 * Runs alone: defining wcs_order_contains_renewal() would otherwise leak into the other tests.
	 *
	 * @dataProvider storage_modes
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_wcs_order_contains_renewal_is_used_when_it_exists( bool $hpos ) {
		require_once __DIR__ . '/Helpers/RenewalCheck.php';
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( 'processing' );

		$this->assertFalse( Eligibility::allows( $order ) );
	}

	/**
	 * A filter can skip a test order and leave the others alone.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_filter_can_skip_a_test_order( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$test_order = Storage::create_order( 'processing' );
		$test_order->update_meta_data( '_test_order', 'yes' );
		$test_order->save();
		$real_order = Storage::create_order( 'processing' );

		add_filter(
			'perfson_should_number_order',
			static function ( $allowed, $order ) {
				return 'yes' === $order->get_meta( '_test_order' ) ? false : $allowed;
			},
			10,
			2
		);

		$this->assertFalse( Eligibility::allows( $test_order ) );
		$this->assertTrue( Eligibility::allows( $real_order ) );
	}

	/**
	 * A filter that says yes cannot make a refund eligible, and still sees the default.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_filter_cannot_make_a_refund_eligible( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order  = Storage::create_order( 'completed' );
		$refund = wc_create_refund(
			array(
				'order_id' => $order->get_id(),
				'amount'   => 1,
			)
		);
		$seen   = array();

		add_filter(
			'perfson_should_number_order',
			static function ( $allowed ) use ( &$seen ) {
				$seen[] = $allowed;
				return true;
			},
			10,
			2
		);

		$this->assertFalse( Eligibility::allows( $refund ) );
		$this->assertSame( array( false ), $seen, 'The filter is still called, with the default false.' );
	}

	/**
	 * A filter that says yes cannot number an order that already has a number.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_filter_cannot_make_an_order_with_a_number_eligible( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = Storage::create_order( 'processing' );
		$order->update_meta_data( '_perfson_number', '5' );
		$order->save();

		add_filter( 'perfson_should_number_order', '__return_true' );

		$this->assertFalse( Eligibility::allows( $order ) );
	}

	/**
	 * The check reads the loaded order and runs no query.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_allows_runs_no_query( bool $hpos ) {
		global $wpdb;
		Storage::use_hpos( $hpos );
		$id    = Storage::create_order( 'processing' )->get_id();
		$order = wc_get_order( $id );
		$order->get_meta( '_perfson_number' );

		$before = $wpdb->num_queries;
		Eligibility::allows( $order );

		$this->assertSame( $before, $wpdb->num_queries );
	}
}
