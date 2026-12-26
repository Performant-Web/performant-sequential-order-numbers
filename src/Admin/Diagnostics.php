<?php
/**
 * The Copy diagnostics text and the Site Health section.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Admin;

use Performant\SequentialOrderNumbers\Assign\Retry;
use Performant\SequentialOrderNumbers\Lifecycle;
use Performant\SequentialOrderNumbers\Log\EventLog;

/**
 * Builds the plain-text diagnostics block (CORE C8) the user copies and pastes to support, and the same fields
 * for Site Health → Info. Nothing personal, nothing sent anywhere (SPEC §7).
 */
class Diagnostics {

	public const SECTION = 'performant-sequential-order-numbers';

	private const LOG_LINES = 20;

	/**
	 * Hook the Site Health section (admin only).
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_filter( 'debug_information', array( self::class, 'add_section' ) );
		}
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param mixed $info The sections so far.
	 * @return array<string, mixed>
	 */
	public static function add_section( $info ): array {
		$info   = is_array( $info ) ? $info : array();
		$fields = array();
		foreach ( ( new self() )->fields() as $label => $value ) {
			$fields[ sanitize_key( $label ) . '-' . count( $fields ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Sequential Order Numbers', 'performant-sequential-order-numbers' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Print the heading, the read-only text and the Copy button (hidden until the script shows it).
	 */
	public static function render(): void {
		$text = ( new self() )->text();
		echo '<h2>' . esc_html__( 'Diagnostics', 'performant-sequential-order-numbers' ) . '</h2>';
		echo '<p><label for="perfson-diagnostics">' . esc_html__( 'Copy this and paste it when you ask for support. It holds no personal data and is never sent anywhere.', 'performant-sequential-order-numbers' ) . '</label></p>';
		echo '<p><textarea id="perfson-diagnostics" class="large-text code" rows="12" readonly="readonly">' . esc_textarea( $text ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="perfson-copy-diagnostics" hidden>' . esc_html__( 'Copy diagnostics', 'performant-sequential-order-numbers' ) . '</button> ';
		echo '<span id="perfson-copy-status" role="status" aria-live="polite"></span></p>';
	}

	/**
	 * The few lines that make the button work.
	 *
	 * @return string
	 */
	public static function script(): string {
		$done = wp_json_encode( __( 'Copied.', 'performant-sequential-order-numbers' ) );
		return "( function () {\n"
			. "var b = document.getElementById( 'perfson-copy-diagnostics' ), t = document.getElementById( 'perfson-diagnostics' ), s = document.getElementById( 'perfson-copy-status' );\n"
			. "if ( ! b || ! t || ! navigator.clipboard ) { return; }\n"
			. "b.hidden = false;\n"
			. "b.addEventListener( 'click', function () { navigator.clipboard.writeText( t.value ).then( function () { s.textContent = {$done}; } ); } );\n"
			. '}() );';
	}

	/**
	 * The whole block, one "Label: value" per line.
	 *
	 * @return string
	 */
	public function text(): string {
		$lines = array();
		foreach ( $this->fields() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		$lines[] = '';
		$lines[] = 'Log (newest first, UTC):';
		foreach ( ( new EventLog() )->recent( self::LOG_LINES ) as $row ) {
			// Cleaned like the other values: a line break in a logged message would split the entry across lines.
			$lines[] = $row['logged_at'] . ' | ' . $this->clean( (string) $row['event'] ) . ' | ' . $this->clean( (string) $row['message'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Label => value, single line each. Used by the text and by Site Health.
	 *
	 * @return array<string, string>
	 */
	public function fields(): array {
		global $wpdb, $wp_version;
		$status = ( new Status() )->read();
		$fields = array(
			'WordPress'                   => (string) $wp_version,
			'PHP'                         => PHP_VERSION,
			'Database server'             => $this->clean( (string) $wpdb->db_server_info() ),
			'Web server'                  => $this->clean( isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) : 'unknown' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned by clean().
			'WooCommerce'                 => defined( 'WC_VERSION' ) ? (string) WC_VERSION : 'not active',
			'Multisite'                   => is_multisite() ? 'yes' : 'no',
			'HPOS'                        => $status['hpos'] ? 'on' : 'off',
			'Plugin version'              => PERFSON_VERSION,
			'Prefix'                      => (string) get_option( 'perfson_prefix', '' ),
			'Minimum digits'              => (string) (int) get_option( 'perfson_min_digits', 1 ),
			'Last number given'           => (string) $status['last_number'],
			'Next number'                 => (string) $status['next_number'],
			'Keep data on uninstall'      => get_option( 'perfson_keep_data' ) ? 'on' : 'off',
			'Options table engine'        => $status['engine'] ?? 'unknown',
			'Orders waiting for a number' => $status['waiting'] . ( $status['waiting_capped'] ? ' or more' : '' ),
			'Pending retries'             => (string) $this->pending_retries(),
			'Next log clean-up (UTC)'     => $this->next_cleanup(),
			'Active plugins'              => $this->plugins(),
			'Theme'                       => $this->theme(),
			'Home URL'                    => $this->home(),
		);
		foreach ( $status['warnings'] as $i => $warning ) {
			$fields[ 'Warning ' . ( $i + 1 ) ] = $this->clean( $warning['level'] . ': ' . $warning['message'] . ' Fix: ' . $warning['fix'] );
		}
		return $fields;
	}

	/**
	 * Pending retry actions in our Action Scheduler group.
	 *
	 * @return int
	 */
	private function pending_retries(): int {
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( '\ActionScheduler' ) || ! \ActionScheduler::is_initialized() ) {
			return 0;
		}
		return count(
			as_get_scheduled_actions(
				array(
					'hook'     => Retry::HOOK,
					'group'    => Retry::GROUP,
					'status'   => 'pending',
					'per_page' => -1,
				),
				'ids'
			)
		);
	}

	/**
	 * The next nightly clean-up, or "not scheduled".
	 *
	 * @return string
	 */
	private function next_cleanup(): string {
		$time = wp_next_scheduled( Lifecycle::CLEANUP_HOOK );
		return $time ? gmdate( 'Y-m-d H:i:s', $time ) : 'not scheduled';
	}

	/**
	 * Active plugins, name and version only.
	 *
	 * @return string
	 */
	private function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$names = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$names[] = $this->clean( $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] );
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * The theme's name and version.
	 *
	 * @return string
	 */
	private function theme(): string {
		$theme = wp_get_theme();
		return $this->clean( (string) $theme->get( 'Name' ) . ' ' . (string) $theme->get( 'Version' ) );
	}

	/**
	 * The home URL's scheme and host, nothing else.
	 *
	 * @return string
	 */
	private function home(): string {
		$parts = wp_parse_url( home_url() );
		return is_array( $parts ) && isset( $parts['scheme'], $parts['host'] ) ? $parts['scheme'] . '://' . $parts['host'] : 'unknown';
	}

	/**
	 * Strip tags and line breaks so one value stays on one line.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function clean( string $value ): string {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $value ) ) ?? '' );
	}
}
