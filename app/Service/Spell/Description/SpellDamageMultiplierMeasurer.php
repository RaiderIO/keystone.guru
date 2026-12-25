<?php

namespace App\Service\Spell\Description;

use App\Service\Spell\Description\Dtos\SpellAmountMultipliers;
use App\Service\Spell\Description\Dtos\SpellDamageMeasurement;
use App\Service\Spell\Description\Dtos\SpellDamageMeasurementOutcome;
use App\Service\Spell\Description\Dtos\SpellDescriptionValue;
use App\Service\Spell\Description\Dtos\SpellDescriptionValueKind;

/**
 * Works out a spell's damage multiplier from the text the game shows for it.
 *
 * Our description and the game's come from the same template, so they share their words. The numbers are
 * matched by the words around them and never by their position: the game's text also holds numbers ours
 * lacks, such as a radius we could not resolve.
 */
class SpellDamageMultiplierMeasurer
{
    /** The game stores creature damage in tenths of the content's expected damage. */
    private const float COEFFICIENT_SCALE = 10.0;

    /**
     * Below this a number is the bare coefficient rather than a scaled amount - a real multiplier is in
     * the hundreds at least.
     */
    private const float SCALED_THRESHOLD = 100.0;

    /** Wowhead shows whole amounts, so the real one is up to half a point away. */
    private const float ROUNDING_ERROR = 0.51;

    /** Wowhead shows a fixed number with one decimal: a period of 0.25 sec reads as 0.3. */
    private const float FIXED_NUMBER_ROUNDING_ERROR = 0.051;

    private const string NUMBER_PATTERN = '(?<![\d.,])(?>\d[\d,]*(?:\.\d+)?)';

    /**
     * @param array<int, SpellDescriptionValue> $values
     */
    public function measure(string $format, array $values, string $tooltip): SpellDamageMeasurement
    {
        [$pattern, $expected] = $this->buildPattern($format, $values);

        if ($pattern === null || preg_match_all($pattern, $tooltip, $matches, PREG_SET_ORDER) !== 1) {
            return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Unmatched);
        }

        $amounts            = [];
        $hasBareCoefficient = false;
        foreach ($expected as $index => $value) {
            $shown = $this->toFloat($matches[0][$index + 1]);

            if (is_float($value)) {
                if (abs($value - $shown) > self::FIXED_NUMBER_ROUNDING_ERROR) {
                    return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Disagreed);
                }

                continue;
            }

            $coefficient = $value->coefficient ?? 0.0;

            if ($coefficient <= 0.0) {
                continue;
            }

