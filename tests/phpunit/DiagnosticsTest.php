<?php
/**
 * Admin\Diagnostics: the Copy diagnostics text and the Site Health section (CORE C8).
 *
 * @package Performant\SequentialOrderNumbers
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests use SQL on purpose.

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Admin\Diagnostics;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Log\EventLog;
use WP_UnitTestCase;

/**
 * Covers Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	/**
	 * Outside requests seen.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * A known prefix, an empty log, a secret option and a spy on outside requests.
	 */
	public function set_up() {
		parent::set_up();
		global $wpdb;
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'admin_email', 'owner-secret@example.org' );
		update_option( 'perfson_test_secret', 'hunter2-secret' );
		// The table may be missing when this class runs alone: install() creates it (idempotent).
		Lifecycle::install();
		$wpdb->query( 'DELETE FROM `' . esc_sql( Lifecycle::table_name() ) . '`' );
		$this->requests = 0;
		add_filter(
			'pre_http_request',
			function () {
				++$this->requests;
				return new \WP_Error( 'blocked', 'blocked' );
			}
		);
	}

	/**
	 * Every label, our prefix, the newest 20 of 25 lines, and nothing personal.
	 */
	public function test_text_has_the_labels_and_no_secrets() {
		$log = new EventLog();
		for ( $i = 1; $i <= 25; $i++ ) {
			$log->record( 'test', 'line-' . $i );
		}
		$text = ( new Diagnostics() )->text();

		foreach ( array( 'WordPress:', 'PHP:', 'Database server:', 'Web server:', 'WooCommerce:', 'Multisite:', 'HPOS:', 'Plugin version:', 'Prefix: WEB-', 'Minimum digits:', 'Last number given:', 'Next number:', 'Keep data on uninstall:', 'Options table engine:', 'Orders waiting for a number:', 'Pending retries:', 'Next log clean-up (UTC):', 'Active plugins:', 'Theme:', 'Home URL:' ) as $label ) {
			$this->assertStringContainsString( $label, $text );
		}
		$this->assertStringContainsString( 'line-25', $text );
		$this->assertStringContainsString( 'line-6', $text );
		$this->assertStringNotContainsString( 'line-5 ', $text . ' ' );
		$this->assertLessThan( strpos( $text, 'line-24' ), strpos( $text, 'line-25' ) );
		$this->assertStringNotContainsString( 'owner-secret@example.org', $text );
		$this->assertStringNotContainsString( 'hunter2-secret', $text );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * A log message with line breaks stays on one line, so each entry is one line in the block.
	 */
	public function test_log_rows_are_one_line_each() {
		$log = new EventLog();
		$log->record( "test\nevent", "first line\nsecond line" );
		$lines = explode( "\n", ( new Diagnostics() )->text() );
		$rows  = array_values( array_filter( $lines, fn( $line ) => false !== strpos( $line, 'first line' ) ) );
		$this->assertCount( 1, $rows );
		$this->assertStringContainsString( 'first line second line', $rows[0] );
		$this->assertStringContainsString( 'test event', $rows[0] );
		$this->assertNotContains( 'second line', $lines );
	}

	/**
	 * Only scheme and host of the home URL.
	 */
	public function test_home_url_has_no_path() {
		update_option( 'home', 'https://shop.example.org/secret-path' );
		$text = ( new Diagnostics() )->text();
		$this->assertStringContainsString( 'Home URL: https://shop.example.org', $text );
		$this->assertStringNotContainsString( 'secret-path', $text );
	}

	/**
	 * The screen has the labelled textarea holding the text.
	 */
	public function test_render_prints_the_labelled_textarea() {
		ob_start();
		Diagnostics::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<label for="perfson-diagnostics">', $html );
		$this->assertStringContainsString( '<textarea id="perfson-diagnostics"', $html );
		$this->assertStringContainsString( 'Prefix: WEB-', $html );
		$this->assertStringContainsString( 'id="perfson-copy-diagnostics" hidden', $html );
		$this->assertSame( 0, $this->requests );
	}

	/**
	 * Site Health has our section with the same values.
	 */
	public function test_site_health_section_matches_the_text() {
		set_current_screen( 'dashboard' );
		Diagnostics::init();
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
		$this->assertArrayHasKey( Diagnostics::SECTION, $info );
		$text = ( new Diagnostics() )->text();
		foreach ( $info[ Diagnostics::SECTION ]['fields'] as $field ) {
			$this->assertStringContainsString( $field['label'] . ': ' . $field['value'], $text );
		}
		$this->assertNotEmpty( $info[ Diagnostics::SECTION ]['fields'] );
	}

	/**
	 * The "Next number" line is the counter plus the increment.
	 */
	public function test_next_number_line_follows_the_increment() {
		update_option( 'perfson_last_number', '1050' );
		update_option( 'perfson_increment', 10 );
		$this->assertStringContainsString( 'Next number: 1060', ( new Diagnostics() )->text() );
		delete_option( 'perfson_increment' );
	}
}
