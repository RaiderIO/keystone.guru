<?php

namespace App\Service\CombatLog;

use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\CombatLog\CombatLogParsingCriterion;
use App\Models\Dungeon;
use App\Models\Interfaces\CombatLogCriterionModelInterface;
use App\Models\Season;
use App\Repositories\Interfaces\CombatLog\CombatLogParsingCriterionRepositoryInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitionInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Dtos\PollingBudgetWindow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CombatLogParsingCriteriaService implements CombatLogParsingCriteriaServiceInterface
{
    public function __construct(
        private readonly CombatLogParsingCriterionRepositoryInterface $combatLogParsingCriterionRepository,
    ) {
    }

    /**
     * @param CombatLogParsingCriterionCheck[] $criteria
     */
    public function shouldParse(int $combatLogVersion, array $criteria, PollingBudgetWindow $budgetWindow): bool
    {
        $today = Carbon::now()->toDateString();

        foreach ($criteria as $criterion) {
            // The top band is always parsed - it has no budget to run out of
            if ($criterion->getBand()->isTopBand()) {
                continue;
            }

            $row = $this->findOrCreate($combatLogVersion, $criterion, $today);

            if ($budgetWindow->isAtCeiling($row->count, $row->threshold)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param CombatLogParsingCriterionCheck[] $criteria
     */
    public function recordParsed(int $combatLogVersion, array $criteria, ?string $date = null): void
    {
        $date ??= Carbon::now()->toDateString();

        foreach ($criteria as $criterion) {
            $this->findOrCreate($combatLogVersion, $criterion, $date)
                ->increment('count');
        }
    }

    /**
     * @param CombatLogParsingCriterionCheck[] $criteria
     */
    public function releaseParsed(int $combatLogVersion, array $criteria, string $date): void
    {
        foreach ($criteria as $criterion) {
            // Deliberately no findOrCreate: a row that doesn't exist has nothing to give back, and
            // creating one here would resurrect a row that resetAllForToday() or the date rolling
            // over has already dealt with. The count > 0 guard makes this atomic against a
            // concurrent reset, so a release can never underflow the (unsigned) column.
            $this->combatLogParsingCriterionRepository->decrementCount($combatLogVersion, $criterion, $date);
        }
    }

    public function ensureCriteriaExist(int $combatLogVersion, Season $season, KeyLevelBand $band): void
    {
        $today = Carbon::now()->toDateString();

        foreach (array_keys(CombatLogParsingCriterion::VALID_CRITERIA) as $modelClass) {
            foreach ($this->getAllModelsForCriteria($modelClass, $season) as $model) {
                $this->findOrCreate(
                    $combatLogVersion,
                    new CombatLogParsingCriterionCheck($modelClass, $model->getKey(), $band),
                    $today,
                );
            }
        }
    }

    public function resetAllForToday(): void
    {
        $this->combatLogParsingCriterionRepository->resetCounts(Carbon::now()->toDateString());
    }

    public function getAllModelsForCriteria(string $modelClass, Season $season): Collection
    {
        return match ($modelClass) {
            Dungeon::class                      => $season->dungeons()->get(),
            CharacterClassSpecialization::class => CharacterClassSpecialization::query()->get(),
            // Deliberately not every race: a race is only worth spending polling budget on when
            // something actually reads its data, and the only thing that does is a racial spell
            // counter. Today that is Shadowmeld alone (#4357) - one extra Raider.IO call per hour
            // and a handful of criteria rows per day, instead of 28 races' worth of both. A second
            // race-keyed counter extends this set on its own.
            CharacterRace::class => CharacterRace::query()
                ->with('faction')
                ->whereIn('key', $this->getSpellCounterRaceKeys())
                ->get(),
            default => collect(),
        };
    }

    public function getModelsEligibleForPolling(
        int                 $combatLogVersion,
        string              $modelClass,
        Season              $season,
        KeyLevelBand        $band,
        PollingBudgetWindow $budgetWindow,
    ): Collection {
        $allModels = $this->getAllModelsForCriteria($modelClass, $season);

        if ($band->isTopBand()) {
            return $allModels;
        }

        /** @var array<int, true> $atCeilingModelIds */
        $atCeilingModelIds = $this->combatLogParsingCriterionRepository
            ->getModelIdsAtCeiling($combatLogVersion, $modelClass, $band, $budgetWindow, Carbon::now()->toDateString())
            ->flip()
            ->all();

        return $allModels->filter(fn(CombatLogCriterionModelInterface $model) => !isset($atCeilingModelIds[$model->getKey()]));
    }

    /**
     * The CharacterRace keys of every racial spell counter the Compendium tracks.
     *
     * @return string[]
     */
    private function getSpellCounterRaceKeys(): array
    {
        return SpellCounterDefinitions::all()
            ->map(fn(SpellCounterDefinitionInterface $definition): ?string => $definition->getCharacterRaceKey())
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function findOrCreate(
        int                            $combatLogVersion,
        CombatLogParsingCriterionCheck $criterion,
        string                         $date,
    ): CombatLogParsingCriterion {
        return $this->combatLogParsingCriterionRepository->firstOrCreateForDate(
            $combatLogVersion,
            $criterion,
            $date,
            $this->getDefaultThreshold($criterion->getModelClass(), $criterion->getModelId(), $criterion->getBand()),
        );
    }

    /**
     * Thresholds are configured per model per band - that is the granularity of the inputs on the
     * admin page - so a new row inherits from the same model in the same band, and nothing else.
     * Inheriting across bands would hand every band the budget that was configured for a single
     * one; inheriting across models would silently apply one dungeon's raised threshold to every
     * other dungeon whose row happens to be created later.
     */
    private function getDefaultThreshold(string $modelClass, int $modelId, KeyLevelBand $band): int
    {
        if ($band->isTopBand()) {
            return 0;
        }

        return $this->combatLogParsingCriterionRepository->findLatestThreshold($modelClass, $modelId, $band->min)
            ?? (int)config('keystoneguru.raider_io.combat_log_polling.bands.default_threshold');
    }
}
