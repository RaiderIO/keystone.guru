<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\DungeonStart;
use App\Models\GameServerRegion;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\MapText;
use App\Models\RouteAttribute;
use App\Models\Season;
use App\Models\User;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\CreatesDungeon;

#[Group('DungeonRouteSaveService')]
final class DungeonRouteSaveServiceSaveTest extends DungeonRouteSaveServiceTestCase
{
    use CreatesDungeon;

    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->user->delete();

        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * A season service whose edit-path lookups (`getUpcomingSeasonForDungeon` /
     * `getMostRecentSeasonForDungeon`) both resolve to no season.
     *
     * @return Stub&SeasonServiceInterface
     */
    private function noSeasonService(): Stub
    {
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getUpcomingSeasonForDungeon')->willReturn(null);
        $seasonService->method('getMostRecentSeasonForDungeon')->willReturn(null);

        return $seasonService;
    }

    /**
     * A season service whose edit-path lookup resolves to the given season.
     *
     * @return Stub&SeasonServiceInterface
     */
    private function seasonServiceReturning(Season $season): Stub
    {
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getUpcomingSeasonForDungeon')->willReturn($season);

        return $seasonService;
    }

    /**
     * @return array{0: DungeonRoute, 1: DungeonStart} The route, and the start it uses.
     */
    private function createRouteWithEverySettingSet(): array
    {
        $dungeon          = $this->getDungeonWithNonFacadeFloor(static fn(Builder $query) => $query->where('speedrun_enabled', true)->has('dungeonSpeedrunDifficulties'));
        $mappingVersionId = $dungeon->getCurrentMappingVersionOrFail()->id;
        $dungeonStart     = $this->createDungeonStart($mappingVersionId, $dungeon->floors->firstOrFail()->id);

        $route = DungeonRoute::factory()->create([
            'author_id'                  => $this->user->id,
            'dungeon_id'                 => $dungeon->id,
            'mapping_version_id'         => $mappingVersionId,
            'teeming'                    => true,
            'pull_gradient'              => '0 #ff0000,100 #00ff00',
            'pull_gradient_apply_always' => true,
            'dungeon_difficulty'         => $dungeon->getEnabledSpeedrunDifficulties()[0],
            'dungeon_start_id'           => $dungeonStart->id,
            'demo'                       => true,
        ]);

        return [$route, $dungeonStart];
    }

    /**
     * @return list<int>
     */
    private function affixGroupIdsOf(DungeonRoute $route): array
    {
        return array_values(DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->pluck('affix_group_id')->all());
    }

    private function loadTwwS3Season(): Season
    {
        $season = Season::with('affixGroups.affixes')->find(Season::SEASON_TWW_S3);
        $this->assertNotNull($season, 'Season TWW S3 must exist in the database');

        return $season;
    }

    // -------------------------------------------------------------------------
    // save — new route, happy paths
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenNewRoute_savesRouteAndReturnsTrue(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Test Route',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertTrue($route->exists);
            $this->assertNotEmpty($route->public_key);
            $this->assertEquals($dungeon->id, $route->dungeon_id);
            $this->assertGreaterThan(0, $route->mapping_version_id);
            $this->assertEquals(1, $route->faction_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenANewRouteWhileAnotherUserIsAuthenticated_attributesTheRouteToThePassedUser(): void
    {
        // Arrange
        $authenticated = User::factory()->create();
        $dungeon       = $this->getRetailDungeon();
        $service       = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route         = new DungeonRoute();
        $validated     = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Test Route',
        ];
        Auth::login($authenticated);

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame($this->user->id, self::freshModel($route)->author_id);
        } finally {
            // Logging out after the delete would save the user's remember token, inserting the row again
            Auth::logout();
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $authenticated->delete();
        }
    }

