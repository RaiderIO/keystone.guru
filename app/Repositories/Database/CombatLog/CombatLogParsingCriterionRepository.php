<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogParsingCriterion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogParsingCriterionRepositoryInterface;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Dtos\PollingBudgetWindow;
use Illuminate\Support\Collection;

class CombatLogParsingCriterionRepository extends DatabaseRepository implements CombatLogParsingCriterionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogParsingCriterion::class);
    }

    public function firstOrCreateForDate(
        int                            $combatLogVersion,
        CombatLogParsingCriterionCheck $criterion,
        string                         $date,
        int                            $threshold,
    ): CombatLogParsingCriterion {
        $band = $criterion->getBand();

        return CombatLogParsingCriterion::query()->firstOrCreate(
            [
                'combat_log_version' => $combatLogVersion,
                'model_class'        => $criterion->getModelClass(),
                'model_id'           => $criterion->getModelId(),
                'mythic_level_min'   => $band->min,
                'mythic_level_max'   => $band->max,
                'date'               => $date,
            ],
            [
                'count'     => 0,
                'threshold' => $threshold,
            ],
        );
    }

    public function findLatestThreshold(string $modelClass, int $modelId, int $mythicLevelMin): ?int
    {
        return CombatLogParsingCriterion::query()
            ->where('model_class', $modelClass)
            ->where('model_id', $modelId)
            ->where('mythic_level_min', $mythicLevelMin)
            // Top band rows share this column with whichever spread band starts on the same level
            // once the max key level rises, and they carry a meaningless threshold of 0. Inheriting
            // that would leave the new spread band permanently at its budget, day after day.
            ->whereNotNull('mythic_level_max')
            ->orderBy('date', 'desc')
            ->value('threshold');
    }

    public function getModelIdsAtCeiling(
        int                 $combatLogVersion,
        string              $modelClass,
        KeyLevelBand        $band,
        PollingBudgetWindow $budgetWindow,
        string              $date,
    ): Collection {
        return CombatLogParsingCriterion::query()
            ->where('combat_log_version', $combatLogVersion)
            ->where('model_class', $modelClass)
            ->where('mythic_level_min', $band->min)
            ->where('mythic_level_max', $band->max)
            ->where('date', $date)
            // The same comparison PollingBudgetWindow::isAtCeiling() makes, pushed into SQL.
            ->whereRaw('`count` * ? >= `threshold` * ?', [
                $budgetWindow->totalOpportunities,
                $budgetWindow->elapsedOpportunities,
            ])
            ->pluck('model_id');
    }

    public function decrementCount(int $combatLogVersion, CombatLogParsingCriterionCheck $criterion, string $date): int
    {
        $band = $criterion->getBand();

        return CombatLogParsingCriterion::query()
            ->where('combat_log_version', $combatLogVersion)
            ->where('model_class', $criterion->getModelClass())
            ->where('model_id', $criterion->getModelId())
            ->where('mythic_level_min', $band->min)
            ->where('mythic_level_max', $band->max)
            ->where('date', $date)
            ->where('count', '>', 0)
            ->decrement('count');
    }

    public function resetCounts(string $date): int
    {
        return CombatLogParsingCriterion::query()
            ->where('date', $date)
            ->update(['count' => 0]);
    }
}
