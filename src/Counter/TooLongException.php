<?php
/**
 * Thrown when the counter plus the increment would be longer than 15 digits.
 *
 * @package Performant\SequentialOrderNumbers
 */

namespace Performant\SequentialOrderNumbers\Counter;

/**
 * The next number does not fit (SPEC F13). Nothing was changed.
 */
final class TooLongException extends \RuntimeException {
}
