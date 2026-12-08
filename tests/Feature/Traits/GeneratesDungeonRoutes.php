<?php

namespace Tests\Feature\Traits;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Data\MDTDungeon;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Mapping\MapObjectTeeming;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Closure;
use Illuminate\Support\Collection;

trait GeneratesDungeonRoutes
{
    use ProvidesDungeon;

    protected function createNonFacadeDungeonRouteWithEnemies(): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: false,
            challengeMode: true,
            minEnemies:    1,
        );

        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
    }

    protected function createDungeonRouteForCurrentMappingVersion(DungeonKey $dungeonKey): DungeonRoute
    {
        /** @var Dungeon $dungeon */
        $dungeon = Dungeon::query()->where('key', $dungeonKey->value)->firstOrFail();

        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);
    }

    /**
     * Returns an MDT-compatible route whose mapping version does not use facades.
     * Facade dungeons convert random factory coordinates through a facade-to-floor
     * projection that can fail for arbitrary lat/lng values, causing intermittent
     * floor-matching failures during import.
     *
     * @param array<string, mixed> $attributes
     */
    protected function getMDTCompatibleNonFacadeDungeonRoute(array $attributes = []): DungeonRoute
    {
        do {
            /** @var DungeonRoute $dungeonRoute */
            $dungeonRoute = DungeonRoute::factory()->make($attributes);

            $dungeonRoute->load(['dungeon', 'mappingVersion']);

            if (
                !Conversion::hasMDTDungeonName($dungeonRoute->dungeon->key) ||
                $dungeonRoute->getMappingVersionOrFail()->facade_enabled
            ) {
                $dungeonRoute = null;
            }
        } while ($dungeonRoute === null);

        $dungeonRoute->save();

        return $dungeonRoute;
    }

    /**
     * Returns an MDT-compatible route that has at least $enemyCount enemies guaranteed to
     * survive an import round-trip. Filters out teeming-only enemies, MDT placeholders,
     * and seasonally restricted enemies that the import service would skip.
     *
     * Pass $enemyFilter for any *extra* requirement the test has of those enemies, so the draw
     * only ever returns a dungeon that satisfies it. Asserting the requirement afterwards instead
     * is what makes these tests flaky: not every MDT dungeon has e.g. NpcEnemyForces rows, so the
     * draw succeeds and the test then fails on something it never guaranteed.
     *
     * @param array<string, mixed>        $attributes
     * @param (Closure(Enemy): bool)|null $enemyFilter
     */
    protected function getMDTCompatibleDungeonRouteWithSafeEnemies(
        int      $enemyCount = 1,
        array    $attributes = [],
        ?Closure $enemyFilter = null,
    ): DungeonRoute {
        do {
            /** @var DungeonRoute $dungeonRoute */
            $dungeonRoute = DungeonRoute::factory()->make($attributes);

            $dungeonRoute->load(['dungeon', 'mappingVersion']);

            if (
                !Conversion::hasMDTDungeonName($dungeonRoute->dungeon->key) ||
                $dungeonRoute->getMappingVersionOrFail()->facade_enabled ||
                $this->getSafeMdtEnemies($dungeonRoute, $enemyCount, $enemyFilter)->count() < $enemyCount
            ) {
                $dungeonRoute = null;
            }
        } while ($dungeonRoute === null);

        $dungeonRoute->save();

        return $dungeonRoute;
    }

    /**
     * Returns enemies that are guaranteed to survive an import round-trip.
     * Filters out teeming-only enemies, MDT placeholders, and seasonally-restricted
     * enemies that would be skipped by the import service based on route conditions.
     * Also cross-checks against the actual MDT clone data to exclude enemies whose
     * mdt_id does not exist in the MDT Lua file (e.g. KG has mdt_id=1 but MDT starts at 2).
     * Additionally, excludes enemies of an MDT npc index carrying a clone-index offset (see AppliesMdtCloneIndexHack):
     * their exported clone index differs from their mdt_id, which callers comparing the two do not expect.
     * Finally, the MDT clone the import resolves must match exactly one enemy of the mapping version,
     * and that enemy must be this one: the import attaches a pull to the first enemy sharing the
     * clone's npc_id and mdt_id, which can be a different enemy far away from this one.
     *
     * @param  (Closure(Enemy): bool)|null $enemyFilter an extra per-enemy requirement of the caller's
     * @return Collection<int, Enemy>
     */
    protected function getSafeMdtEnemies(DungeonRoute $dungeonRoute, int $limit = 1, ?Closure $enemyFilter = null): Collection
    {
        $mdtClones = app(MDTDungeon::class, [
            'cacheService'       => app(CacheServiceInterface::class),
            'coordinatesService' => app(CoordinatesServiceInterface::class),
            'dungeon'            => $dungeonRoute->dungeon,
        ])->getClonesAsEnemies($dungeonRoute->getMappingVersionOrFail(), $dungeonRoute->dungeon->floors);

        // Lookup: "effectiveNpcId_mdt_id" => MDT clone (used to find mdt_npc_index per enemy)
        $mdtCloneByPair = $mdtClones->keyBy(
            static fn(Enemy $clone): string => sprintf('%d_%d', $clone->npc_id, $clone->mdt_id),
        );

        // Same, per floor: the export prefers the MDT clone on the enemy's own floor
        $mdtCloneByPairAndFloor = $mdtClones->keyBy(
            static fn(Enemy $clone): string => sprintf('%d_%d_%d', $clone->npc_id, $clone->mdt_id, $clone->floor_id),
        );

        // Grouped lookup: mdt_npc_index => Collection<Enemy> (used to verify offset clone exists)
        $mdtClonesByNpcIndex = $mdtClones->groupBy('mdt_npc_index');

        // Lookup: "effectiveNpcId_mdt_id" => every enemy of the mapping version the import could match to it
        self::assertNotNull($dungeonRoute->mappingVersion);
        $enemiesByImportPair = $dungeonRoute->mappingVersion->enemies()
            ->whereNotNull('mdt_id')
            ->get()
            ->groupBy(static fn(Enemy $enemy): string => sprintf('%d_%d', $enemy->mdt_npc_id ?? $enemy->npc_id, $enemy->mdt_id));

        $dungeon = $dungeonRoute->dungeon;

        self::assertNotNull($dungeonRoute->mappingVersion);

        return $dungeonRoute->mappingVersion->enemies()
            ->whereNotNull('mdt_id')
            ->where(fn($q) => $q->where('teeming', '!=', MapObjectTeeming::Visible)->orWhereNull('teeming'))
            ->where(fn($q) => $q->where('seasonal_type', '!=', EnemySeasonalType::MdtPlaceholder)->orWhereNull('seasonal_type'))
            ->whereNull('seasonal_index')
            ->get()
            ->filter(static function (Enemy $enemy) use ($mdtCloneByPair, $mdtCloneByPairAndFloor, $mdtClonesByNpcIndex, $enemiesByImportPair, $dungeon): bool {
                $effectiveNpcId = $enemy->mdt_npc_id ?? $enemy->npc_id;
                $mdtClone       = $mdtCloneByPairAndFloor->get(sprintf('%d_%d_%d', $effectiveNpcId, $enemy->mdt_id, $enemy->floor_id)) ??
                    $mdtCloneByPair->get(sprintf('%d_%d', $effectiveNpcId, $enemy->mdt_id));

                if ($mdtClone === null) {
                    return false;
                }

                $npcIndex = $mdtClone->mdt_npc_index;

                if (
                    ($dungeon->key === DungeonKey::TOL_DAGOR->value && $npcIndex === 11) ||
                    ($dungeon->key === DungeonKey::MISTS_OF_TIRNA_SCITHE->value && $npcIndex === 23)
                ) {
                    return false;
                }

                /** @var Enemy|null $importedMdtClone */
                $importedMdtClone = $mdtClonesByNpcIndex->get($npcIndex)?->firstWhere('mdt_id', $enemy->mdt_id);
                if ($importedMdtClone === null) {
                    return false;
                }

                $importedEnemies = $enemiesByImportPair->get(sprintf('%d_%d', $importedMdtClone->npc_id, $importedMdtClone->mdt_id));

                return $importedEnemies?->count() === 1 && $importedEnemies->first()?->id === $enemy->id;
            })
            ->filter(static fn(Enemy $enemy): bool => $enemyFilter === null || $enemyFilter($enemy))
            ->shuffle()
            ->take($limit)
            ->values();
    }
}
