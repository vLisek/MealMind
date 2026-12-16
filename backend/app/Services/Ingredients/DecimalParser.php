<?php

namespace App\Services\Ingredients;

use App\Exceptions\Ingredients\InvalidDecimalValue;

/**
 * Parses decimal text for NUMERIC(precision, scale) columns without ever going
 * through float, so nothing is silently rounded.
 */
final class DecimalParser
{
    /**
     * @return string canonical form with exactly `$scale` decimal places
     *
     * @throws InvalidDecimalValue
     */
    public function parse(string $raw, int $precision, int $scale): string
    {
        if (preg_match('/\A-[0-9]+(\.[0-9]+)?\z/', $raw) === 1) {
            throw new InvalidDecimalValue(InvalidDecimalValue::NEGATIVE);
        }

        if (preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', $raw, $matches) !== 1) {
            throw new InvalidDecimalValue(InvalidDecimalValue::NOT_NUMERIC);
        }

        $integer = ltrim($matches[1], '0');
        // Trailing zeros carry no information, so dropping them is not rounding.
        $fraction = rtrim($matches[2] ?? '', '0');

        if (strlen($fraction) > $scale) {
            throw new InvalidDecimalValue(InvalidDecimalValue::TOO_PRECISE);
        }

        if (strlen($integer) > $precision - $scale) {
            throw new InvalidDecimalValue(InvalidDecimalValue::OUT_OF_RANGE);
        }

        return ($integer === '' ? '0' : $integer).'.'.str_pad($fraction, $scale, '0');
    }
}
