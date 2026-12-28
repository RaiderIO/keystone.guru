<?php

namespace App\Service\CombatLog\Builders\Repositories;

use App\Repositories\Stub\DungeonRoute\DungeonRouteAffixGroupRepository as DungeonRouteAffixGroupRepositoryStub;
use App\Repositories\Stub\DungeonRoute\DungeonRouteRepository as DungeonRouteRepositoryStub;
use App\Repositories\Stub\KillZone\KillZoneEnemyRepository as KillZoneEnemyRepositoryStub;
use App\Repositories\Stub\KillZone\KillZoneRepository as KillZoneRepositoryStub;
use App\Repositories\Stub\KillZone\KillZoneSpellRepository as KillZoneSpellRepositoryStub;
use App\Repositories\Swoole\Interfaces\DungeonRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\EnemyRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\FloorRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\NpcRepositorySwooleInterface;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;

/**
 * The one place that decides whether a combat log route is saved or only built in memory, and whether the mapping is
 * read from the database or from the memory of the Octane worker.
 */
readonly class RouteRepositoryFactory
{
    public function __construct(
        private RouteWriterSet                   $databaseWriters,
        private RouteReadCatalog                 $databaseReadCatalog,
        private EnemyRepositorySwooleInterface   $enemyRepositorySwoole,
        private NpcRepositorySwooleInterface     $npcRepositorySwoole,
        private SpellRepositorySwooleInterface   $spellRepositorySwoole,
        private FloorRepositorySwooleInterface   $floorRepositorySwoole,
        private DungeonRepositorySwooleInterface $dungeonRepositorySwoole,
    ) {
    }

    /**
     * For a route that is kept: everything the builder makes is saved.
     */
    public function databaseWriters(): RouteWriterSet
    {
        return $this->databaseWriters;
    }

    /**
     * For a route that is only scaffolding: nothing the builder makes is saved. The Stub\* classes are named here
     * because the container binds their interfaces to the Database\* ones, which save. A set belongs to one build, as
     * the stubs count the ids they hand out.
     */
    public function stubWriters(): RouteWriterSet
    {
        return new RouteWriterSet(
            new DungeonRouteRepositoryStub(),
            new DungeonRouteAffixGroupRepositoryStub(),
            new KillZoneRepositoryStub(),
            new KillZoneEnemyRepositoryStub(),
            new KillZoneSpellRepositoryStub(),
        );
    }

    public function databaseReadCatalog(): RouteReadCatalog
    {
        return $this->databaseReadCatalog;
    }

    /**
     * On Octane the Swoole variants, which keep the mapping in memory across requests; the database ones elsewhere.
     */
    public function memoizingReadCatalog(): RouteReadCatalog
    {
        if (!onSwooleServer()) {
            return $this->databaseReadCatalog;
        }

        return new RouteReadCatalog(
            $this->enemyRepositorySwoole,
            $this->npcRepositorySwoole,
            $this->spellRepositorySwoole,
            $this->floorRepositorySwoole,
            $this->dungeonRepositorySwoole,
        );
    }
}
