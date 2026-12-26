<?php

namespace Tests\Feature\App\Service\MDT;

use App\Models\GameServerRegion;
use App\Models\KillZone\KillZone;
use App\Models\MapIcon;
use App\Models\MapText;
use App\Service\MDT\MDTImportStringServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Tier\Tier;

#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group(Tier::FULL)]
class MDTImportStringServiceDetailsTest extends MDTImportStringServiceTestBase
{
    #[Test]
    #[Group('MDTImportStringServiceDetails')]
    public function getDetails_givenRouteWithThreeKillZones_returnsThreeAsPullCount(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            $randomEnemy  = $this->getSafeMdtEnemies($dungeonRoute)->firstOrFail();

            foreach (range(1, 3) as $index) {
                KillZone::factory()->withEnemies($randomEnemy)->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'index'            => $index,
                    'description'      => null,
                ]);
            }

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            // Act
            $details = app()->make(MDTImportStringServiceInterface::class)
                ->setEncodedString($encodedString)
                ->getDetails(collect(), collect(), GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertEquals(3, $details->getPulls());
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServiceDetails')]
    public function getDetails_givenRouteWithMapIconAndMapTexts_countsThemApart(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleNonFacadeDungeonRoute();
            $floor        = $dungeonRoute->dungeon->floors()->firstOrFail();

            MapIcon::factory()->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $floor->id,
            ]);
            MapText::factory()->count(2)->create(['dungeon_route_id' => $dungeonRoute->id]);

            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);

            // Act
            $details = app()->make(MDTImportStringServiceInterface::class)
                ->setEncodedString($encodedString)
                ->getDetails(collect(), collect(), GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertEquals(1, $details->getNotes());
            $this->assertSame(2, $details->toArray()['map_texts']);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[Group('MDTImportStringServiceDetails')]
    public function getDetails_givenValidString_returnsMappingVersionTheImportUses(): void
    {
        $dungeonRoute = null;
        $imported     = null;

        try {
            // Arrange
            $dungeonRoute  = $this->getMDTCompatibleNonFacadeDungeonRoute();
            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);
            $imported      = app()->make(MDTImportStringServiceInterface::class)
                ->setEncodedString($encodedString)
                ->getDungeonRoute(collect(), collect(), sandbox: true, save: false, region: GameServerRegion::getDefaultRegion());

            // Act
            $details = app()->make(MDTImportStringServiceInterface::class)
                ->setEncodedString($encodedString)
                ->getDetails(collect(), collect(), GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertNotNull($imported->mapping_version_id);
            $this->assertSame($imported->mapping_version_id, $details->getMappingVersion()?->id);
        } finally {
            $imported?->delete();
            $dungeonRoute?->delete();
        }
    }
}
