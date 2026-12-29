<?php
/**
 * The data behind the status block.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Counter\Counter;
use Performant\SequentialOrderNumbers\Format\Preview;
use Performant\SequentialOrderNumbers\Log\EventLog;

/**
 * Reads the counter, the storage engine, the orders waiting for a number and the warnings (SPEC F3, F7, F9, §11).
 * Prints nothing and adds no hooks; at most 4 queries of its own (§10).
 */
class Status {

	private const WAITING_LIMIT = 500;
	private const GAVE_UP_LIMIT = 20;
	private const LEARN_MORE    = 'https://performantweb.com/guides';
	private const OUR_NAMESPACE = 'Performant\\SequentialOrderNumbers\\';
	private const STATUSES      = array( 'processing', 'completed' );

	/**
	 * The state and the warnings.
	 *
	 * @return array<string, mixed>
	 */
	public function read(): array {
		$last    = ( new Counter() )->last();
		$next    = $this->next_number( $last );
		$engine  = $this->engine();
		$waiting = $this->waiting();
		$gave_up = $this->gave_up();

		return array(
			'last_number'    => $last,
			'next_number'    => $next,
			'engine'         => $engine,
			'hpos'           => OrderUtil::custom_orders_table_usage_is_enabled(),
			'waiting'        => count( $waiting ),
			'waiting_capped' => count( $waiting ) >= self::WAITING_LIMIT,
			'gave_up'        => $gave_up,
			'warnings'       => $this->warnings( $engine, $gave_up, $next ),
		);
	}

	/**
	 * The number the next order would get, by the counter's own rule (F15); nothing is written.
	 *
	 * @param int $last The counter.
	 * @return int
	 */
	private function next_number( int $last ): int {
		$reset = (string) get_option( 'perfson_reset', 'none' );
		return Preview::next(
			array(
				'increment'   => (int) get_option( 'perfson_increment', 1 ),
				'reset'       => in_array( $reset, array( 'yearly', 'monthly', 'daily' ), true ) ? $reset : 'none',
				'reset_start' => (int) get_option( 'perfson_reset_start', 1 ),
				'period'      => (string) get_option( 'perfson_counter_period', '' ),
			),
			$last,
			time()
		)['number'];
	}

	/**
	 * The options table's storage engine, or null when it can't be read. Protected so a test can replace it.
	 *
	 * @return string|null
	 */
	protected function engine(): ?string {
		global $wpdb;
		$suppress = $wpdb->suppress_errors();
		$engine   = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $wpdb->options ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return is_string( $engine ) && '' !== $engine ? $engine : null;
	}

	/**
	 * Ids of Processing or Completed orders with no number, newest first, at most 500.
	 *
	 * @return int[]
	 */
	private function waiting(): array {
		$ids = $this->unnumbered(
			array(
				'limit'   => self::WAITING_LIMIT,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);
		return array_map( static fn( $id ): int => (int) $id, $ids );
	}

	/**
	 * Orders in a numbering status without a number. HPOS takes the meta query as an argument; legacy posts
	 * storage refuses it there, so it is added to the post query for this one call.
	 *
	 * @param array<string, mixed> $args Further query arguments.
	 * @return array<int, mixed> WC_Order objects, or ids when 'return' is 'ids'.
	 */
	private function unnumbered( array $args ): array {
		$args   = array_merge(
			array(
				'type'   => 'shop_order',
				'status' => self::STATUSES,
			),
			$args
		);
		$meta   = array(
			array(
				'key'     => Assigner::NUMBER_META,
				'compare' => 'NOT EXISTS',
			),
		);
		$hpos   = OrderUtil::custom_orders_table_usage_is_enabled();
		$legacy = static function ( array $query ) use ( $meta ): array {
			$query['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			return $query;
		};
		if ( $hpos ) {
			$args['meta_query'] = $meta; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		} else {
			add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy );
		}
		$orders = wc_get_orders( $args );
		remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy );
		return $orders;
	}

