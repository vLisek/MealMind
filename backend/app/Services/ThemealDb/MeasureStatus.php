<?php

namespace App\Services\ThemealDb;

enum MeasureStatus: string
{
    /** Quantity and unit are both known. */
    case Parsed = 'parsed';

    /** No measure was given. */
    case Missing = 'missing';

    /** Words without a usable number or unit ("to taste", "1 knob"). */
    case Descriptive = 'descriptive';

    /** Several readings are possible ("2-3 tbsp", "2 x 400g"). */
    case Ambiguous = 'ambiguous';

    /** A number that cannot be stored ("0 g", "1/0 cup"). */
    case Invalid = 'invalid';
}