            if ($shown / $coefficient * self::COEFFICIENT_SCALE > self::SCALED_THRESHOLD) {
                $amounts[] = [
                    'coefficient' => $coefficient,
                    'shown'       => $shown,
                    'isHealing'   => $value->kind === SpellDescriptionValueKind::Healing,
                ];
            } else {
                $hasBareCoefficient = true;
            }
        }

        if ($amounts === []) {
            return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::NotScaled);
        }

        if ($hasBareCoefficient) {
            return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Disagreed, amounts: $amounts);
        }

        $multiplier = $this->getSharedMultiplier($amounts);

        if ($multiplier !== null) {
            return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Measured, $multiplier, $amounts);
        }

        // Healing and absorbs come out about half as high as damage with the same coefficient
        $damageMultiplier  = $this->getSharedMultiplier(array_filter($amounts, static fn(array $amount): bool => !$amount['isHealing']));
        $healingMultiplier = $this->getSharedMultiplier(array_filter($amounts, static fn(array $amount): bool => $amount['isHealing']));

        if ($damageMultiplier === null || $healingMultiplier === null) {
            return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Disagreed, amounts: $amounts);
        }

        return new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Measured, $damageMultiplier, $amounts, $healingMultiplier);
    }

    /**
     * Whether the multipliers give the amounts the game shows, give or take the rounding.
     */
    public function givesShownAmounts(SpellDamageMeasurement $measurement, float $multiplier, ?float $healingMultiplier = null): bool
    {
        $multipliers = new SpellAmountMultipliers($multiplier, $healingMultiplier);

        return array_all(
            $measurement->amounts,
            static fn(array $amount): bool => abs(round(
                $amount['coefficient'] / self::COEFFICIENT_SCALE * $multipliers->getForKind($amount['isHealing'] ? SpellDescriptionValueKind::Healing : SpellDescriptionValueKind::Damage),
            ) - $amount['shown']) <= 1.0,
        );
    }

    /**
     * @param  array<int, array{coefficient: float, shown: float, isHealing: bool}> $amounts
     * @return float|null                                                           null when there are none, or when no single multiplier gives them all
     */
    private function getSharedMultiplier(array $amounts): ?float
    {
        if ($amounts === []) {
            return null;
        }

        $lowest  = max(array_map(static fn(array $amount): float => ($amount['shown'] - self::ROUNDING_ERROR) / $amount['coefficient'], $amounts));
        $highest = min(array_map(static fn(array $amount): float => ($amount['shown'] + self::ROUNDING_ERROR) / $amount['coefficient'], $amounts));

        if ($lowest > $highest) {
            return null;
        }

        // The largest amount has lost the least to rounding
        $largest = array_reduce($amounts, static fn(?array $carry, array $amount): array => $carry === null || $amount['shown'] > $carry['shown'] ? $amount : $carry);

        return round($largest['shown'] / $largest['coefficient'] * self::COEFFICIENT_SCALE, 4);
    }

    /**
     * The words of our description in order, with a group for every number in it.
     *
     * @param  array<int, SpellDescriptionValue>                                 $values
     * @return array{0: string|null, 1: array<int, SpellDescriptionValue|float>} the pattern, and per group the value or the fixed number it stands for
     */
    private function buildPattern(string $format, array $values): array
    {
        $pattern        = '';
        $expected       = [];
        $previousIsWord = false;

        foreach ($this->tokenize($format) as $token) {
            $value = null;

            if (preg_match('/^%(\d+)\$s$/', $token, $matches) === 1) {
                $value = $values[(int)$matches[1] - 1] ?? null;

                if ($value === null) {
                    return [null, []];
                }
            }

            // A value that does not scale carries its unit in its text ("10 sec")
            $parts = $value === null || $value->kind->isScalable() ? [$value ?? $token] : $this->tokenize($value->text);

            foreach ($parts as $part) {
                $isWord = is_string($part) && !ctype_digit($part[0]);

                if ($pattern !== '') {
                    // A number ours lacks, with its unit ("for 30 sec to"). Only between two words: next to
                    // one of our own numbers it could be taken for ours
                    $pattern .= $previousIsWord && $isWord
                        ? sprintf('[^\p{L}\d]*(?:%s[^\p{L}\d]*(?:\p{L}+[^\p{L}\d]+)??)?', self::NUMBER_PATTERN)
                        : '[^\p{L}\d]*';
                }

                $previousIsWord = $isWord;

                if ($isWord) {
                    // A link in the game's text ends before the plural: "Raging Squall s"
                    $pattern .= sprintf('(?<!\p{L})%s(?!\p{L})', preg_replace('/(?<=\p{L})s$/u', '\s*s', $part));

                    continue;
                }

                $pattern .= sprintf('(%s)', self::NUMBER_PATTERN);
                $expected[] = is_string($part) ? $this->toFloat($part) : $part;
            }
        }

        return [$pattern === '' ? null : sprintf('/%s/iu', $pattern), $expected];
    }

    /**
     * @return array<int, string> the placeholders, numbers and words of a text
     */
    private function tokenize(string $text): array
    {
        return preg_match_all('/%\d+\$s|\d[\d,]*(?:\.\d+)?|\p{L}+/u', $text, $matches) === false ? [] : $matches[0];
    }

    private function toFloat(string $number): float
    {
        return (float)str_replace(',', '', $number);
    }
}
