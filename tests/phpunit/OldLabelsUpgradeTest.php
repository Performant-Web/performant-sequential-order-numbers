<?php
/**
 * An upgrade from v0.1 data changes no label and no counter (SPEC §12 old-labels-upgrade, §14).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Lifecycle::maybe_upgrade() from v0.1 data, on HPOS and on legacy storage. The log table is a real
 * one (as in LifecycleTest), so tear_down cleans up.
 */
class OldLabelsUpgradeTest extends WP_UnitTestCase {

	private const V02_OPTIONS = array( 'perfson_suffix', 'perfson_date_format', 'perfson_date_separator', 'perfson_increment' );

	/**
	 * Orders made by the test, deleted afterwards.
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

	public function set_up() {
		parent::set_up();
		// The log table must be a real one (SHOW TABLES doesn't list temporary tables); the HPOS tables stay temporary.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::install();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->clear_options();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		$this->clear_options();
		wp_clear_scheduled_hook( Lifecycle::CLEANUP_HOOK );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Every label and the counter stay; the next order gets the next label.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_upgrade_from_v01_data_changes_nothing( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$ids = $this->v01_data();

		Lifecycle::maybe_upgrade();

		$this->assertSame( '2', get_option( 'perfson_db_version' ) );
		foreach ( self::V02_OPTIONS as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
		$this->assertSame( '3', Storage::stored_counter() );
		foreach ( $ids as $i => $id ) {
			$this->assertSame( sprintf( 'WEB-%04d', $i + 1 ), wc_get_order( $id )->get_order_number() );
			$this->assertSame( array( (string) ( $i + 1 ) ), Storage::stored_meta( $id, '_perfson_number' ) );
		}

		$this->assertSame( 4, $this->settings()['next_number'] );
		$this->assertSame( 'WEB-', $this->settings()['prefix'] );
		$this->assertSame( 4, $this->settings()['min_digits'] );
		$this->assertSame( '', $this->settings()['suffix'] );
		$this->assertSame( 'none', $this->settings()['date_format'] );
		$this->assertSame( '', $this->settings()['date_separator'] );
		$this->assertSame( 1, $this->settings()['increment'] );

		$next              = Storage::create_order( 'processing' );
		$this->order_ids[] = $next->get_id();
		$this->assertSame( Assigner::NUMBERED, ( new Assigner() )->assign( $next ) );
		$this->assertSame( 'WEB-0004', wc_get_order( $next->get_id() )->get_order_number() );
	}

	/**
	 * Three numbered orders and the v0.1 options, as a v0.1 site holds them.
	 *
	 * @return int[] The order ids, in number order.
	 */
	private function v01_data(): array {
		update_option( 'perfson_db_version', '1', true );
		add_option( 'perfson_last_number', '3', '', false );
		add_option( 'perfson_prefix', 'WEB-', '', false );
		add_option( 'perfson_min_digits', 4, '', false );
		add_option( 'perfson_keep_data', 0, '', false );
		$ids = array();
		for ( $n = 1; $n <= 3; $n++ ) {
			$order = Storage::create_order( 'processing' );
			$order->update_meta_data( '_perfson_number', (string) $n );
			$order->update_meta_data( '_perfson_label', sprintf( 'WEB-%04d', $n ) );
			$order->save();
			$ids[]             = $order->get_id();
			$this->order_ids[] = $order->get_id();
		}
		return $ids;
	}

	/**
	 * GET /settings as a shop manager.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(): array {
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/performant-sequential-order-numbers/v1/settings' ) );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data();
	}

	private function clear_options(): void {
		foreach ( array( 'db_version', 'last_number', 'prefix', 'min_digits', 'keep_data', 'suffix', 'date_format', 'date_separator', 'increment' ) as $name ) {
			delete_option( "perfson_$name" );
		}
	}
}
