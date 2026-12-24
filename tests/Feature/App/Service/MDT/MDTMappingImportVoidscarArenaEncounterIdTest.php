<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Data\MDTDungeon;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\MDTMappingImportServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\RestoresNpcsImportedFromMdt;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * #4148 found MDT reporting the same encounter_id (2791) for all three Voidscar Arena bosses, an upstream
 * MDT bug worked around with a manual override in MDTMappingImportService. #4158 confirmed MDT now reports
 * distinct, correct encounter_ids per boss and removed the override. This test guards against the bug
 * resurfacing upstream by asserting the import produces distinct ids straight from MDT's data.
 */
#[Group('UsesLua')]
#[Group('MDT')]
#[Group(Tier::FULL)]
final class MDTMappingImportVoidscarArenaEncounterIdTest extends PublicTestCase
{
    use RestoresNpcsImportedFromMdt;

    #[Test]
    public function importNpcsDataFromMDT_givenVoidscarArenaBosses_usesDistinctEncounterIdsFromMDT(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', 'voidscar_arena')->firstOrFail();

        $tazrah   = Npc::query()->findOrFail(238887);
        $atroxus  = Npc::query()->findOrFail(239008);
        $charonus = Npc::query()->findOrFail(239167);

        $mappingImportService = $this->app->make(MDTMappingImportServiceInterface::class);

        /** @var GameVersion $retailGameVersion */
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

        $mdtDungeon = app(MDTDungeon::class, [
            'cacheService'       => app(CacheServiceInterface::class),
            'coordinatesService' => app(CoordinatesServiceInterface::class),
            'dungeon'            => $dungeon,
        ]);

        $this->restoreNpcsImportedFromMdtAfterTheTest($mdtDungeon);

        // The seeder already ships the distinct ids, so start from the collision the upstream bug produced:
        // only the import writing MDT's encounter_id can get each boss its own id back
        Npc::query()->whereIn('id', [$tazrah->id, $atroxus->id, $charonus->id])->update(['encounter_id' => 2791]);

        // Act
        $failures = [];
        $mappingImportService->importNpcsDataFromMDT($mdtDungeon, $dungeon, $retailGameVersion, $failures);

        // Assert
        $this->assertSame([], $failures, 'The import itself must not have failed for any NPC.');
        $this->assertSame(2791, self::freshModel($tazrah)->encounter_id, "Taz'Rah's encounter_id must come from MDT.");
        $this->assertSame(2792, self::freshModel($atroxus)->encounter_id, "Atroxus's encounter_id must come from MDT, not collide with Taz'Rah's.");
        $this->assertSame(2793, self::freshModel($charonus)->encounter_id, "Charonus's encounter_id must come from MDT, not collide with the other two bosses.");
    }
}
