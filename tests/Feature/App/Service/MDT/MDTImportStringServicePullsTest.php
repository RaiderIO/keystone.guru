<?php

namespace Tests\Feature\App\Service\MDT;

use App\Models\DungeonKey;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\Npc\NpcEnemyForces;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggingFixtures;
use Tests\Tier\Tier;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group(Tier::FULL)]
class MDTImportStringServicePullsTest extends MDTImportStringServiceTestBase
{
    #[Test]
    #[Group('MDTImportStringServicePulls')]
    public function getDungeonRoute_givenRouteWithThreeKillZones_returnsThreeKillZones(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute  = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $randomEnemies = $this->getSafeMdtEnemies($dungeonRoute, 3);

            foreach (range(1, 3) as $index) {
                KillZone::factory()->withEnemies($randomEnemies->values()->all()[$index - 1])->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'index'            => $index,
                    'description'      => null,
                ]);
            }

            $warnings      = collect();
            $encodedString = $this->exportDungeonRouteToString($dungeonRoute, $warnings);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);

            // Assert
            $this->assertCount(3, $importedRoute->killZones);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServicePulls')]
    public function getDungeonRoute_givenKillZoneWithTwoEnemies_returnsTwoEnemiesInKillZone(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies(enemyCount: 2);
            $enemies      = $this->getSafeMdtEnemies($dungeonRoute, limit: 2);

            KillZone::factory()->withEnemies(...$enemies)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => null,
            ]);

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);
            $importedRoute->load(['killZones.killZoneEnemies']);

            // Assert
            $this->assertCount(1, $importedRoute->killZones);
            $this->assertCount(2, $importedRoute->killZones->firstOrFail()->killZoneEnemies);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServicePulls')]
    #[DataProvider('getDungeonRoute_givenKillZoneColor_Provider')]
    public function getDungeonRoute_givenKillZoneColor_importsAHexColor(string $exportedColor, ?string $expectedColor): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $enemies      = $this->getSafeMdtEnemies($dungeonRoute, limit: 1);

            KillZone::factory()->withEnemies(...$enemies)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => null,
                'color'            => $exportedColor,
            ]);

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);

            // Assert
            $this->assertCount(1, $importedRoute->killZones);
            $importedColor = $importedRoute->killZones->firstOrFail()->color;
            $this->assertMatchesRegularExpression('/^#[a-f0-9]{6}$/i', $importedColor);
            if ($expectedColor !== null) {
                $this->assertSame($expectedColor, $importedColor);
            }
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function getDungeonRoute_givenKillZoneColor_Provider(): array
    {
        return [
            'hex colour'          => ['#12ab34', '#12ab34'],
            'non-hex colour text' => ['red;background:url(x)', null],
        ];
    }

    #[Test]
    #[Group('MDTImportStringServicePulls')]
    public function getDungeonRoute_givenTeemingRouteAndEnemyWithoutEnemyForcesTeemingOverride_fallsBackToEnemyForces(): void
    {
        $dungeonRoute               = null;
        $importedRoute              = null;
        $npcEnemyForces             = null;
        $originalEnemyForcesTeeming = null;

        try {
            // Arrange - the enemy must have an NpcEnemyForces row to flip enemy_forces_teeming null on,
            // and not every safe enemy's npc has one (e.g. shrouded-only npcs) - one MDT dungeon has
            // none at all. Require it as part of the draw, not afterwards, or the draw succeeds and
            // the test fails on something it never guaranteed.
            // Positive enemy forces, and not shrouded (whose forces come from the mapping version), so the
            // route's enemy forces show which value the import fell back to.
            $hasNpcEnemyForces = static fn(Enemy $enemy): bool => !in_array($enemy->seasonal_type, [EnemySeasonalType::Shrouded, EnemySeasonalType::ShroudedZulGamux], true) &&
                NpcEnemyForces::query()
                    ->where('mapping_version_id', $enemy->mapping_version_id)
                    ->where('npc_id', $enemy->npc_id)
                    ->where('enemy_forces', '>', 0)
                    ->exists();

            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies(
                enemyCount:  1,
                attributes:  ['teeming' => true],
                enemyFilter: $hasNpcEnemyForces,
            );

            /** @var Enemy $enemy */
            $enemy = $this->getSafeMdtEnemies($dungeonRoute, limit: 1, enemyFilter: $hasNpcEnemyForces)->firstOrFail();

            /** @var NpcEnemyForces $npcEnemyForces */
            $npcEnemyForces = NpcEnemyForces::query()
                ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
                ->where('npc_id', $enemy->npc_id)
                ->firstOrFail();

            // enemy_forces_teeming can be null for an npc that has no teeming-specific override (#3912) -
            // PullImporter must fall back to enemy_forces instead of passing null into addEnemyForces(int).
            $originalEnemyForcesTeeming = $npcEnemyForces->enemy_forces_teeming;
            $npcEnemyForces->update(['enemy_forces_teeming' => null]);

            KillZone::factory()->withEnemies($enemy)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => null,
            ]);

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);
            $importedRoute->load(['killZones.killZoneEnemies']);

            // Assert
            $this->assertCount(1, $importedRoute->killZones);
            $this->assertCount(1, $importedRoute->killZones->firstOrFail()->killZoneEnemies);
            $this->assertSame($npcEnemyForces->enemy_forces, $importedRoute->enemy_forces);
        } finally {
            $npcEnemyForces?->update(['enemy_forces_teeming' => $originalEnemyForcesTeeming]);
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServicePulls')]
    public function getDungeonRoute_givenEnemyWithoutNpcEnemyForces_logsEnemyForcesNotFound(): void
    {
        $dungeonRoute             = null;
        $importedRoute            = null;
        $npcEnemyForcesAttributes = null;

        try {
            // Arrange
            $hasNpcEnemyForces = static fn(Enemy $enemy): bool => !in_array($enemy->seasonal_type, [EnemySeasonalType::Shrouded, EnemySeasonalType::ShroudedZulGamux], true) &&
                NpcEnemyForces::query()
                    ->where('mapping_version_id', $enemy->mapping_version_id)
                    ->where('npc_id', $enemy->npc_id)
                    ->exists();

            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies(
                enemyCount:  1,
                enemyFilter: $hasNpcEnemyForces,
            );

            /** @var Enemy $enemy */
            $enemy = $this->getSafeMdtEnemies($dungeonRoute, limit: 1, enemyFilter: $hasNpcEnemyForces)->firstOrFail();

            KillZone::factory()->withEnemies($enemy)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => null,
            ]);

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            /** @var NpcEnemyForces $npcEnemyForces */
            $npcEnemyForces = NpcEnemyForces::query()
                ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
                ->where('npc_id', $enemy->npc_id)
                ->firstOrFail();
            $npcEnemyForcesAttributes = $npcEnemyForces->getAttributes();
            $npcEnemyForces->delete();

            $log    = $this->createStub(MDTImportStringServiceLoggingInterface::class);
            $events = LoggingFixtures::recordEvents($log);
            $this->app->instance(MDTImportStringServiceLoggingInterface::class, $log);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);
            $importedRoute->load(['killZones.killZoneEnemies']);

            // Assert
            $this->assertCount(1, $importedRoute->killZones->firstOrFail()->killZoneEnemies);
            $this->assertSame(0, $importedRoute->enemy_forces);
            $this->assertSame(1, $events->count('parseMdtNpcClonesInPullEnemyForcesNotFound'));
            $this->assertSame(['npcId' => $enemy->npc_id], $events->context('parseMdtNpcClonesInPullEnemyForcesNotFound'));
        } finally {
            if ($npcEnemyForcesAttributes !== null) {
                NpcEnemyForces::query()->insert($npcEnemyForcesAttributes);
            }
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServicePulls')]
    #[DataProvider('getDungeonRoute_givenEnemyOfOffsetOrFormerlyOffsetMdtNpcIndex_returnsSameEnemy_Provider')]
    public function getDungeonRoute_givenEnemyOfOffsetOrFormerlyOffsetMdtNpcIndex_returnsSameEnemy(
        DungeonKey $dungeonKey,
        int        $npcId,
        int        $mdtId,
    ): void {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->createDungeonRouteForCurrentMappingVersion($dungeonKey);

            $this->assertNotNull($dungeonRoute->mappingVersion);
            /** @var Enemy $enemy */
            $enemy = $dungeonRoute->mappingVersion->enemies()
                ->where('npc_id', $npcId)
                ->where('mdt_id', $mdtId)
                ->sole();

            KillZone::factory()->withEnemies($enemy)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => null,
            ]);

            $warnings      = collect();
            $encodedString = $this->exportDungeonRouteToString($dungeonRoute, $warnings);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($encodedString);
            $importedRoute->load(['killZones.killZoneEnemies']);

            // Assert
            $this->assertEmpty($warnings);
            $this->assertCount(1, $importedRoute->killZones);
            $this->assertSame([$enemy->id], $importedRoute->killZones->firstOrFail()->killZoneEnemies->pluck('enemy_id')->all());
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    /**
     * @return array<string, array{DungeonKey, int, int}>
     */
    public static function getDungeonRoute_givenEnemyOfOffsetOrFormerlyOffsetMdtNpcIndex_returnsSameEnemy_Provider(): array
    {
        return [
            'Tol Dagor, mdt npc index 11, clone 1' => [DungeonKey::TOL_DAGOR, 131112, 3],
            'Tol Dagor, mdt npc index 11, clone 2' => [DungeonKey::TOL_DAGOR, 131112, 4],
            'Tol Dagor, mdt npc index 11, clone 3' => [DungeonKey::TOL_DAGOR, 131112, 5],
            'Tol Dagor, mdt npc index 11, clone 4' => [DungeonKey::TOL_DAGOR, 131112, 6],
            'Siege of Boralus, mdt npc index 35'   => [DungeonKey::SIEGE_OF_BORALUS, 137614, 1],
        ];
    }
}