	/**
	 * Orders the retry gave up on that still have no number, newest log line first.
	 *
	 * @return array<int, array{order_id: int, edit_url: string}>
	 */
	private function gave_up(): array {
		$ids = array();
		foreach ( ( new EventLog() )->recent( 100, 'gave_up' ) as $line ) {
			$id = (int) $line['order_id'];
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		if ( ! $ids ) {
			return array();
		}
		$orders = $this->unnumbered(
			array(
				'include' => array_values( $ids ),
				'limit'   => count( $ids ),
			)
		);
		$by_id  = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order ) {
				$by_id[ $order->get_id() ] = $order;
			}
		}
		$found = array();
		foreach ( $ids as $id ) {
			if ( isset( $by_id[ $id ] ) && count( $found ) < self::GAVE_UP_LIMIT ) {
				$found[] = array(
					'order_id' => $id,
					'edit_url' => (string) $by_id[ $id ]->get_edit_order_url(), // @phpstan-ignore method.notFound
				);
			}
		}
		return $found;
	}

	/**
	 * Every detected problem, with its cause, a fix and a link (design-guidance 14).
	 *
	 * @param string|null                                        $engine  The storage engine.
	 * @param array<int, array{order_id: int, edit_url: string}> $gave_up The orders given up on.
	 * @param int                                                $next    The number the next order would get.
	 * @return array<int, array<string, string>>
	 */
	private function warnings( ?string $engine, array $gave_up, int $next ): array {
		$warnings = array();
		if ( $next > Counter::MAX ) {
			$warnings[] = $this->warning(
				'too_long',
				'red',
				__( 'The next number would be longer than 15 digits, so new orders are not numbered.', 'performant-sequential-order-numbers' ),
				__( 'Lower the increment.', 'performant-sequential-order-numbers' )
			);
		}
		if ( $gave_up ) {
			$count      = count( $gave_up );
			$warnings[] = $this->warning(
				'gave_up',
				'red',
				/* translators: %d: number of orders */
				1 === $count ? __( '1 order is waiting for a number.', 'performant-sequential-order-numbers' ) : sprintf( __( '%d orders are waiting for a number.', 'performant-sequential-order-numbers' ), $count ),
				__( 'Open the order and save it again as Processing, or check the log below.', 'performant-sequential-order-numbers' )
			);
		}
		if ( null !== $engine && 0 !== strcasecmp( $engine, 'InnoDB' ) ) {
			$warnings[] = $this->warning(
				'not_innodb',
				'amber',
				__( 'A failed save could leave a hole in the numbers on this database', 'performant-sequential-order-numbers' ),
				__( 'Ask your host to convert the options table to InnoDB.', 'performant-sequential-order-numbers' )
			);
		}
		if ( '' === (string) get_option( 'perfson_prefix', '' ) ) {
			$warnings[] = $this->warning(
				'empty_prefix',
				'amber',
				__( "Orders waiting for payment show WooCommerce's own number, which can be the same as a number given here. A prefix keeps them apart.", 'performant-sequential-order-numbers' ),
				__( 'Enter a prefix above.', 'performant-sequential-order-numbers' )
			);
		}
		$other = $this->conflicting_callback();
		if ( null !== $other ) {
			$warnings[] = $this->warning(
				'conflict',
				'amber',
				/* translators: %s: the other plugin's callback */
				sprintf( __( 'Another plugin also changes order numbers (%s). Orders may show its number instead of the one given here.', 'performant-sequential-order-numbers' ), $other ),
				__( 'Turn off the other order-number plugin.', 'performant-sequential-order-numbers' )
			);
		}
		return $warnings;
	}

	/**
	 * Builds one warning.
	 *
	 * @param string $code    Stable key.
	 * @param string $level   red or amber.
	 * @param string $message The cause.
	 * @param string $fix     What to do.
	 * @return array<string, string>
	 */
	private function warning( string $code, string $level, string $message, string $fix ): array {
		return array(
			'code'       => $code,
			'level'      => $level,
			'message'    => $message,
			'fix'        => $fix,
			'learn_more' => self::LEARN_MORE,
		);
	}

	/**
	 * The name of a callback on woocommerce_order_number that isn't ours and runs at priority 10 or later.
	 *
	 * @return string|null
	 */
	private function conflicting_callback(): ?string {
		global $wp_filter;
		$hook = $wp_filter['woocommerce_order_number'] ?? null;
		if ( ! $hook instanceof \WP_Hook ) {
			return null;
		}
		foreach ( $hook->callbacks as $priority => $callbacks ) {
			if ( $priority < 10 ) {
				continue;
			}
			foreach ( $callbacks as $callback ) {
				$name = $this->callback_name( $callback['function'] );
				if ( null === $name || 0 !== strpos( $name, self::OUR_NAMESPACE ) ) {
					return $name ?? __( 'an unnamed function', 'performant-sequential-order-numbers' );
				}
			}
		}
		return null;
	}

	/**
	 * A readable name: Class::method, the function name, or null for a closure.
	 *
	 * @param mixed $function The registered callback.
	 * @return string|null
	 */
	private function callback_name( $function ): ?string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames
		if ( is_string( $function ) ) {
			return ltrim( $function, '\\' );
		}
		if ( is_array( $function ) && isset( $function[0], $function[1] ) ) {
			$class = is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0];
			return $class . '::' . $function[1];
		}
		if ( is_object( $function ) && ! $function instanceof \Closure ) {
			return get_class( $function ) . '::__invoke';
		}
		return null;
	}
}
