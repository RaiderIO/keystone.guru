<?php

namespace App\Service\Spell\Description;

use App\Models\Spell\Spell;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\Spell\Description\Dtos\SpellDamageCalibrationResult;
use App\Service\Spell\Description\Dtos\SpellDamageMeasurement;
use App\Service\Spell\Description\Dtos\SpellDamageMeasurementOutcome;
use App\Service\Spell\Description\Dtos\SpellDescriptionValue;
use App\Service\Spell\Description\Logging\SpellDamageCalibrationServiceLoggingInterface;
use App\Service\Wowhead\Exceptions\WowheadRequestRefusedException;
use App\Service\Wowhead\WowheadServiceInterface;
use Closure;
use Illuminate\Support\Collection;

class SpellDamageCalibrationService implements SpellDamageCalibrationServiceInterface
{
    /**
     * Multipliers this close together are the same one: each was worked out from a rounded amount, so
     * 50,845 is also stored as 50,844.7 and 50,845.3.
     */
    private const float SAME_MULTIPLIER_TOLERANCE = 0.002;

    /** How many spells of one multiplier have to be right before the rest are taken to be right as well. */
    private const int SAMPLE_SIZE = 3;

    public function __construct(
        private readonly WowheadServiceInterface                       $wowheadService,
        private readonly SpellRepositoryInterface                      $spellRepository,
        private readonly SpellDamageMultiplierMeasurer                 $spellDamageMultiplierMeasurer,
        private readonly SpellDamageCalibrationServiceLoggingInterface $log,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function calibrate(bool $force = false, ?array $spellIds = null, ?Closure $onProgress = null): SpellDamageCalibrationResult
    {
        // A description without a coefficient has nothing to measure, so it is not worth a request
        $spells = $this->spellRepository->getForDamageCalibration($spellIds)
            ->filter(static fn(Spell $spell): bool => array_any(
                $spell->description_values ?? [],
                static fn(array $value): bool => ($value['coefficient'] ?? 0) > 0,
            ));

        $result  = new SpellDamageCalibrationResult();
        $handled = 0;
        $total   = 0;

        $calibrateSpell = function (Spell $spell) use ($result, $onProgress, &$handled, &$total): ?bool {
            if ($handled > 0) {
                $this->wowheadService->sleep();
            }

            $isCorrect = $this->calibrateSpell($spell, $result);

            $handled++;

            if ($onProgress !== null) {
                $onProgress($handled, $total);
            }

            return $isCorrect;
        };

        try {
            $this->log->calibrateStart(spellCount: $spells->count());

            [$known, $unknown] = $spells->partition(static fn(Spell $spell): bool => $spell->damage_multiplier !== null);

            $measureAll = $force || $spellIds !== null;
            $total      = $measureAll ? $spells->count() : $unknown->count();

            foreach ($measureAll ? $spells : $unknown as $spell) {
                $calibrateSpell($spell);
            }

            foreach ($measureAll ? [] : $this->groupByMultiplier($known) as $group) {
                $correctCount = 0;
                $isOutdated   = false;

                foreach ($group as $spell) {
                    if (!$isOutdated && $correctCount === self::SAMPLE_SIZE) {
                        break;
                    }

                    $total++;
                    $isCorrect = $calibrateSpell($spell);

                    $isOutdated = $isOutdated || $isCorrect === false;
                    $correctCount += $isCorrect === true ? 1 : 0;
                }
            }
        } catch (WowheadRequestRefusedException $exception) {
            $this->log->calibrateRefused(message: $exception->getMessage());

            $result->refused = true;
        } finally {
            $this->log->calibrateEnd();
        }

        return $result;
    }

    /**
     * @return bool|null whether the stored multiplier was right, or null when there was none or it could not be measured
     */
    private function calibrateSpell(Spell $spell, SpellDamageCalibrationResult $result): ?bool
    {
        $tooltip = $this->wowheadService->getSpellTooltipText($spell->id);

        $measurement = $tooltip === null
            ? new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Unmatched)
            : $this->spellDamageMultiplierMeasurer->measure(
                (string)$spell->description_format,
                array_map(SpellDescriptionValue::fromArray(...), $spell->description_values ?? []),
                $tooltip,
            );

        if ($measurement->multiplier === null) {
            $this->log->calibrateUnmeasured(spellId: $spell->id, outcome: $measurement->outcome->name);

            $result->unmeasured[] = $spell->id;

            return null;
        }

        // Compared by the amounts it gives: the multipliers themselves differ in their last digits
        // between two runs, which would rewrite the seeder without changing a single number on the site
        if ($spell->damage_multiplier !== null
            && $this->spellDamageMultiplierMeasurer->givesShownAmounts($measurement, $spell->damage_multiplier, $spell->healing_multiplier)) {
            $result->unchanged++;

            return true;
        }

        $this->spellRepository->updateDamageMultiplier($spell->id, $measurement->multiplier, $measurement->healingMultiplier);

        if ($spell->damage_multiplier === null) {
            $result->measured++;

            return null;
        }

        $result->corrected++;

        return false;
    }

    /**
     * The spells per multiplier they share, the oldest, newest and middle one of each group first.
     *
     * @param  Collection<int, Spell>             $spells
     * @return array<int, Collection<int, Spell>>
     */
    private function groupByMultiplier(Collection $spells): array
    {
        $groups  = [];
        $current = [];

        foreach ($spells->sortBy('damage_multiplier') as $spell) {
            if ($current !== [] && $spell->damage_multiplier > $current[0]->damage_multiplier * (1 + self::SAME_MULTIPLIER_TOLERANCE)) {
                $groups[] = $current;
                $current  = [];
            }

            $current[] = $spell;
        }

        if ($current !== []) {
            $groups[] = $current;
        }

        return array_map(static function (array $group): Collection {
            usort($group, static fn(Spell $a, Spell $b): int => $a->id <=> $b->id);

            $count = count($group);

            return collect([$group[0], $group[$count - 1], $group[intdiv($count, 2)], ...$group])->unique('id')->values();
        }, $groups);
    }
}
