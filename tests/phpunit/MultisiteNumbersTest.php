<?php
/**
 * Multisite: each site has its own counter, settings and log (SPEC §11, §12).
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Tests;

use Performant\SequentialOrderNumbers\Assign\Assigner;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Log\EventLog;
use Performant\SequentialOrderNumbers\Tests\Helpers\Storage;
use WP_UnitTestCase;

/**
 * Two sites with the same prefix number in parallel sequences. Runs in the multisite PHPUnit run only.
 */
class MultisiteNumbersTest extends WP_UnitTestCase {

	/**
	 * The second site, deleted afterwards.
	 *
	 * @var int
	 */
	private $site_id = 0;

	public function set_up() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		parent::set_up();
	}

	public function tear_down() {
		if ( $this->site_id ) {
			switch_to_blog( $this->site_id );
			delete_option( 'perfson_last_number' );
			restore_current_blog();
			wp_delete_site( $this->site_id );
		}
		delete_option( 'perfson_last_number' );
		delete_option( 'perfson_prefix' );
		Storage::restore();
		parent::tear_down();
	}

	/**
	 * Sets the prefix, installs the plugin's table and numbers one order, on the current site.
	 *
	 * @return string The label.
	 */
	private function number_one_order_here(): string {
		Lifecycle::install();
		update_option( 'perfson_prefix', 'WEB-' );
		update_option( 'perfson_min_digits', 1 );
		delete_option( 'perfson_last_number' );
		add_option( 'perfson_last_number', '0', '', 'no' );
		$order = Storage::create_order( 'processing' );
		$this->assertSame( Assigner::NUMBERED, ( new Assigner() )->assign( $order ) );
		return Storage::stored_meta( $order->get_id(), '_perfson_label' )[0];
	}

	public function test_two_sites_number_in_parallel_with_their_own_counter_and_log() {
		Storage::use_hpos( false );
		$this->site_id = self::factory()->blog->create();

		$label_one = $this->number_one_order_here();
		( new EventLog() )->record( 'test', 'site one line' );
		$counter_one = get_option( 'perfson_last_number' );

		switch_to_blog( $this->site_id );
		$label_two = $this->number_one_order_here();
		( new EventLog() )->record( 'test', 'site two line' );
		$counter_two = get_option( 'perfson_last_number' );
		$log_two     = wp_list_pluck( ( new EventLog() )->recent( 50, 'test' ), 'message' );
		restore_current_blog();

		$log_one = wp_list_pluck( ( new EventLog() )->recent( 50, 'test' ), 'message' );

		$this->assertSame( 'WEB-1', $label_one );
		$this->assertSame( 'WEB-1', $label_two );
		$this->assertSame( '1', (string) $counter_one );
		$this->assertSame( '1', (string) $counter_two );
		$this->assertContains( 'site two line', $log_two );
		$this->assertNotContains( 'site two line', $log_one );
		$this->assertContains( 'site one line', $log_one );
	}
}