    #[Test]
    public function save_givenNewRoute_queuesThumbnailRefresh(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();

        $thumbnailService = $this->createMockPublic(ThumbnailServiceInterface::class);
        $thumbnailService->expects($this->once())->method('queueThumbnailRefresh')->willReturn(true);

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $thumbnailService);
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Test Route',
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
        // Assert: PHPUnit verifies expects($this->once()) automatically after the test
    }

    // -------------------------------------------------------------------------
    // save — input normalization
    // -------------------------------------------------------------------------

    #[Test]
    #[DataProvider('titleProvider')]
    public function save_givenTitle_resolvesExpectedTitle(string $inputTitle, bool $expectFallback): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => $inputTitle,
        ];
        $expected = $expectFallback ? __($dungeon->name) : $inputTitle;

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame($expected, $route->title);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function titleProvider(): array
    {
        return [
            'a real title is kept as-is'                        => ['My Cool Route', false],
            'an empty title falls back to the dungeon name'     => ['', true],
            'a slug-empty title falls back to the dungeon name' => ['!!! ###', true],
        ];
    }

    #[Test]
    #[DataProvider('factionIdProvider')]
    public function save_givenFactionId_resolvesExpectedFactionId(int $inputFactionId, int $expectedFactionId): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => $inputFactionId,
            'dungeon_route_title' => 'Faction Test',
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($expectedFactionId, $route->faction_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function factionIdProvider(): array
    {
        return [
            'zero falls back to Unspecified (1)' => [0, 1],
            'Horde is kept'                      => [2, 2],
            'Alliance is kept'                   => [3, 3],
        ];
    }

    /**
     * @param array<int, int> $inputSeasonalIndex
     */
    #[Test]
    #[DataProvider('seasonalIndexProvider')]
    public function save_givenSeasonalIndex_storesParsedIndex(array $inputSeasonalIndex, int $expectedIndex): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Seasonal Index Test',
            'seasonal_index'      => $inputSeasonalIndex,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($expectedIndex, $route->seasonal_index);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: array<int, int>, 1: int}>
     */
    public static function seasonalIndexProvider(): array
    {
        return [
            'first index zero' => [[0], 0],
            'a non-zero index' => [[3], 3],
        ];
    }

    #[Test]
    #[DataProvider('levelRangeProvider')]
    public function save_givenLevelRange_storesParsedLevels(string $rawLevel, int $expectedMin, ?int $expectedMax): void
    {
        // Arrange — no active season, so the season key level max used as the implicit upper bound is null
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Level Range Test',
            'dungeon_route_level' => $rawLevel,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($expectedMin, $route->level_min);
            $this->assertEquals($expectedMax, $route->level_max);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: int|null}>
     */
    public static function levelRangeProvider(): array
    {
        return [
            'explicit min and max'          => ['5;10', 5, 10],
            'min only leaves max unbounded' => ['8', 8, null],
        ];
    }

    #[Test]
    public function save_givenSpeedrunDungeonWithEnabledDifficulty_keepsChosenDifficulty(): void
    {
        // Arrange — pick a speedrun dungeon with several enabled speedrun difficulties and choose one that is not the
        // first, so keeping the choice is distinguishable from falling back to the first enabled difficulty
        $dungeon = $this->getDungeonWithNonFacadeFloor(
            fn(Builder $query) => $query->where('speedrun_enabled', true)->has('dungeonSpeedrunDifficulties', '>=', 2),
        );
        $enabledDifficulties = $dungeon->getEnabledSpeedrunDifficulties();
        $chosenDifficulty    = end($enabledDifficulties);
        $this->assertIsInt($chosenDifficulty);

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Speedrun Test',
            // A difficulty that is enabled for this dungeon should be respected
            'dungeon_difficulty' => $chosenDifficulty,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($chosenDifficulty, $route->dungeon_difficulty);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenSpeedrunDungeonWithDisabledDifficulty_fallsBackToFirstEnabled(): void
    {
        // Arrange — pick a speedrun dungeon that has at least one enabled speedrun difficulty
        $dungeon = $this->getDungeonWithNonFacadeFloor(
            fn(Builder $query) => $query->where('speedrun_enabled', true)->whereHas('dungeonSpeedrunDifficulties'),
        );
        $enabledDifficulties = $dungeon->getEnabledSpeedrunDifficulties();
        // A difficulty that is NOT enabled for this dungeon
        $disabledDifficulty = collect(DungeonDifficulty::values())
            ->first(fn(int $difficulty) => !in_array($difficulty, $enabledDifficulties, true));

        $this->assertNotNull($disabledDifficulty, 'Expected a dungeon that does not enable every difficulty');

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Speedrun Fallback Test',
            'dungeon_difficulty'  => $disabledDifficulty,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert — falls back to the first enabled difficulty
            $this->assertEquals($enabledDifficulties[0], $route->dungeon_difficulty);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenNonSpeedrunDungeonWithDifficulty_discardsDifficulty(): void
    {
        // Arrange — retail M+ dungeons are not speedrun-enabled. Regression test for GitHub issue #3535:
        // a submitted difficulty is discarded for non-speedrun dungeons (defense in depth against a stale
        // value carried over from a previously-selected speedrun dungeon).
        $dungeon = $this->getNonSpeedrunDungeon();
        $this->assertFalse((bool)$dungeon->speedrun_enabled, 'Expected a non-speedrun retail dungeon ' . $dungeon->key);

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Difficulty Discarded Test',
            'dungeon_difficulty'  => DungeonDifficulty::TWENTY_FIVE_MAN->value,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertNull($route->getRawOriginal('dungeon_difficulty'));
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenAdminWithDemoFlag_setsDemoTrue(): void
    {
        // Arrange — user 1 is the seeded admin; the demo flag is only honored for admins
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Demo Test',
            'demo'                => 1,
        ];

        try {
            // Act
            $service->save($route, $validated, User::findOrFail(1));

            // Assert
            $this->assertTrue((bool)$route->demo);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenNonAdminWithDemoFlag_leavesDemoFalse(): void
    {
        // Arrange
        $user      = User::factory()->create();
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Demo Test',
            'demo'                => 1,
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $user);

            // Assert
            $this->assertTrue($result);
            $this->assertFalse((bool)self::freshModel($route)->demo);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $user->delete();
        }
    }

    // -------------------------------------------------------------------------
    // save — child relations
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenNewRouteWithPlayerClasses_createsJunctionRecords(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $classId   = CharacterClass::where('key', CharacterClass::CHARACTER_CLASS_WARRIOR)->value('id');
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Class Test',
            'class'               => [$classId],
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals(
                1,
                DungeonRoutePlayerClass::where('dungeon_route_id', $route->id)->count(),
                sprintf('Expected 1 player class junction record for route %d', $route->id),
            );
            $this->assertEquals(
                $classId,
                DungeonRoutePlayerClass::where('dungeon_route_id', $route->id)->value('character_class_id'),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenNewRouteWithPlayerRaces_createsJunctionRecords(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $raceId    = CharacterRace::query()->value('id');
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Race Test',
            'race'                => [$raceId],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals(1, DungeonRoutePlayerRace::where('dungeon_route_id', $route->id)->count());
            $this->assertEquals(
                $raceId,
                DungeonRoutePlayerRace::where('dungeon_route_id', $route->id)->value('character_race_id'),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenNewRouteWithSpecializations_createsJunctionRecords(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $specId    = CharacterClassSpecialization::query()->value('id');
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Spec Test',
            'specialization'      => [$specId],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals(1, DungeonRoutePlayerSpecialization::where('dungeon_route_id', $route->id)->count());
            $this->assertEquals(
                $specId,
                DungeonRoutePlayerSpecialization::where('dungeon_route_id', $route->id)->value('character_class_specialization_id'),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenNewRouteWithAttributes_createsJunctionRecords(): void
    {
        // Arrange
        $dungeon     = $this->getRetailDungeon();
        $routeAttrId = RouteAttribute::query()->value('id');
        $service     = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route       = new DungeonRoute();
        $validated   = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Attribute Test',
            'attributes'          => [$routeAttrId],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals(1, DungeonRouteAttribute::where('dungeon_route_id', $route->id)->count());
            $this->assertEquals(
                $routeAttrId,
                DungeonRouteAttribute::where('dungeon_route_id', $route->id)->value('route_attribute_id'),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenExistingRouteWithPlayerClasses_replacesOldClasses(): void
    {
        // Arrange
        $route     = DungeonRoute::factory()->create();
        $warriorId = CharacterClass::where('key', CharacterClass::CHARACTER_CLASS_WARRIOR)->value('id');
        $mageId    = CharacterClass::where('key', CharacterClass::CHARACTER_CLASS_MAGE)->value('id');

        DungeonRoutePlayerClass::create(['dungeon_route_id' => $route->id, 'character_class_id' => $warriorId]);

        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $validated = [
            'dungeon_id' => $route->dungeon_id,
            'faction_id' => $route->faction_id,
            'class'      => [$mageId],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals(
                1,
                DungeonRoutePlayerClass::where('dungeon_route_id', $route->id)->count(),
                'Old player classes must be replaced, not appended',
            );
            $this->assertEquals(
                $mageId,
                DungeonRoutePlayerClass::where('dungeon_route_id', $route->id)->value('character_class_id'),
            );
        } finally {
            $this->cleanupRoute($route);
        }
    }

    // -------------------------------------------------------------------------
    // save — affix groups
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenNewRouteWithAffixGroups_createsJunctionRecords(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();
        $season  = $this->loadTwwS3Season();

        // Pick a non-teeming affix group (teeming is false by default on new routes)
        $affixGroup = $season->affixGroups->first(fn($ag) => !$ag->hasAffix('Teeming') && $ag->id > 0);
        $this->assertNotNull($affixGroup, 'Expected at least one non-teeming affix group in TWW S3');

        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'           => $dungeon->id,
            'faction_id'           => 1,
            'dungeon_route_title'  => 'Affix Test',
            'route_select_affixes' => [(string)$affixGroup->id],
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals(
                1,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->count(),
                sprintf('Expected 1 affix group junction record for route %d', $route->id),
            );
            $this->assertEquals(
                $affixGroup->id,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->value('affix_group_id'),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenExistingRouteWithAffixGroups_replacesOldAffixGroups(): void
    {
        // Arrange
        $route  = DungeonRoute::factory()->create(['season_id' => null]);
        $season = $this->loadTwwS3Season();

        $affixGroups = $season->affixGroups->filter(fn($ag) => !$ag->hasAffix('Teeming') && $ag->id > 0)->values();
        $this->assertGreaterThanOrEqual(2, $affixGroups->count(), 'Need at least 2 non-teeming affix groups for this test');

        $oldAffixGroup = $affixGroups->get(0);
        $this->assertNotNull($oldAffixGroup);
        $newAffixGroup = $affixGroups->get(1);
        $this->assertNotNull($newAffixGroup);

        DungeonRouteAffixGroup::create([
            'dungeon_route_id' => $route->id,
            'affix_group_id'   => $oldAffixGroup->id,
        ]);

        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($season));
        $validated = [
            'dungeon_id'           => $route->dungeon_id,
            'faction_id'           => $route->faction_id,
            'route_select_affixes' => [(string)$newAffixGroup->id],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals(
                1,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->count(),
                'Expected old affix group to be replaced by exactly one new affix group',
            );
            $this->assertEquals(
                $newAffixGroup->id,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->value('affix_group_id'),
                sprintf('Expected new affix group id %d', $newAffixGroup->id),
            );
        } finally {
            $this->cleanupRoute($route);
        }
    }

    #[Test]
    public function save_givenExistingRouteOfEarlierSeason_takesOnlyAffixGroupsOfThatSeason(): void
    {
        // Arrange
        $route         = DungeonRoute::factory()->create(['season_id' => Season::SEASON_TWW_S2]);
        $ownAffixGroup = Season::findOrFail(Season::SEASON_TWW_S2)->affixGroups->firstOrFail();
        $newestSeason  = $this->loadTwwS3Season();
        $service       = $this->buildService(seasonService: $this->seasonServiceReturning($newestSeason));
        $affixGroupIds = [$newestSeason->affixGroups->firstOrFail()->id, $ownAffixGroup->id];
        $validated     = [
            'dungeon_id'           => $route->dungeon_id,
            'faction_id'           => $route->faction_id,
            'route_select_affixes' => array_map(strval(...), $affixGroupIds),
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame([$ownAffixGroup->id], $this->affixGroupIdsOf($route));
            $this->assertSame(Season::SEASON_TWW_S2, self::freshModel($route)->season_id);
        } finally {
            $this->cleanupRoute($route);
        }
    }

    #[Test]
    public function save_givenExistingRouteOfASeasonWithoutAffixGroups_takesThoseOfTheDungeonsSeason(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create(['season_id' => Season::SEASON_TWW_S2]);
        $route->setRelation('season', new Season()->setRelation('affixGroups', new EloquentCollection()));
        $newestSeason = $this->loadTwwS3Season();
        $affixGroup   = $newestSeason->affixGroups->firstOrFail();
        $service      = $this->buildService(seasonService: $this->seasonServiceReturning($newestSeason));
        $validated    = [
            'dungeon_id'           => $route->dungeon_id,
            'faction_id'           => $route->faction_id,
            'route_select_affixes' => [(string)$affixGroup->id],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame([$affixGroup->id], $this->affixGroupIdsOf($route));
        } finally {
            $this->cleanupRoute($route);
        }
    }

    /**
     * @param list<int> $affixGroupIds
     */
    #[Test]
    #[DataProvider('storedAffixGroupsDataProvider')]
    public function save_givenTheAffixGroupsTheRouteHas_keepsThem(?int $seasonId, bool $teeming, array $affixGroupIds, int $expectedSeasonId): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create(['season_id' => $seasonId, 'teeming' => $teeming]);
        foreach ($affixGroupIds as $affixGroupId) {
            DungeonRouteAffixGroup::create(['dungeon_route_id' => $route->id, 'affix_group_id' => $affixGroupId]);
        }
        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($this->loadTwwS3Season()));
        $validated = [
            'dungeon_id'           => $route->dungeon_id,
            'faction_id'           => $route->faction_id,
            'route_select_affixes' => array_map(strval(...), $affixGroupIds),
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame($affixGroupIds, $this->affixGroupIdsOf($route));
            $this->assertSame($expectedSeasonId, self::freshModel($route)->season_id);
        } finally {
            $this->cleanupRoute($route);
        }
    }

    /**
     * @return array<string, array{0: int|null, 1: bool, 2: list<int>, 3: int}> Season id of the route, whether it has
     *                                                                          teeming, its affix groups, and its season
     *                                                                          id after the save.
     */
    public static function storedAffixGroupsDataProvider(): array
    {
        return [
            'no season'                      => [null, false, [37, 38], Season::SEASON_BFA_S4],
            'most of one season'             => [null, false, [1, 2, 109], Season::SEASON_BFA_S1],
            'season none of them is of'      => [Season::SEASON_DF_S2, false, [1, 2], Season::SEASON_DF_S2],
            'teeming in a season without it' => [Season::SEASON_DF_S2, true, [109], Season::SEASON_DF_S2],
        ];
    }

    #[Test]
    public function save_givenNewRouteWithoutAffixSelection_ensuresDefaultAffixGroup(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $season    = $this->loadTwwS3Season();
        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Default Affix Test',
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertGreaterThanOrEqual(
                1,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->count(),
                'A new route with an active season but no selection must get a default affix group',
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @param array{0: int|null, 1: int|null, 2: int|null, 3: int} $expected Level min, level max, season id and number of affix groups.
     */
    #[Test]
    #[DataProvider('seasonMembershipDataProvider')]
    public function save_givenKeyLevelsAndAffixGroups_storesThemOnlyForADungeonOfASeason(bool $hasBeenInSeason, bool $new, array $expected): void
    {
        // Arrange
        $dungeon    = $hasBeenInSeason ? $this->getRetailDungeon() : $this->createDungeon();
        $season     = $this->loadTwwS3Season();
        $affixGroup = $season->affixGroups->firstOrFail();
        $service    = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route      = new DungeonRoute();

        try {
            if (!$new) {
                $route = DungeonRoute::factory()->create([
                    'dungeon_id'         => $dungeon->id,
                    'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
                    'season_id'          => $season->id,
                    'level_min'          => 2,
                    'level_max'          => 30,
                ]);
                DungeonRouteAffixGroup::create(['dungeon_route_id' => $route->id, 'affix_group_id' => $affixGroup->id]);
            }

            // Act
            $service->save($route, [
                'dungeon_id'           => $dungeon->id,
                'faction_id'           => 1,
                'dungeon_route_title'  => 'Season membership test',
                'dungeon_route_level'  => '5;12',
                'route_select_affixes' => [(string)$affixGroup->id],
            ], $this->user);

            // Assert
            $saved = self::freshModel($route);
            $this->assertSame($expected, [$saved->level_min, $saved->level_max, $saved->season_id, count($this->affixGroupIdsOf($route))]);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: array{0: int|null, 1: int|null, 2: int|null, 3: int}}>
     */
    public static function seasonMembershipDataProvider(): array
    {
        return [
            'new route, dungeon of a season'          => [true, true, [5, 12, Season::SEASON_TWW_S3, 1]],
            'new route, dungeon outside seasons'      => [false, true, [null, null, null, 0]],
            'existing route, dungeon of a season'     => [true, false, [5, 12, Season::SEASON_TWW_S3, 1]],
            'existing route, dungeon outside seasons' => [false, false, [null, null, null, 0]],
        ];
    }

    #[Test]
    public function save_givenAnExistingRouteWithTeeming_takesOnlyTheTeemingAffixGroups(): void
    {
        // Arrange
        $season        = Season::with('affixGroups.affixes')->findOrFail(Season::SEASON_BFA_S4);
        $teemingGroup  = $season->getSelectableAffixGroups(true)->firstOrFail();
        $ordinaryGroup = $season->getSelectableAffixGroups()->firstOrFail();
        $route         = DungeonRoute::factory()->create(['season_id' => $season->id, 'teeming' => true]);
        $service       = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());

        try {
            // Act
            $result = $service->save($route, [
                'dungeon_id'           => $route->dungeon_id,
                'faction_id'           => 1,
                'dungeon_route_title'  => 'Teeming route',
                'route_select_affixes' => [(string)$ordinaryGroup->id, (string)$teemingGroup->id],
            ], $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame([$teemingGroup->id], DungeonRouteAffixGroup::query()->where('dungeon_route_id', $route->id)->pluck('affix_group_id')->all());
        } finally {
            $this->cleanupRoute($route);
        }
    }

    /**
     * @param list<string> $selected Any of 'valid', 'other season', 'teeming' and 'unknown'
     */
    #[Test]
    #[DataProvider('save_givenASelectionOfAffixGroups_DataProvider')]
    public function save_givenASelectionOfAffixGroups_savesOnlyTheValidOnesElseKeepsOrDefaults(
        bool    $new,
        ?string $current,
        array   $selected,
        string  $expected,
    ): void {
        // Arrange
        $season        = Season::with('affixGroups.affixes')->findOrFail(Season::SEASON_BFA_S4);
        $default       = app(SeasonAffixGroupServiceInterface::class)->getDefaultAffixGroup($season, GameServerRegion::getUserOrDefaultRegion($this->user));
        $selectable    = $season->getSelectableAffixGroups()->where('id', '!=', $default?->id)->values();
        $affixGroupIds = [
            'default'      => $default?->id,
            'valid'        => $selectable->get(0)?->id,
            'kept'         => $selectable->get(1)?->id,
            'teeming'      => $season->affixGroups->first(static fn(AffixGroup $affixGroup): bool => $affixGroup->hasAffix(Affix::AFFIX_TEEMING))?->id,
            'other season' => $this->loadTwwS3Season()->affixGroups->first()?->id,
            'unknown'      => PHP_INT_MAX,
        ];
        $this->assertNotContains(null, $affixGroupIds);

        $route = $new ? new DungeonRoute() : DungeonRoute::factory()->create(['season_id' => null]);
        if ($current !== null) {
            DungeonRouteAffixGroup::create(['dungeon_route_id' => $route->id, 'affix_group_id' => $affixGroupIds[$current]]);
        }

        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $validated = [
            'dungeon_id'           => $new ? $this->getRetailDungeon()->id : $route->dungeon_id,
            'faction_id'           => 1,
            'dungeon_route_title'  => 'Affix selection test',
            'route_select_affixes' => array_map(static fn(string $key): string => (string)$affixGroupIds[$key], $selected),
        ];

        try {
            // Act
            $this->assertTrue($service->save($route, $validated, $this->user));

            // Assert
            $this->assertSame(
                [$affixGroupIds[$expected]],
                DungeonRouteAffixGroup::query()->where('dungeon_route_id', $route->id)->pluck('affix_group_id')->all(),
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /** @return array<string, array{bool, string|null, list<string>, string}> */
    public static function save_givenASelectionOfAffixGroups_DataProvider(): array
    {
        return [
            'new route, another season\'s group'                     => [true, null, ['other season'], 'default'],
            'new route, unknown group'                               => [true, null, ['unknown'], 'default'],
            'new route, teeming group'                               => [true, null, ['teeming'], 'default'],
            'new route, one valid group'                             => [true, null, ['other season', 'valid'], 'valid'],
            'existing route, another season\'s group'                => [false, 'kept', ['other season'], 'kept'],
            'existing route, teeming group'                          => [false, 'kept', ['teeming'], 'kept'],
            'existing route, one valid group'                        => [false, 'kept', ['teeming', 'valid', 'unknown'], 'valid'],
            'existing route, nothing selected'                       => [false, 'kept', [], 'kept'],
            'existing route without groups, another season\'s group' => [false, null, ['other season'], 'default'],
            'existing route without groups, nothing selected'        => [false, null, [], 'default'],
        ];
    }

    #[Test]
    public function save_givenASeasonWithoutAffixGroups_savesTheRouteWithoutOne(): void
    {
        // Arrange
        $season    = $this->loadTwwS3Season()->setRelation('affixGroups', new EloquentCollection());
        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($season), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $this->getRetailDungeon()->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'No affix groups test',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame(0, DungeonRouteAffixGroup::query()->where('dungeon_route_id', $route->id)->count());
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenAffixSelectionButNoActiveSeason_keepsExistingAffixes(): void
    {
        // Arrange
        $route      = DungeonRoute::factory()->create(['season_id' => null]);
        $affixGroup = $this->loadTwwS3Season()->getSelectableAffixGroups()->first();
        $this->assertNotNull($affixGroup, 'Expected at least one selectable affix group in TWW S3');

        DungeonRouteAffixGroup::create([
            'dungeon_route_id' => $route->id,
            'affix_group_id'   => $affixGroup->id,
        ]);

        // The dungeon has no season
        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $validated = [
            'dungeon_id'           => $route->dungeon_id,
            'faction_id'           => $route->faction_id,
            'route_select_affixes' => [(string)$affixGroup->id],
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertSame([$affixGroup->id], $this->affixGroupIdsOf($route));
        } finally {
            $this->cleanupRoute($route);
        }
    }

    // -------------------------------------------------------------------------
    // save — template clone
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenNewRouteWithTemplateFlag_clonesTemplateRelations(): void
    {
        // Arrange — a dungeon without a demo route of its own, so the demo route below is the only template
        $dungeon = $this->getDungeonWithNonFacadeFloor(
            fn(Builder $query) => $query
                ->whereNotNull('challenge_mode_id')
                ->whereDoesntHave('dungeonRoutes', fn(Builder $sub) => $sub->where('demo', true)),
        );
        $demoRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
            'demo'               => true,
            'teeming'            => false,
        ]);
        KillZone::create([
            'dungeon_route_id' => $demoRoute->id,
            'color'            => '#ff0000',
            'index'            => 1,
        ]);
        MapText::factory()->create(['dungeon_route_id' => $demoRoute->id, 'text' => 'Wait here']);

        $log    = LoggingFixtures::createDungeonRouteSaveServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh(), log: $log);
        $newRoute  = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $demoRoute->dungeon_id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Template Test',
            'template'            => true,
        ];

        try {
            // Act
            $result = $service->save($newRoute, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame(1, KillZone::where('dungeon_route_id', $newRoute->id)->count(), 'The template\'s pulls must be cloned into the new route');
            $this->assertSame(['Wait here'], $newRoute->mapTexts()->pluck('text')->all());
            $this->assertSame(1, $events->count('saveTemplateCloneStart'));
            $this->assertSame(1, $events->count('saveTemplateCloneEnd'));
        } finally {
            if ($newRoute->exists) {
                $this->cleanupRoute($newRoute);
            }
            $this->cleanupRoute($demoRoute);
        }
    }

    #[Test]
    public function save_givenTemplateFlagButNoDemoRoute_doesNotClone(): void
    {
        // Arrange — pick a retail dungeon that has no demo route to use as a template
        $dungeon = $this->getDungeonWithNonFacadeFloor(
            fn(Builder $query) => $query
                ->whereNotNull('challenge_mode_id')
                ->whereDoesntHave('dungeonRoutes', fn(Builder $sub) => $sub->where('demo', true)),
        );

        $log    = LoggingFixtures::createDungeonRouteSaveServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh(), log: $log);
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'No Template Test',
            'template'            => true,
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertSame(1, $events->count('saveStart'));
            $this->assertSame(0, $events->count('saveTemplateCloneStart'));
            $this->assertSame(0, $events->count('saveTemplateCloneEnd'));
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    // -------------------------------------------------------------------------
    // save — existing route & failure paths
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenExistingRoute_updatesRouteAndReturnsTrue(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create();

        $thumbnailService = $this->createMockPublic(ThumbnailServiceInterface::class);
        $thumbnailService->expects($this->never())->method('queueThumbnailRefresh');

        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $thumbnailService);
        $validated = [
            'dungeon_id'          => $route->dungeon_id,
            'faction_id'          => $route->faction_id,
            'dungeon_route_title' => 'Updated Title',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals('Updated Title', self::freshModel($route)->title);
        } finally {
            $this->cleanupRoute($route);
        }
    }

    #[Test]
    public function save_givenExistingRouteWithoutDungeonId_usesExistingDungeonId(): void
    {
        // Arrange
        $route             = DungeonRoute::factory()->create();
        $originalDungeonId = $route->dungeon_id;

        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $validated = [
            // intentionally no dungeon_id
            'faction_id'          => $route->faction_id,
            'dungeon_route_title' => 'No Dungeon Id Test',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals($originalDungeonId, $route->dungeon_id);
        } finally {
            $this->cleanupRoute($route);
        }
    }

    // -------------------------------------------------------------------------
    // save — season assignment
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenExistingRouteOfEarlierSeason_keepsItsOwnSeason(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create(['season_id' => Season::SEASON_TWW_S2]);

        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($this->loadTwwS3Season()));
        $validated = [
            'dungeon_id'          => $route->dungeon_id,
            'faction_id'          => $route->faction_id,
            'dungeon_route_title' => 'Season Kept Test',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals(
                Season::SEASON_TWW_S2,
                self::freshModel($route)->season_id,
                'Editing a route must not move it to a newer season',
            );
        } finally {
            $this->cleanupRoute($route);
        }
    }

    #[Test]
    public function save_givenExistingRouteWithoutSeason_assignsResolvedSeason(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create(['season_id' => null]);

        $service   = $this->buildService(seasonService: $this->seasonServiceReturning($this->loadTwwS3Season()));
        $validated = [
            'dungeon_id'          => $route->dungeon_id,
            'faction_id'          => $route->faction_id,
            'dungeon_route_title' => 'Season Backfill Test',
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals(Season::SEASON_TWW_S3, self::freshModel($route)->season_id);
        } finally {
            $this->cleanupRoute($route);
        }
    }

    #[Test]
    public function save_givenExistingRouteMovedToAnotherDungeon_resolvesSeasonAgain(): void
    {
        // Arrange
        $route = DungeonRoute::factory()->create(['season_id' => Season::SEASON_TWW_S2]);

        $otherDungeon = $this->getDungeonWithNonFacadeFloor(
            static fn(Builder $query) => $query->whereNotNull('challenge_mode_id')->where('id', '!=', $route->dungeon_id),
        );

        $season     = $this->loadTwwS3Season();
        $affixGroup = $season->affixGroups->firstOrFail();
        $service    = $this->buildService(seasonService: $this->seasonServiceReturning($season));
        $validated  = [
            'dungeon_id'           => $otherDungeon->id,
            'faction_id'           => $route->faction_id,
            'dungeon_route_title'  => 'Season Redetermined Test',
            'route_select_affixes' => [(string)$affixGroup->id],
        ];

        try {
            // Act
            $result = $service->save($route, $validated, $this->user);

            // Assert
            $this->assertTrue($result);
            $this->assertEquals(Season::SEASON_TWW_S3, self::freshModel($route)->season_id);
            $this->assertSame([$affixGroup->id], $this->affixGroupIdsOf($route));
        } finally {
            $this->cleanupRoute($route);
        }
    }

    // -------------------------------------------------------------------------
    // save — dungeon start
    // -------------------------------------------------------------------------

    #[Test]
    public function save_givenValidDungeonStart_storesDungeonStartId(): void
    {
        // Arrange — a dungeon start belonging to the dungeon's current mapping version
        $dungeon      = $this->getRetailDungeon();
        $dungeonStart = $this->createDungeonStart($dungeon->getCurrentMappingVersionOrFail()->id, $dungeon->floors->firstOrFail()->id);
        $service      = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route        = new DungeonRoute();
        $validated    = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Dungeon Start Test',
            'dungeon_start_id'    => $dungeonStart->id,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($dungeonStart->id, $route->dungeon_start_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $dungeonStart->delete();
        }
    }

    #[Test]
    public function save_givenForeignDungeonStart_storesNull(): void
    {
        // Arrange — an id that does not exist as a dungeon start of the dungeon's mapping version
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService(), thumbnailService: $this->thumbnailServiceAllowingRefresh());
        $route     = new DungeonRoute();
        $validated = [
            'dungeon_id'          => $dungeon->id,
            'faction_id'          => 1,
            'dungeon_route_title' => 'Foreign Dungeon Start Test',
            'dungeon_start_id'    => PHP_INT_MAX,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertNull($route->dungeon_start_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function save_givenExistingRouteOnNonCurrentMappingVersion_storesStartFromRoutesMappingVersion(): void
    {
        // Arrange — an existing route on a now-outdated mapping version. The chosen start belongs to
        // the route's own mapping version, so it must be validated against that (not the current one).
        $dungeon    = $this->getRetailDungeon();
        $existingMV = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($existingMV);
        $newerMV      = $this->createNewerMappingVersion($dungeon, $existingMV);
        $route        = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'mapping_version_id' => $existingMV->id]);
        $dungeonStart = $this->createDungeonStart($existingMV->id, $dungeon->floors->firstOrFail()->id);

        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $validated = [
            'dungeon_id'       => $dungeon->id,
            'faction_id'       => $route->faction_id,
            'dungeon_start_id' => $dungeonStart->id,
        ];

        try {
            // Act
            $service->save($route, $validated, $this->user);

            // Assert
            $this->assertEquals($dungeonStart->id, $route->dungeon_start_id);
        } finally {
            $this->cleanupRoute($route);
            $dungeonStart->delete();
            $newerMV->delete();
        }
    }

    #[Test]
    #[DataProvider('requestFieldDataProvider')]
    public function save_givenExistingRouteAndFieldLeftOut_keepsItsValue(string $field, mixed $cleared): void
    {
        // Arrange
        $this->user->addRole(Role::ROLE_ADMIN);
        $dungeonStart = null;
        $route        = null;

        try {
            [$route, $dungeonStart] = $this->createRouteWithEverySettingSet();
            $before                 = $route->getAttribute($field);
            $this->assertNotEquals($cleared, $before);

            // Act
            $this->buildService(seasonService: $this->noSeasonService())->save($route, ['dungeon_route_title' => 'New title'], $this->user);

            // Assert
            $saved = self::freshModel($route);
            $this->assertSame('New title', $saved->title);
            $this->assertEquals($before, $saved->getAttribute($field));
        } finally {
            $route?->delete();
            $dungeonStart?->delete();
            $this->user->syncRoles([]);
        }
    }

    #[Test]
    #[DataProvider('requestFieldDataProvider')]
    public function save_givenExistingRouteAndFieldSentEmpty_clearsIt(string $field, mixed $cleared): void
    {
        // Arrange
        $this->user->addRole(Role::ROLE_ADMIN);
        $dungeonStart = null;
        $route        = null;

        try {
            [$route, $dungeonStart] = $this->createRouteWithEverySettingSet();
            $this->assertNotEquals($cleared, $route->getAttribute($field));

            // Act
            $this->buildService(seasonService: $this->noSeasonService())->save($route, [$field => null], $this->user);

            // Assert
            $this->assertEquals($cleared, self::freshModel($route)->getAttribute($field));
        } finally {
            $route?->delete();
            $dungeonStart?->delete();
            $this->user->syncRoles([]);
        }
    }

    /**
     * @return array<string, array{0: string, 1: mixed}> The field, and its value once cleared.
     */
    public static function requestFieldDataProvider(): array
    {
        return [
            'teeming'                    => ['teeming', false],
            'pull gradient'              => ['pull_gradient', ''],
            'pull gradient apply always' => ['pull_gradient_apply_always', false],
            'dungeon difficulty'         => ['dungeon_difficulty', null],
            'dungeon start'              => ['dungeon_start_id', null],
            'demo'                       => ['demo', false],
        ];
    }

    #[Test]
    public function save_givenInvalidDungeonId_throwsModelNotFoundException(): void
    {
        // Arrange
        $service   = $this->buildService();
        $route     = new DungeonRoute();
        $validated = ['dungeon_id' => PHP_INT_MAX];

        // Assert
        $this->expectException(ModelNotFoundException::class);

        // Act
        $service->save($route, $validated, $this->user);
    }
}
