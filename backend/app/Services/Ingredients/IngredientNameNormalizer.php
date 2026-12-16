<?php

namespace App\Services\Ingredients;

use InvalidArgumentException;
use Normalizer;

/**
 * The single source of the `normalized_name` form used by the importer, the
 * catalog CRUD and the search (#45). The original name is kept separately for
 * presentation; clients never send the normalized form.
 *
 * Only Polish letters are folded to ASCII. Other diacritics, punctuation and
 * product variants ("raw", "cooked") are preserved.
 */
final class IngredientNameNormalizer
{
    private const POLISH_FOLDING = [
        'ą' => 'a',
        'ć' => 'c',
        'ę' => 'e',
        'ł' => 'l',
        'ń' => 'n',
        'ó' => 'o',
        'ś' => 's',
        'ź' => 'z',
        'ż' => 'z',
    ];

    /**
     * Returns an empty string when nothing searchable is left; callers must
     * reject that instead of storing it. NFKC can make the result longer than
     * the input, so column limits have to be checked on the returned value.
     */
    public function normalize(string $name): string
    {
        if (! mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidArgumentException('The name must be valid UTF-8.');
        }

        $value = Normalizer::normalize($name, Normalizer::FORM_KC);

        // Control and format characters (NUL, zero-width space, BOM, soft
        // hyphen) are removed; the ones that are whitespace are kept for the
        // collapsing step below.
        $value = preg_replace('/(?!\s)[\p{Cc}\p{Cf}]/u', '', $value);
        $value = preg_replace('/[\s\p{Z}]+/u', ' ', $value);
        $value = mb_strtolower(trim($value, ' '), 'UTF-8');

        return strtr(Normalizer::normalize($value, Normalizer::FORM_KC), self::POLISH_FOLDING);
    }
}
