<?php
/**
 * Builds the order label from the prefix, the number and the minimum digits.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Format;

/**
 * Pure formatting: no hooks and no database. The perfson_label filter is applied by the Assigner.
 */
final class Label {

	/**
	 * Pads the number with zeros to the minimum digits. Digits are never cut: a longer number is kept whole.
	 *
	 * @param string $prefix     The prefix, already validated.
	 * @param int    $number     The order number.
	 * @param int    $min_digits Minimum number of digits, 1 to 12.
	 * @param string $suffix     The suffix after the number, already validated; empty for none (v0.1 labels).
	 * @param string $date       The date text with its separator from DateStamp::text(); empty for none.
	 * @return string
	 */
	public static function build( string $prefix, int $number, int $min_digits, string $suffix = '', string $date = '' ): string {
		return $prefix . $date . str_pad( (string) $number, $min_digits, '0', STR_PAD_LEFT ) . $suffix;
	}
}
