<?php
/**
 * The reset and the start, and the rule that the date is at least as fine as the reset (SPEC F15, §12 reset-rule).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Settings\Rules;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rules::reset(), Rules::reset_start(), Rules::reset_pair() and the POST route that applies them.
 */
class ResetRuleTest extends WP_UnitTestCase {

	private const ROUTE = '/performant-sequential-order-numbers/v1/settings';

	private const OPTIONS = array( 'last_number', 'date_format', 'date_separator', 'reset', 'reset_start', 'counter_period' );

	public function set_up() {
		parent::set_up();
		foreach ( self::OPTIONS as $name ) {
			delete_option( "perfson_$name" );
		}
		add_option( 'perfson_last_number', '0', '', 'no' );
		\WC_Install::create_roles();
		wp_roles()->for_site();
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
	}

	public function tear_down() {
		Storage::restore();
		foreach ( self::OPTIONS as $name ) {
			delete_option( "perfson_$name" );
		}
		parent::tear_down();
	}

	private function post( array $body ) {
		$request = new WP_REST_Request( 'POST', self::ROUTE );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_do_request( $request );
	}

	/**
	 * The formats each reset allows (F15).
	 *
	 * @return array<string, string[]>
	 */
	private static function allowed(): array {
		return array(
			'none'    => array( 'none', 'Y', 'y', 'Ym', 'ym', 'Ymd', 'ymd' ),
			'yearly'  => array( 'Y', 'y', 'Ym', 'ym', 'Ymd', 'ymd' ),
			'monthly' => array( 'Ym', 'ym', 'Ymd', 'ymd' ),
			'daily'   => array( 'Ymd', 'ymd' ),
		);
	}

	/**
	 * Every reset with every date format.
	 *
	 * @return array
	 */
	public function pairs(): array {
		$reasons = array(
			'yearly'  => 'A yearly reset needs the year in the date.',
			'monthly' => 'A monthly reset needs the month in the date.',
			'daily'   => 'A daily reset needs the day in the date.',
		);
		$cases   = array();
		foreach ( self::allowed() as $reset => $formats ) {
			foreach ( array_merge( array( 'none' ), Rules::DATE_FORMATS ) as $format ) {
				$ok                          = in_array( $format, $formats, true );
				$cases[ "$reset + $format" ] = array( $reset, $format, $ok ? null : $reasons[ $reset ] );
			}
		}
		return $cases;
	}

	/**
	 * The allowed pairs save; the others are refused with their reason on the reset field and nothing changes.
	 *
	 * @dataProvider pairs
	 * @param string      $reset  The reset.
	 * @param string      $format The date format.
	 * @param string|null $reason The refusal, or null when the pair is allowed.
	 */
	public function test_each_reset_with_each_date_format( string $reset, string $format, ?string $reason ) {
		$response = $this->post(
			array(
				'reset'          => $reset,
				'date_format'    => $format,
				'date_separator' => '-',
			)
		);
		if ( null === $reason ) {
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( $reset, get_option( 'perfson_reset' ) );
			$this->assertSame( $format, get_option( 'perfson_date_format' ) );
			return;
		}
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $reason, $response->as_error()->get_error_message() );
		$this->assertSame( 'reset', $response->as_error()->get_error_data()['field'] );
		foreach ( array( 'reset', 'date_format', 'date_separator', 'counter_period' ) as $name ) {
			$this->assertFalse( get_option( "perfson_$name" ), "perfson_$name" );
		}
	}

	public function test_the_date_changed_alone_is_refused_on_the_date_field() {
		update_option( 'perfson_reset', 'daily', false );
		update_option( 'perfson_date_format', 'ymd', false );
		update_option( 'perfson_date_separator', '-', false );

		$response = $this->post( array( 'date_format' => 'none' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'A daily reset needs the day in the date.', $response->as_error()->get_error_message() );
		$this->assertSame( 'date_format', $response->as_error()->get_error_data()['field'] );
		$this->assertSame( 'ymd', get_option( 'perfson_date_format' ) );
	}

	public function test_the_screen_posting_every_field_with_only_the_date_changed_is_refused_on_the_date_field() {
		update_option( 'perfson_reset', 'monthly', false );
		update_option( 'perfson_date_format', 'Ym', false );
		update_option( 'perfson_date_separator', '-', false );

		$response = $this->post(
			array(
				'reset'          => 'monthly',
				'date_format'    => 'Y',
				'date_separator' => '-',
			)
		);

		$this->assertSame( 'date_format', $response->as_error()->get_error_data()['field'] );
		$this->assertSame( 'Ym', get_option( 'perfson_date_format' ) );
	}

	public function test_an_empty_separator_with_a_reset_is_refused_on_the_reset_field() {
		update_option( 'perfson_date_format', 'Ym', false );

		$response = $this->post( array( 'reset' => 'monthly' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'A reset needs a separator after the date.', $response->as_error()->get_error_message() );
		$this->assertSame( 'reset', $response->as_error()->get_error_data()['field'] );
		$this->assertFalse( get_option( 'perfson_reset' ) );
	}

	public function test_emptying_the_separator_while_a_reset_is_on_is_refused_on_the_separator_field() {
		update_option( 'perfson_reset', 'yearly', false );
		update_option( 'perfson_date_format', 'Y', false );
		update_option( 'perfson_date_separator', '/', false );

		$response = $this->post( array( 'date_separator' => '' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'A reset needs a separator after the date.', $response->as_error()->get_error_message() );
		$this->assertSame( 'date_separator', $response->as_error()->get_error_data()['field'] );
		$this->assertSame( '/', get_option( 'perfson_date_separator' ) );
	}

	public function test_an_empty_separator_without_a_reset_still_saves() {
		$response = $this->post(
			array(
				'date_format'    => 'Ymd',
				'date_separator' => '',
			)
		);
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * The reset and the start accept only their lists and ranges.
	 */
	public function test_the_reset_and_start_values() {
		foreach ( array( 'none', 'yearly', 'monthly', 'daily' ) as $reset ) {
			$this->assertSame( $reset, Rules::reset( $reset ) );
		}
		foreach ( array( 'weekly', 'Daily', '', 1, null ) as $bad ) {
			$this->assertWPError( Rules::reset( $bad ) );
		}
		$this->assertSame( 1, Rules::reset_start( 1 ) );
		$this->assertSame( 999999999999999, Rules::reset_start( '999999999999999' ) );
		foreach ( array( 0, '0', '1.5', 1.5, '1000000000000000', '-1', 'a', '' ) as $bad ) {
			$this->assertWPError( Rules::reset_start( $bad ), (string) $bad );
		}
	}
}
