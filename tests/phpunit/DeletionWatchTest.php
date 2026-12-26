<?php
/**
 * Audit\DeletionWatch: one log line when a numbered order is permanently deleted (SPEC F8, §12 deleted-log).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads and empties our own log table.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers DeletionWatch on HPOS and on legacy storage.
 */
class DeletionWatchTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

	/**
	 * Orders made by the test, deleted in tear_down when still there.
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
	 * The log table, made once before any test transaction starts, when no earlier test made it. CREATE TABLE
	 * commits, so it runs here, and the options install() adds are removed again.
	 */
	public static function set_up_before_class() {
		global $wpdb;
		parent::set_up_before_class();
		$table = Lifecycle::table_name();
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return;
		}
		Lifecycle::install();
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'perfson\\_%'" );
		wp_clear_scheduled_hook( Lifecycle::CLEANUP_HOOK );
		$wpdb->query( 'COMMIT' );
		wp_cache_flush();
	}

	/**
	 * An administrator, a counter at 1042 and an empty log.
	 */
	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '1042', '', 'no' );
		$this->clear_log();
	}

	/**
	 * Removes what was made, and the log lines that made.
	 */
	public function tear_down() {
		foreach ( $this->order_ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		$this->clear_log();
		delete_option( self::COUNTER );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Empties the log.
	 */
	private function clear_log(): void {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}perfson_log" );
	}

	/**
	 * Every line with the event 'deleted'.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function deleted_rows(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT order_id, label, user_id, message FROM {$wpdb->prefix}perfson_log WHERE event = 'deleted'", ARRAY_A );
	}

	/**
	 * An order, with the number and label set directly when given.
	 *
	 * @param string $label The label, or '' for an unnumbered order.
	 * @return \WC_Order
	 */
	private function make_order( string $label ): \WC_Order {
		$order = Storage::create_order( 'processing' );
		if ( '' !== $label ) {
			$order->update_meta_data( Assigner::NUMBER_META, '1042' );
			$order->update_meta_data( Assigner::LABEL_META, $label );
			$order->save();
		}
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * A permanent delete writes one line with the label and the user; the counter does not move.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_permanent_delete_of_a_numbered_order_writes_one_line( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->make_order( 'WEB-1042' );
		$id    = $order->get_id();

		wc_get_order( $id )->delete( true );

		$rows = $this->deleted_rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'Number WEB-1042 was held by an order that was permanently deleted', $rows[0]['message'] );
		$this->assertSame( $id, (int) $rows[0]['order_id'] );
		$this->assertSame( 'WEB-1042', $rows[0]['label'] );
		$this->assertSame( get_current_user_id(), (int) $rows[0]['user_id'] );
		$this->assertSame( '1042', (string) get_option( self::COUNTER ) );
	}

	/**
	 * Trashing and restoring writes nothing.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_trash_and_restore_writes_nothing( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$order = $this->make_order( 'WEB-1042' );
		$id    = $order->get_id();

		wc_get_order( $id )->delete();
		$this->assertSame( 'trash', wc_get_order( $id )->get_status() );
		wc_get_order( $id )->untrash();

		$this->assertNotSame( 'trash', wc_get_order( $id )->get_status() );
		$this->assertSame( array(), $this->deleted_rows() );
	}

	/**
	 * An unnumbered order and a refund write nothing when permanently deleted.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_unnumbered_order_and_refund_write_nothing( bool $hpos ) {
		Storage::use_hpos( $hpos );
		$plain = $this->make_order( '' );
		$paid  = $this->make_order( 'WEB-1043' );
		$this->clear_log();

		$refund = wc_create_refund(
			array(
				'order_id' => $paid->get_id(),
				'amount'   => 1,
			)
		);
		$this->assertInstanceOf( \WC_Order_Refund::class, $refund );
		// Even with our meta on it, a refund is not an order and is never logged.
		$refund->update_meta_data( Assigner::NUMBER_META, '1043' );
		$refund->update_meta_data( Assigner::LABEL_META, 'WEB-1043' );
		$refund->save();

		$refund->delete( true );
		wc_get_order( $plain->get_id() )->delete( true );

		$this->assertSame( array(), $this->deleted_rows() );
		$this->assertSame( '1042', (string) get_option( self::COUNTER ) );
	}
}
