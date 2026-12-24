<?php

namespace Tests\Feature\App\Service\View;

use App\Models\DungeonStart;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\View\ViewServiceInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ViewService')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class ViewServiceGetDungeonStartsByDungeonIdTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function getDungeonStartsByDungeonId_givenAUserAndAGuestCookieOnAnotherGameVersion_returnsTheStartsOfTheDefaultGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;
        $this->withUnencryptedCookie('game_version', $classicEra->key);
        $this->app['request']->cookies->set('game_version', $classicEra->key);
        Cache::store('tmp_file')->flush();

        try {
            $dungeon               = $this->createDungeon();
            $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $classicMappingVersion = $this->createMappingVersionForGameVersion($dungeon, $classicEra);
            $defaultStartIds       = $this->createDungeonStarts($defaultMappingVersion, $floor);
            $this->createDungeonStarts($classicMappingVersion, $floor);
            $loggedInUser = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);

            // Act
            $dungeonStartsByDungeonId = app(ViewServiceInterface::class)->getDungeonStartsByDungeonId();

            // Assert
            $this->assertSame($defaultStartIds, $dungeonStartsByDungeonId->get($dungeon->id, collect())->pluck('id')->all());
        } finally {
            unset($_COOKIE['game_version']);
            Cache::store('tmp_file')->flush();
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getDungeonStartsByDungeonId_givenDungeonsWithAndWithoutADefaultMappingVersion_returnsTheirStartsInAFewQueries(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        Cache::store('tmp_file')->flush();

        try {
            $unmappedDungeon = $this->createDungeon(withMappingVersion: false);
            $classicDungeon  = $this->createDungeon(withMappingVersion: false);
            $floor           = Floor::query()->where('dungeon_id', $classicDungeon->id)->sole();
            $classicStartIds = $this->createDungeonStarts($this->createMappingVersionForGameVersion($classicDungeon, $classicEra), $floor);
            $viewService     = app(ViewServiceInterface::class);
            DB::enableQueryLog();

            // Act
            $dungeonStartsByDungeonId = $viewService->getDungeonStartsByDungeonId();

            // Assert
            $this->assertLessThanOrEqual(10, count(DB::getQueryLog()));
            $this->assertSame($classicStartIds, $dungeonStartsByDungeonId->get($classicDungeon->id, collect())->pluck('id')->all());
            $this->assertFalse($dungeonStartsByDungeonId->has($unmappedDungeon->id));
        } finally {
            DB::disableQueryLog();
            Cache::store('tmp_file')->flush();
        }
    }

    /**
     * Two starts, since a mapping version with only one gets no dropdown and is left out.
     *
     * @return list<int>
     */
    private function createDungeonStarts(MappingVersion $mappingVersion, Floor $floor): array
    {
        return [
            DungeonStart::factory()->create(['mapping_version_id' => $mappingVersion->id, 'floor_id' => $floor->id])->id,
            DungeonStart::factory()->create(['mapping_version_id' => $mappingVersion->id, 'floor_id' => $floor->id])->id,
        ];
    }
}
