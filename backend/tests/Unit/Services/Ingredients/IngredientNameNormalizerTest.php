<?php

namespace Tests\Unit\Services\Ingredients;

use App\Services\Ingredients\IngredientNameNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IngredientNameNormalizerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'lower case and trimming' => ['  Milk, WHOLE ', 'milk, whole'],
            'all Polish letters' => ['ZAŻÓŁĆ GĘŚLĄ JAŹŃ', 'zazolc gesla jazn'],
            'l with stroke' => ['Łosoś wędzony', 'losos wedzony'],
            'decomposed input (NFD)' => ["Jo\u{0301}zefo\u{0301}w", 'jozefow'],
            'tabs, newlines and repeated spaces' => ["sok\t\t z \r\n pomarańczy", 'sok z pomaranczy'],
            'no-break and ideographic spaces' => ["\u{00A0}oliwa\u{3000}z\u{2003}oliwek\u{00A0}", 'oliwa z oliwek'],
            'zero-width space, BOM and soft hyphen' => ["\u{FEFF}po\u{200B}mi\u{00AD}dor", 'pomidor'],
            'NUL and other control characters' => ["ry\x00ż\x07", 'ryz'],
            'compatibility forms (full width)' => ['ＭＩＬＫ', 'milk'],
            'variant words are preserved' => ['Kurczak, surowy', 'kurczak, surowy'],
            'other diacritics are preserved' => ['Crème Brûlée', 'crème brûlée'],
            'wildcard characters are plain text' => ['Mleko 3,2% _bio_', 'mleko 3,2% _bio_'],
            'only whitespace' => [" \t\u{00A0}\u{3000} ", ''],
            'only invisible characters' => ["\u{200B}\u{FEFF}", ''],
            'empty string' => ['', ''],
        ];
    }

    #[DataProvider('names')]
    public function test_name_is_normalized(string $input, string $expected): void
    {
        $normalizer = new IngredientNameNormalizer;

        $this->assertSame($expected, $normalizer->normalize($input));
        // Stored values can be normalized again without changing.
        $this->assertSame($expected, $normalizer->normalize($expected));
    }

    public function test_invalid_utf8_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new IngredientNameNormalizer)->normalize("mleko\xB1");
    }
}
