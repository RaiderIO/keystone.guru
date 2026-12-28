<?php

namespace App\Service\CombatLog\Builders\Repositories;

use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;

/**
 * The repositories a route builder looks up the mapping in. Ask RouteRepositoryFactory for one.
 */
readonly class RouteReadCatalog
{
    public function __construct(
        public EnemyRepositoryInterface   $enemyRepository,
        public NpcRepositoryInterface     $npcRepository,
        public SpellRepositoryInterface   $spellRepository,
        public FloorRepositoryInterface   $floorRepository,
        public DungeonRepositoryInterface $dungeonRepository,
    ) {
    }
}
