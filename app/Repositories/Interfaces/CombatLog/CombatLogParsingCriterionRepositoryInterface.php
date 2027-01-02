<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogParsingCriterion;
use App\Repositories\BaseRepositoryInterface;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Dtos\PollingBudgetWindow;
use Illuminate\Support\Collection;

/**
 * @method CombatLogParsingCriterion                  create(array<string, mixed> $attributes)
 * @method CombatLogParsingCriterion|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogParsingCriterion                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogParsingCriterion                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                       save(CombatLogParsingCriterion $model)
 * @method bool                                       update(CombatLogParsingCriterion $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                       delete(CombatLogParsingCriterion $model)
 * @method Collection<int, CombatLogParsingCriterion> all()
 * @method bool                                       exists(array<int, string> $columns)
 */
interface CombatLogParsingCriterionRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The row that counts one day's runs of the criterion, created with a count of 0 and $threshold when there is none.
     */
    public function firstOrCreateForDate(
        int                            $combatLogVersion,
        CombatLogParsingCriterionCheck $criterion,
        string                         $date,
        int                            $threshold,
    ): CombatLogParsingCriterion;

    /**
     * The threshold of the model's most recent row in the band starting at $mythicLevelMin, top band rows left out.
     */
    public function findLatestThreshold(string $modelClass, int $modelId, int $mythicLevelMin): ?int;

    /**
     * The ids of the models whose count reached the share of their budget that $budgetWindow has released.
     *
     * @return Collection<int, int>
     */
    public function getModelIdsAtCeiling(
        int                 $combatLogVersion,
        string              $modelClass,
        KeyLevelBand        $band,
        PollingBudgetWindow $budgetWindow,
        string              $date,
    ): Collection;

    /**
     * Takes one run off the criterion's count of that day, unless there is no row or its count is 0 already.
     *
     * @return int The number of rows updated
     */
    public function decrementCount(int $combatLogVersion, CombatLogParsingCriterionCheck $criterion, string $date): int;

    /**
     * @return int The number of rows updated
     */
    public function resetCounts(string $date): int;
}
