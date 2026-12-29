<?php
/**
 * Assign\Assigner: one number and label, written in one transaction (SPEC §9, F2, F3).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Counter\Transaction;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Covers Assigner on HPOS and on legacy storage.
 */
class AssignerTest extends WP_UnitTestCase {

	const COUNTER = 'perfson_last_number';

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
	 * Orders made by the test, deleted afterwards (the Assigner commits).
	 *
	 * @var int[]
	 */
	private $order_ids = array();

	/**
	 * A counter, a prefix and a minimum of digits.
	 */
	public function set_up() {
		parent::set_up();
		delete_option( self::COUNTER );
		add_option( self::COUNTER, '6', '', 'no' );
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 4 );
	}

	/**
	 * Removes what the Assigner committed.
	 */
	public function tear_down() {
		remove_all_filters( 'perfson_label' );
		remove_all_actions( 'perfson_order_numbered' );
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
	 * Makes a processing order on the given storage.
	 *
	 * @param bool $hpos True for HPOS.
	 * @return \WC_Order
	 */
	private function order( bool $hpos ): \WC_Order {
		Storage::use_hpos( $hpos );
		$order             = Storage::create_order( 'processing' );
		$this->order_ids[] = $order->get_id();
		return $order;
	}

	/**
	 * Prefix, padding, counter and the action.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_numbers_an_order( bool $hpos ) {
		$order = $this->order( $hpos );
		$fired = array();
		add_action(
			'perfson_order_numbered',
			static function ( ...$args ) use ( &$fired ) {
				$fired[] = $args;
			},
			10,
			3
		);

		$this->assertSame( 'numbered', ( new Assigner() )->assign( $order ) );

		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( array( 'WEB-0007' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
		$this->assertSame( '7', Storage::stored_counter() );
		$this->assertSame( array( array( $order->get_id(), 7, 'WEB-0007' ) ), $fired );
	}

	/**
	 * Digits are never cut.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_longer_number_is_kept_whole( bool $hpos ) {
		update_option( self::COUNTER, '12344' );
		$order = $this->order( $hpos );

		( new Assigner() )->assign( $order );

		$this->assertSame( array( 'WEB-12345' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}

	/**
	 * A second call gives nothing and the counter goes back.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_second_call_is_already( bool $hpos ) {
		$order    = $this->order( $hpos );
		$assigner = new Assigner();
		$assigner->assign( $order );

		$this->assertSame( 'already', $assigner->assign( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( '7', Storage::stored_counter() );
		$this->assertSame( array( '7' ), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
	}

	/**
	 * The label filter changes what is stored.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_the_label_filter_is_stored( bool $hpos ) {
		$order = $this->order( $hpos );
		add_filter(
			'perfson_label',
			static function ( $label ) {
				return $label . '-X';
			}
		);

		( new Assigner() )->assign( $order );

		$this->assertSame( array( 'WEB-0007-X' ), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
	}

	/**
	 * F3: a failure leaves the counter as before and the number for the next order.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_failure_rolls_back( bool $hpos ) {
		$order = $this->order( $hpos );
		$throw = static function () {
			throw new \RuntimeException( 'No.' );
		};
		add_filter( 'perfson_label', $throw );

		$this->assertSame( 'failed', ( new Assigner() )->assign( $order ) );

		$this->assertSame( '6', Storage::stored_counter() );
		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_label' ) );
		$this->assertSame( '', (string) $order->get_meta( '_perfson_number' ) );

		remove_filter( 'perfson_label', $throw );
		$next = $this->order( $hpos );
		( new Assigner() )->assign( $next );
		$this->assertSame( array( '7' ), Storage::stored_meta( $next->get_id(), '_perfson_number' ) );
	}

	/**
	 * F13: with increment 5 a failure restores the counter and the next order gets the number that failed.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_a_failure_rolls_back_at_increment_5( bool $hpos ) {
		update_option( 'perfson_increment', 5 );
		$order = $this->order( $hpos );
		$throw = static function () {
			throw new \RuntimeException( 'No.' );
		};
		add_filter( 'perfson_label', $throw );
		$this->assertSame( 'failed', ( new Assigner() )->assign( $order ) );
		remove_filter( 'perfson_label', $throw );
		$this->assertSame( '6', Storage::stored_counter() );

		$next = $this->order( $hpos );
		( new Assigner() )->assign( $next );
		$this->assertSame( array( '11' ), Storage::stored_meta( $next->get_id(), '_perfson_number' ) );
		delete_option( 'perfson_increment' );
	}

	/**
	 * The budget holds with an increment set.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_with_an_increment( bool $hpos ) {
		update_option( 'perfson_increment', 5 );
		$ours = $this->numbering_queries( $this->order( $hpos ) )['ours'];
		delete_option( 'perfson_increment' );

		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
	}

	/**
	 * Must never 6: nothing on the order changes but our two values.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_only_our_meta_changes( bool $hpos ) {
		$order = $this->order( $hpos );
		$order->update_meta_data( 'other', 'kept' );
		$order->save();
		$before = wc_get_order( $order->get_id() );
		$notes  = count( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) );

		( new Assigner() )->assign( $order );

		$after = wc_get_order( $order->get_id() );
		$this->assertSame( $before->get_id(), $after->get_id() );
		$this->assertSame( $before->get_status(), $after->get_status() );
		$this->assertEquals( $before->get_date_modified(), $after->get_date_modified() );
		$this->assertSame( $before->get_edit_order_url(), $after->get_edit_order_url() );
		$this->assertSame( 'kept', $after->get_meta( 'other' ) );
		$this->assertCount( $notes, wc_get_order_notes( array( 'order_id' => $after->get_id() ) ) );

		$names = array_map(
			static function ( $meta ) {
				return $meta->key;
			},
			$after->get_meta_data()
		);
		$names = array_diff( $names, array( '_perfson_number', '_perfson_label' ) );
		$this->assertEqualsCanonicalizing(
			array_map(
				static function ( $meta ) {
					return $meta->key;
				},
				$before->get_meta_data()
			),
			array_values( $names )
		);
	}

	/**
	 * While another connection holds the counter row, the answer is busy.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_busy_while_the_counter_is_held( bool $hpos ) {
		global $wpdb;
		$order = $this->order( $hpos );
		$wpdb->query( 'COMMIT' );

		$other = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME ); // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli
		$other->query( 'START TRANSACTION' );
		$other->query( "UPDATE {$wpdb->options} SET option_value = option_value WHERE option_name = '" . self::COUNTER . "'" );
		try {
			$result = ( new Assigner( null, new Transaction( 1 ) ) )->assign( $order );
		} finally {
			$other->query( 'ROLLBACK' );
			$other->close();
		}

		$this->assertSame( 'busy', $result );
		$this->assertSame( array(), Storage::stored_meta( $order->get_id(), '_perfson_number' ) );
		$this->assertSame( '6', Storage::stored_counter() );
	}

	/**
	 * SPEC §10: at most 9 queries beyond WooCommerce's own.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count( bool $hpos ) {
		$ours = $this->numbering_queries( $this->order( $hpos ) )['ours'];

		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
	}

	/**
	 * The same budget with a suffix set: reading it adds no query (SPEC §10 v0.2).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_with_a_suffix( bool $hpos ) {
		update_option( 'perfson_suffix', '-W' );
		$ours = $this->numbering_queries( $this->order( $hpos ) )['ours'];
		delete_option( 'perfson_suffix' );

		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
	}

	/**
	 * The same budget with a date and a separator set: reading them adds no query inside the transaction.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_with_a_date( bool $hpos ) {
		update_option( 'perfson_date_format', 'Ym' );
		update_option( 'perfson_date_separator', '-' );
		$ours = $this->numbering_queries( $this->order( $hpos ) )['ours'];
		delete_option( 'perfson_date_format' );
		delete_option( 'perfson_date_separator' );

		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
	}

	/**
	 * The same budget when the order was last modified in an earlier second.
	 *
	 * On HPOS, WooCommerce then saves the order itself after a meta write, to touch its modified date. Those
	 * queries are WooCommerce's own; without this case the count depended on whether the clock ticked between
	 * the order's creation and the numbering (the nightly's failure in #62).
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_when_woocommerce_touches_the_modified_date( bool $hpos ) {
		$order = $this->order( $hpos );
		$order->set_date_modified( time() - 60 );
		$order->apply_changes();

		$queries = $this->numbering_queries( $order );

		$this->assertLessThanOrEqual( 9, count( $queries['ours'] ), implode( "\n", $queries['ours'] ) );
		if ( $hpos ) {
			$this->assertGreaterThan( count( $queries['ours'] ), count( $queries['all'] ), 'WooCommerce saved the order to touch its modified date.' );
		}
	}

	/**
	 * Flushes the object cache, then counts our queries with our own options read from the database.
	 *
	 * Other test classes leave the cache warm or cold, so #96's count depended on the order of the tests. Here
	 * the cache is flushed and only WooCommerce's own reads are warmed (they are outside the budget, SPEC §10).
	 * Our options are not warmed, so a cold read of one of them counts: if the honest count is above 9 (a v0.2 site has no reset options), the
	 * extra query is ours and must be fixed in src/Assign/, not by raising the budget.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_after_a_cache_flush( bool $hpos ) {
		$order = $this->order( $hpos );
		wp_cache_flush();

		$ours = $this->numbering_queries( $order, false )['ours'];

		$this->assertLessThanOrEqual( 9, count( $ours ), implode( "\n", $ours ) );
	}

	/**
	 * SPEC §12 zero-queries, v0.3: with a monthly reset, at most 11 queries on an ordinary order and 12 on the one that resets.
	 *
	 * @dataProvider storage_modes
	 * @param bool $hpos True for HPOS storage.
	 */
	public function test_query_count_with_a_reset( bool $hpos ) {
		update_option( 'perfson_date_format', 'Ym' );
		update_option( 'perfson_date_separator', '-' );
		update_option( 'perfson_reset', 'monthly' );
		update_option( 'perfson_counter_period', gmdate( 'Ym' ), false );
		try {
			$ordinary = $this->numbering_queries( $this->order( $hpos ) )['ours'];
			update_option( 'perfson_counter_period', '200001', false );
			$resetting = $this->numbering_queries( $this->order( $hpos ) )['ours'];
		} finally {
			foreach ( array( 'perfson_date_format', 'perfson_date_separator', 'perfson_reset', 'perfson_counter_period' ) as $name ) {
				delete_option( $name );
			}
		}

		$this->assertLessThanOrEqual( 11, count( $ordinary ), implode( "\n", $ordinary ) );
		$this->assertLessThanOrEqual( 12, count( $resetting ), implode( "\n", $resetting ) );
	}

	/**
	 * Numbers the order and returns the SQL it ran: all of it, and what is ours.
	 *
	 * Ours is the log without what runs inside a save of the order. Our code never saves the order, only its
	 * meta, so a save is WooCommerce's own work.
	 *
	 * @param \WC_Order $order     The order to number.
	 * @param bool      $warm_ours True to warm our options in the object cache first (#96). False leaves them as
	 *                             the test found them, so their reads are counted.
	 * @return array{all: string[], ours: string[]}
	 */
	private function numbering_queries( \WC_Order $order, bool $warm_ours = true ): array {
		// WooCommerce's own reads are warmed in every case: they are outside the budget (SPEC §10).
		get_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
		$order->get_meta_data();
		get_post( $order->get_id() );
		if ( $warm_ours ) {
			// Warm our reads too, so the count does not depend on what an earlier test flushed (#96).
			get_option( 'perfson_prefix' );
			get_option( 'perfson_min_digits' );
			get_option( 'perfson_suffix', '' );
			get_option( 'perfson_date_format', 'none' );
			get_option( 'perfson_date_separator', '' );
			get_option( 'perfson_increment', 1 );
			get_option( 'perfson_reset', 'none' );
			get_option( 'perfson_reset_start', 1 );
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

		$all    = array();
		$ours   = array();
		$inside = false;
		foreach ( $log as $sql ) {
			if ( 'MARK save begins' === $sql ) {
				$inside = true;
			} elseif ( 'MARK save ends' === $sql ) {
				$inside = false;
			} else {
				$all[] = $sql;
				if ( ! $inside ) {
					$ours[] = $sql;
				}
			}
		}
		return array(
			'all'  => $all,
			'ours' => $ours,
		);
	}
}
