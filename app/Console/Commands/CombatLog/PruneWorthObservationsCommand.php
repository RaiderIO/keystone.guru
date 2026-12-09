<?php

namespace App\Console\Commands\CombatLog;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;

class PruneWorthObservationsCommand extends SchedulerCommand
{
    private const int BATCH_SIZE = 10000;

    protected $signature = 'combatlog:pruneworthobservations';

    protected $description = 'Deletes combat_log_npc_worth_observations and combat_log_pull_observations rows older than the configured retention.';

    public function handle(
        CombatLogNpcWorthObservationRepositoryInterface $combatLogNpcWorthObservationRepository,
        CombatLogPullObservationRepositoryInterface     $combatLogPullObservationRepository,
    ): int {
        return $this->trackTime(function () use ($combatLogNpcWorthObservationRepository, $combatLogPullObservationRepository): void {
            $retentionDays = (int)config('keystoneguru.combat_log_worth_observations.retention_days');
            $cutoff        = now()->subDays($retentionDays);

            $npcsDeleted = 0;
            do {
                $deleted = $combatLogNpcWorthObservationRepository->deleteCreatedBefore($cutoff, self::BATCH_SIZE);
                $npcsDeleted += $deleted;
            } while ($deleted === self::BATCH_SIZE);

            $pullsDeleted = 0;
            do {
                $deleted = $combatLogPullObservationRepository->deleteCreatedBefore($cutoff, self::BATCH_SIZE);
                $pullsDeleted += $deleted;
            } while ($deleted === self::BATCH_SIZE);

            $this->info(sprintf(
                'Pruned %d combat_log_npc_worth_observations and %d combat_log_pull_observations records older than %d days.',
                $npcsDeleted,
                $pullsDeleted,
                $retentionDays,
            ));
        });
    }
}
