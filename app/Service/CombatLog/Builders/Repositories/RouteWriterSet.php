<?php

namespace App\Service\CombatLog\Builders\Repositories;

use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;

/**
 * The repositories a route builder writes the route through: all of them save, or none of them do. Ask
 * RouteRepositoryFactory for one; the container always makes the set that saves.
 */
readonly class RouteWriterSet
{
    public function __construct(
        public DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        public DungeonRouteAffixGroupRepositoryInterface $dungeonRouteAffixGroupRepository,
        public KillZoneRepositoryInterface               $killZoneRepository,
        public KillZoneEnemyRepositoryInterface          $killZoneEnemyRepository,
        public KillZoneSpellRepositoryInterface          $killZoneSpellRepository,
    ) {
    }
}
