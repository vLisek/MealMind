<?php

namespace App\Exceptions\Ingredients;

use InvalidArgumentException;

/**
 * A numeric catalog value that cannot be stored exactly as given. `reason` is a
 * stable code used by the import report and the API validation messages.
 */
class InvalidDecimalValue extends InvalidArgumentException
{
    public const NOT_NUMERIC = 'not_numeric';

    public const NEGATIVE = 'negative';

    public const TOO_PRECISE = 'too_precise';

    public const OUT_OF_RANGE = 'out_of_range';

    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct(match ($reason) {
            self::NOT_NUMERIC => 'The value is not a decimal number.',
            self::NEGATIVE => 'The value must not be negative.',
            self::TOO_PRECISE => 'The value has too many decimal places.',
            self::OUT_OF_RANGE => 'The value is out of the allowed range.',
        });
    }
}
