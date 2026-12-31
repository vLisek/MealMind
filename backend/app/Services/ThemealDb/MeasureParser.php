<?php

namespace App\Services\ThemealDb;

use App\Enums\MeasurementSystem;
use App\Enums\UnitDimension;
use App\Models\Unit;
use App\Services\Units\UnitResolver;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Deterministic reader of TheMealDB measure texts (#52). The rules are listed
 * in docs/themealdb-import.md. It never invents a quantity: whatever is not
 * stated clearly stays unknown, and the caller keeps the original text.
 *
 * Spoons and cups are read as metric measures (5, 15 and 250 ml), the agreed
 * convention for this source.
 */
class MeasureParser
{
    private const FRACTIONS = [
        '½' => '1/2', '⅓' => '1/3', '⅔' => '2/3', '¼' => '1/4', '¾' => '3/4',
        '⅛' => '1/8', '⅜' => '3/8', '⅝' => '5/8', '⅞' => '7/8', '⅕' => '1/5',
    ];

    private const METRIC = '(?:g|kg|mg|ml|l|cl|dl|grams?|litres?|liters?)';

    private const IMPERIAL = '(?:oz|lbs?|pounds?|ounces?|fl\s?oz|cups?|pints?|tsp|tbsp)';

    /** Words between the number and the unit that do not change the unit. */
    private const SIZE_WORDS = ['large', 'small', 'medium', 'big', 'heaped', 'level', 'rounded', 'generous', 'scant', 'good'];

    /** Words that may follow a bare count of items. */
    private const PREPARATION_WORDS = [
        'large', 'small', 'medium', 'big', 'whole', 'chopped', 'sliced', 'diced', 'beaten', 'minced', 'crushed',
        'peeled', 'grated', 'shredded', 'skinned', 'finely', 'thinly', 'roughly', 'freshly', 'free-range', 'and',
    ];

    /** @var array<string, ?string> */
    private array $units = [];

    public function __construct(
        private readonly UnitResolver $resolver,
    ) {}

    /**
     * @param  bool  $countable  whether a number without a unit means pieces
     */
    public function parse(?string $measure, bool $countable = false): ParsedMeasure
    {
        $text = $this->prepare($measure ?? '');

        if ($text === '') {
            return ParsedMeasure::without(MeasureStatus::Missing);
        }

        // Metric and imperial forms of one amount ("75g/3oz"): the metric one.
        $text = $this->preferMetric($text);

        // "2-1/2" is two and a half, not a range.
        $text = preg_replace('~\A(\d+)-(\d+/\d+)~', '$1 $2', $text);

        // A range may repeat the unit: "1 clove to 2 cloves".
        if (preg_match('~\d.*?(?:\s(?:to|or)\s+|[-–]\s*)\d|\d\s*x\s*\d|\+|\d,\d~u', $text) === 1) {
            return ParsedMeasure::without(MeasureStatus::Ambiguous);
        }

        if (preg_match('~\A(?<number>\d+ \d+/\d+|\d+/\d+|\d+(?:\.\d+)?|\.\d+)(?<rest>.*)\z~s', $text, $match) !== 1) {
            // A unit word alone ("pinch", "handful") says nothing about the amount.
            return ParsedMeasure::without(MeasureStatus::Descriptive);
        }

        $quantity = $this->decimal($match['number']);

        if ($quantity === null) {
            return ParsedMeasure::without(MeasureStatus::Invalid);
        }

        $words = preg_split('~[\s,;]+~', ltrim($match['rest'], ' -'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return $this->pieces($quantity, $countable);
        }

        $unit = $this->unitAtStart($words);

        if ($unit !== null) {
            // "3lb 5oz", "1 cup plus 2 tbsp": a second amount would be lost.
            // A counted pack may state its size ("1 can 400g").
            if (preg_match('~\d~', $match['rest']) === 1 && $this->isMeasured($unit)) {
                return ParsedMeasure::without(MeasureStatus::Ambiguous);
            }

            return ParsedMeasure::parsed($quantity, $unit);
        }

        // "1 chopped", "2 large": a count of the ingredient itself.
        foreach ($words as $word) {
            if (! in_array(rtrim($word, '.'), self::PREPARATION_WORDS, true)) {
                return ParsedMeasure::without(MeasureStatus::Descriptive);
            }
        }

        return $this->pieces($quantity, $countable);
    }

    private function pieces(string $quantity, bool $countable): ParsedMeasure
    {
        return $countable
            ? ParsedMeasure::parsed($quantity, 'piece')
            : ParsedMeasure::without(MeasureStatus::Descriptive);
    }

    private function prepare(string $measure): string
    {
        // Before NFKC, which would glue "1½" into "11⁄2".
        foreach (self::FRACTIONS as $symbol => $fraction) {
            $measure = str_replace($symbol, " {$fraction} ", $measure);
        }

        $measure = str_replace('⁄', '/', $measure);
        $measure = \Normalizer::normalize($measure, \Normalizer::FORM_KC) ?: '';
        $measure = mb_strtolower(trim(preg_replace('~[\s\p{Z}]+~u', ' ', $measure)));

        // "8 oz (225g)": the stated metric amount, before notes are dropped.
        $amount = '(?:\d+ \d+/\d+|\d+/\d+|\d+(?:\.\d+)?)\s?';
        $measure = preg_replace(
            '~\A'.$amount.self::IMPERIAL.'\.?\s?\(\s*(?:about |approx\.? )?('.$amount.self::METRIC.')\s*\)~',
            '$1',
            $measure,
        );
        $measure = preg_replace('~\([^)]*\)~', ' ', $measure);

        return trim(preg_replace('~ +~', ' ', $measure));
    }

    private function preferMetric(string $text): string
    {
        $amount = '(?:\d+ \d+/\d+|\d+/\d+|\d+(?:\.\d+)?)\s?';

        if (preg_match('~\A(?<first>'.$amount.self::METRIC.')\s*/\s*'.$amount.self::IMPERIAL.'\b(?<rest>.*)\z~', $text, $match) === 1) {
            return trim($match['first'].$match['rest']);
        }

        if (preg_match('~\A'.$amount.self::IMPERIAL.'\s*/\s*(?<second>'.$amount.self::METRIC.'\b.*)\z~', $text, $match) === 1) {
            return $match['second'];
        }

        return $text;
    }

    /**
     * @param  list<string>  $words
     */
    private function unitAtStart(array $words): ?string
    {
        while ($words !== [] && in_array($words[0], self::SIZE_WORDS, true)) {
            array_shift($words);
        }

        if ($words === []) {
            return null;
        }

        // Two words first, for "fl oz" and "fluid ounces".
        if (isset($words[1]) && ($unit = $this->resolve($words[0].' '.$words[1])) !== null) {
            return $unit;
        }

        return $this->resolve($words[0]);
    }

    private function resolve(string $label): ?string
    {
        if (! array_key_exists($label, $this->units)) {
            $this->units[$label] = $this->resolver->resolve($label, MeasurementSystem::Metric)->unit?->code;
        }

        return $this->units[$label];
    }

    private function isMeasured(string $unitCode): bool
    {
        return Unit::query()->where('code', $unitCode)->value('dimension') !== UnitDimension::Count;
    }

    private function decimal(string $number): ?string
    {
        $value = BigRational::of(0);

        foreach (explode(' ', $number) as $part) {
            if (str_contains($part, '/')) {
                [$top, $bottom] = explode('/', $part);

                if ((int) $bottom === 0) {
                    return null;
                }

                $value = $value->plus(BigRational::ofFraction($top, $bottom));
            } else {
                $value = $value->plus(BigDecimal::of(str_starts_with($part, '.') ? "0{$part}" : $part));
            }
        }

        $decimal = $value->toScale(6, RoundingMode::HalfUp);

        if ($decimal->isLessThanOrEqualTo(0) || $decimal->isGreaterThanOrEqualTo(100_000_000)) {
            return null;
        }

        return (string) $decimal;
    }
}
