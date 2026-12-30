<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Service\MapContext\MapContextServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('MapContext')]
#[Group('DungeonRouteCompare')]
final class MapContextDungeonRouteCompareTest extends PublicTestCase
{
    use ProvidesDungeon;

    /**
     * The keys of a route's own map context besides the ones the route itself fills in.
     */
    private const array DUNGEON_ROUTE_CONTEXT_BASE_KEYS = [
        'type',
        'echoChannelName',
        'visibleFloors',
    ];

    #[Test]
    public function toArray_givenThreeRoutes_returnsOneEntryPerRouteEqualToTheRoutePartOfItsOwnMapContext(): void
    {
        // Arrange
        $this->freezeTime();
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true);
        /** @var Collection<int, DungeonRoute> $dungeonRoutes */
        $dungeonRoutes = collect();

        try {
            for ($i = 0; $i < 3; $i++) {
                $dungeonRoutes->push(DungeonRoute::factory()->create([
                    'expires_at'         => null,
                    'dungeon_id'         => $dungeon->id,
                    'mapping_version_id' => $mappingVersion->id,
                ]));
            }
            $mapContextService = app(MapContextServiceInterface::class);

            // Act
            $result = $mapContextService->createMapContextDungeonRouteCompare(
                $dungeon,
                $mappingVersion,
                $dungeonRoutes,
                MapFacadeStyle::SplitFloors,
                GameServerRegion::getDefaultRegion(),
                false,
            )->toArray();

            // Assert
            $this->assertSame('dungeonRouteCompare', $result['type']);
            $this->assertCount(3, $result['dungeonRoutes']);
            foreach ($dungeonRoutes as $index => $dungeonRoute) {
                $ownMapContext = $mapContextService
                    ->createMapContextDungeonRoute(self::freshModel($dungeonRoute), MapFacadeStyle::SplitFloors, false)
                    ->toArray();

                $this->assertSame($dungeonRoute->public_key, $result['dungeonRoutes'][$index]['publicKey']);
                $this->assertEquals(
                    array_diff_key($ownMapContext, array_flip(self::DUNGEON_ROUTE_CONTEXT_BASE_KEYS)),
                    $result['dungeonRoutes'][$index],
                );
            }
        } finally {
            $dungeonRoutes->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
        }
    }

    /**
     * Pins the route's own map context, key for key and in order, to what the route view page has always received.
     */
    #[Test]
    public function toArray_givenDungeonRoute_returnsTheSameKeysInTheSameOrderAsBefore(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true);
        $dungeonRoute               = DungeonRoute::factory()->create([
            'expires_at'         => null,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        try {
            // Act
            $result = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute($dungeonRoute, MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertSame([
                'type',
                'echoChannelName',
                'visibleFloors',
                'publicKey',
                'title',
                'authorName',
                'url',
                'teamId',
                'description',
                'pullGradient',
                'pullGradientApplyAlways',
                'faction',
                'enemyForces',
                'levelMin',
                'levelMax',
                'dungeonDifficulty',
                'teeming',
                'seasonalIndex',
                'mappingVersionUpgradeUrl',
                'isUpgradeDraft',
                'hasUpgradeDraft',
                'upgradeOfDungeonRouteTitle',
                'upgradeOfDungeonRouteEditUrl',
                'mappingVersionUpgradeApplyUrl',
                'mappingVersionUpgradeDiscardUrl',
                'mdtExportUrl',
                'mdtExportUrlUncached',
                'killZonePaths',
                'killZones',
                'mapIcons',
                'paths',
                'brushlines',
                'arrows',
                'polygons',
                'mapTexts',
                'enemyRaidMarkers',
                'uniqueAffixes',
                'dungeonRouteClass',
            ], array_keys($result));
        } finally {
            $dungeonRoute->delete();
        }
    }
}
