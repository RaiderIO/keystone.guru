<?php

namespace Tests\Feature\App\Service\Mapping;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Mapping\MappingServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * #3757 cold-review follow-up: MappingService::createNewMappingVersionFromMDTMapping()'s null-predecessor path
 * (a dungeon's genuinely first-ever import for a game version) used to resolve its facade geometry source via
 * `$currentMappingVersion ?? $dungeon->getCurrentMappingVersion(null, null)` - reintroducing, one layer down, the exact
 * ambient/unrelated-game-version resolution this whole issue was about fixing at the layer above.
 * `Dungeon::getCurrentMappingVersion(null, null)` ultimately falls back through
 * `GameVersion::getUserOrDefaultGameVersion()`, which depends on the ACTING USER's own `game_version_id` when
 * one is authenticated - context the pipeline's real caller (the `mdt:importmapping` CLI command) never has,
 * but that any other caller of this public method could. `facade_enabled` is now derived from
 * `Dungeon::getFacadeFloor() !== null` (a physical fact about the dungeon, not tied to any mapping version),
 * and the FloorUnion clone source is pinned explicitly and deterministically to the newest facade-enabled
 * mapping version of ANY game version - never to whichever one happens to be "ambiently current".
 *
 * Calls createNewMappingVersionFromMDTMapping() directly (no Lua, no MDT string) so it doesn't touch any of
 * the shared seeded NPC/dungeon rows the real importMappingVersionFromMDT() pipeline rewrites - see
 * MDTMappingImportGameVersionScopingTest, which is deliberately scoped away from this behaviour for exactly
 * that reason.
 */
#[Group('MDT')]
#[Group('MappingVersion')]
#[Group(Tier::FULL)]
final class MappingServiceCreateNewMappingVersionFromMDTMappingTest extends PublicTestCase
{
    #[Test]
    public function createNewMappingVersionFromMDTMapping_givenNoPredecessorAndAuthenticatedUserOnFacadeDisabledGameVersion_stillInheritsFacadeGeometryAndTimerFromDungeonPhysicalFact(): void
    {
        // Arrange
        $mappingService = $this->app->make(MappingServiceInterface::class);

        /** @var GameVersion $targetGameVersion */
        $targetGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_BETA)->firstOrFail();
        /** @var GameVersion $retailGameVersion */
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        /** @var GameVersion $facadeDisabledGameVersion */
        $facadeDisabledGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail();

        $dungeon = $this->getFacadeDungeonWithFacadeDisabledOtherGameVersionAndNoMappingForGameVersion(
            $targetGameVersion,
            $retailGameVersion,
            $facadeDisabledGameVersion,
        );

        $retailMappingVersion = $dungeon->getCurrentMappingVersionForGameVersion($retailGameVersion);
        $this->assertNotNull($retailMappingVersion);
        $facadeDisabledMappingVersion = $this->createFacadeDisabledMappingVersion($dungeon, $facadeDisabledGameVersion);

        // An authenticated user browsing under $facadeDisabledGameVersion. Dungeon::getCurrentMappingVersion(null, null)'s
        // ambient fallback resolves through THIS user's own game_version_id - proving the old ambient-resolution
        // bug is reachable through any caller of createNewMappingVersionFromMDTMapping(), not just the specific
        // CLI/no-auth context the pipeline happens to run under today.
        $user = User::factory()->create(['game_version_id' => $facadeDisabledGameVersion->id]);
        $this->actingAs($user);

        $newMappingVersion = null;

        try {
            // Act - a genuinely first-ever import for $targetGameVersion: $currentMappingVersion is null.
            $newMappingVersion = $mappingService->createNewMappingVersionFromMDTMapping(
                $dungeon,
                $targetGameVersion,
                null,
            );

            // Assert
            $this->assertSame($targetGameVersion->id, $newMappingVersion->game_version_id);
            $this->assertSame(1, $newMappingVersion->version);

            $this->assertSame(
                1,
                $newMappingVersion->facade_enabled,
                'facade_enabled is a physical fact about the dungeon (Dungeon::getFacadeFloor() !== null), independent of which mapping version the acting user\'s ambient game version happens to resolve to.',
            );
            $this->assertSame(
                $retailMappingVersion->floorUnions()->count(),
                $newMappingVersion->floorUnions()->count(),
                'FloorUnions must be cloned from a facade-ENABLED mapping version, not from whichever mapping version the acting user\'s ambient/facade-DISABLED game version happens to resolve to.',
            );
            $this->assertGreaterThan(
                0,
                $newMappingVersion->floorUnions()->count(),
                'Sanity check on the fixture: the retail mapping version this is supposed to clone from must actually have FloorUnions to prove the clone happened.',
            );
            $this->assertSame(
                $retailMappingVersion->timer_max_seconds,
                $newMappingVersion->timer_max_seconds,
                'timer_max_seconds must be carried over from the resolved facade-source mapping version, not left at its NOT NULL DEFAULT 0 column default - CombatLogEventFilter/CombatLogEvent divide by it unguarded.',
            );
        } finally {
            $newMappingVersion?->delete();
            $facadeDisabledMappingVersion->delete();
            $user->delete();
        }
    }

    /**
     * #3762 review follow-up: Wotuu asked why the null-predecessor path only clones FloorUnions and not every
     * physical property (floor switches, map icons, mountable areas). The answer differs per model:
     *
     * - MountableAreas and DungeonFloorSwitchMarkers ARE the same class of physical geometry as FloorUnions
     *   (fixed dungeon terrain/structure, e.g. a mount-speed zone or a staircase between floors) with no other
     *   source to backfill them: MDT has no mount-speed-zone concept at all, and (per Wotuu, second round of
     *   this same thread) modern MDT exports only generate a combined/facade view and no longer supply the
     *   per-floor MapLink POI data MDTMappingImportService::importMapPOIs() used to recreate floor switch
     *   markers from - yet this app still needs them, for both facade mode and the per-floor "visit style"
     *   mode. So both need the same explicit clone FloorUnions get, or a first-ever import silently loses them
     *   forever. importMapPOIs() now guards against duplicating whatever gets cloned in here.
     * - MapIcons correctly stay empty here, but not because they're curated: MDT's own map POI data DOES
     *   describe the physical subset it recognizes (graveyards, dungeon entrances, ...), and
     *   MDTMappingImportService::importMapPOIs() - called right after this method returns, as part of the same
     *   import - already (re)creates those from that data whenever $currentMappingVersion is null. Cloning them
     *   here too would just create duplicate rows moments later in the same import.
     */
    #[Test]
    public function createNewMappingVersionFromMDTMapping_givenNoPredecessor_clonesMountableAreasAndDungeonFloorSwitchMarkersButLeavesMapIconsEmpty(): void
    {
        // Arrange
        $mappingService = $this->app->make(MappingServiceInterface::class);

        /** @var GameVersion $targetGameVersion */
        $targetGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_BETA)->firstOrFail();
        /** @var GameVersion $retailGameVersion */
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        /** @var GameVersion $facadeDisabledGameVersion */
        $facadeDisabledGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail();

        $dungeon = $this->getFacadeDungeonWithPhysicalAndCuratedContentAndNoMappingForGameVersion(
            $targetGameVersion,
            $retailGameVersion,
        );

        $retailMappingVersion = $dungeon->getCurrentMappingVersionForGameVersion($retailGameVersion);
        $this->assertNotNull($retailMappingVersion);

        // Same immunity-to-ambient-resolution setup as the sibling test above.
        $user = User::factory()->create(['game_version_id' => $facadeDisabledGameVersion->id]);
        $this->actingAs($user);

        $newMappingVersion = null;

        try {
            // Act - a genuinely first-ever import for $targetGameVersion: $currentMappingVersion is null.
            $newMappingVersion = $mappingService->createNewMappingVersionFromMDTMapping(
                $dungeon,
                $targetGameVersion,
                null,
            );

            // Assert
            $this->assertSame(
                $retailMappingVersion->mountableAreas()->count(),
                $newMappingVersion->mountableAreas()->count(),
                'MountableAreas are physical dungeon geometry with no other source (MDT has no mount-speed-zone concept), so they must be cloned from the facade source mapping version just like FloorUnions.',
            );
            $this->assertGreaterThan(
                0,
                $newMappingVersion->mountableAreas()->count(),
                'Sanity check on the fixture: the retail mapping version this is supposed to clone from must actually have MountableAreas to prove the clone happened.',
            );

            $this->assertGreaterThan(
                0,
                $retailMappingVersion->mapIcons()->count(),
                'Sanity check on the fixture: the retail mapping version must have MapIcons, otherwise leaving the new mapping version empty would prove nothing.',
            );
            $this->assertSame(
                0,
                $newMappingVersion->mapIcons()->count(),
                'MapIcons must NOT be cloned here - MDTMappingImportService::importMapPOIs() (re)creates the physical ones from MDT\'s own map POI data right after this method returns, so cloning them too would create duplicates.',
            );

            $this->assertSame(
                $retailMappingVersion->dungeonFloorSwitchMarkers()->count(),
                $newMappingVersion->dungeonFloorSwitchMarkers()->count(),
                'DungeonFloorSwitchMarkers are physical dungeon geometry with no other source (modern MDT exports no longer supply per-floor MapLink POI data), so they must be cloned from the facade source mapping version just like FloorUnions/MountableAreas.',
            );
            $this->assertGreaterThan(
                0,
                $newMappingVersion->dungeonFloorSwitchMarkers()->count(),
                'Sanity check on the fixture: the retail mapping version this is supposed to clone from must actually have DungeonFloorSwitchMarkers to prove the clone happened.',
            );
        } finally {
            $newMappingVersion?->delete();
            $user->delete();
        }
    }

    /**
     * A dungeon that (a) physically has a facade floor, (b) has a facade-ENABLED retail mapping version with at
     * least one FloorUnion - the CORRECT source this should clone from, (c) has no mapping version for the
     * facade-disabled game version, so the test can add the facade-DISABLED one the old ambient resolution would
     * have picked up instead, and (d) has zero mapping versions for the target game version, so importing it is
     * a genuine "first ever" case.
     */
    private function getFacadeDungeonWithFacadeDisabledOtherGameVersionAndNoMappingForGameVersion(
        GameVersion $gameVersion,
        GameVersion $retailGameVersion,
        GameVersion $facadeDisabledGameVersion,
    ): Dungeon {
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()
            ->with(['mappingVersions', 'floors'])
            ->get()
            ->first(static function (Dungeon $dungeon) use ($gameVersion, $retailGameVersion, $facadeDisabledGameVersion): bool {
                if ($dungeon->mappingVersions->where('game_version_id', $gameVersion->id)->isNotEmpty()) {
                    return false;
                }

                if ($dungeon->getFacadeFloor() === null) {
                    return false;
                }

                $retailMappingVersion = $dungeon->mappingVersions
                    ->where('game_version_id', $retailGameVersion->id)
                    ->sortByDesc('version')
                    ->first();

                if ($retailMappingVersion === null
                    || !$retailMappingVersion->facade_enabled
                    || $retailMappingVersion->floorUnions()->count() === 0
                    || $retailMappingVersion->timer_max_seconds <= 0
                ) {
                    return false;
                }

                return $dungeon->mappingVersions->where('game_version_id', $facadeDisabledGameVersion->id)->isEmpty();
            });

        if ($dungeon === null) {
            $this->fail(
                'No dungeon found with a physical facade floor, a facade-enabled retail mapping version ' .
                '(with FloorUnions and a timer), and no mapping version for either the target or the ' .
                'facade-disabled game version.',
            );
        }

        return $dungeon;
    }

    /**
     * Inserted quietly, as MappingService::copyMappingVersionToDungeon() does, so no clone-on-create runs.
     */
    private function createFacadeDisabledMappingVersion(Dungeon $dungeon, GameVersion $gameVersion): MappingVersion
    {
        $now = Carbon::now()->toDateTimeString();

        return MappingVersion::findOrFail(MappingVersion::insertGetId([
            'game_version_id'       => $gameVersion->id,
            'dungeon_id'            => $dungeon->id,
            'version'               => 1,
            'enemy_forces_required' => 0,
            'timer_max_seconds'     => 0,
            'facade_enabled'        => 0,
            'created_at'            => $now,
            'updated_at'            => $now,
        ]));
    }

    /**
     * A dungeon that (a) physically has a facade floor, (b) has a facade-ENABLED retail mapping version that is
     * ALSO the deterministically-pinned "newest facade-enabled mapping version of any game version" (so the
     * source under test is unambiguous), with at least one MountableArea, MapIcon and DungeonFloorSwitchMarker -
     * so the clone/no-clone assertions on all three are non-vacuous - and (c) has zero mapping versions for the
     * target game version, so importing it is a genuine "first ever" case.
     */
    private function getFacadeDungeonWithPhysicalAndCuratedContentAndNoMappingForGameVersion(
        GameVersion $gameVersion,
        GameVersion $retailGameVersion,
    ): Dungeon {
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()
            ->with(['mappingVersions', 'floors'])
            ->get()
            ->first(static function (Dungeon $dungeon) use ($gameVersion, $retailGameVersion): bool {
                if ($dungeon->mappingVersions->where('game_version_id', $gameVersion->id)->isNotEmpty()) {
                    return false;
                }

                if ($dungeon->getFacadeFloor() === null) {
                    return false;
                }

                $retailMappingVersion = $dungeon->mappingVersions
                    ->where('game_version_id', $retailGameVersion->id)
                    ->sortByDesc('version')
                    ->first();

                if ($retailMappingVersion === null
                    || !$retailMappingVersion->facade_enabled
                    || $retailMappingVersion->timer_max_seconds <= 0
                    || $retailMappingVersion->mountableAreas()->count() === 0
                    || $retailMappingVersion->mapIcons()->count() === 0
                    || $retailMappingVersion->dungeonFloorSwitchMarkers()->count() === 0
                ) {
                    return false;
                }

                // The deterministic pin picks the newest facade-enabled mapping version of ANY game version -
                // require it to be $retailMappingVersion itself so the fixture is unambiguous.
                $pinnedMappingVersion = $dungeon->mappingVersions()
                    ->where('facade_enabled', true)
                    ->orderByDesc('id')
                    ->first();

                return $pinnedMappingVersion !== null && $pinnedMappingVersion->id === $retailMappingVersion->id;
            });

        if ($dungeon === null) {
            $this->fail(
                'No dungeon found with a physical facade floor, a facade-enabled retail mapping version ' .
                '(with a timer, MountableAreas, MapIcons and DungeonFloorSwitchMarkers) that is also the ' .
                'deterministically-pinned facade source, and no mapping version for the target game version.',
            );
        }

        return $dungeon;
    }

    /**
     * #3762 review round 2: Wotuu corrected the original decision to leave DungeonFloorSwitchMarkers uncloned.
     * Unlike FloorUnions/MountableAreas (facade-specific/ambiguous-without-a-facade-source), DungeonFloorSwitch-
     * Markers are NOT facade-specific geometry - every dungeon has staircases between floors regardless of
     * whether it has a facade floor. A dungeon with NO facade floor at all resolves both `$facadeEnabled` and
     * `$facadeSourceMappingVersion` to false/null, so cloning DungeonFloorSwitchMarkers must not be gated
     * behind either of those - it needs its own source, falling back to the newest mapping version of ANY
     * game version, same deterministic-pin rationale as the facade source.
     */
    #[Test]
    public function createNewMappingVersionFromMDTMapping_givenNoPredecessorAndDungeonWithoutFacadeFloor_stillClonesDungeonFloorSwitchMarkersFromNewestMappingVersionOfAnyGameVersion(): void
    {
        // Arrange
        $mappingService = $this->app->make(MappingServiceInterface::class);

        /** @var GameVersion $targetGameVersion */
        $targetGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_BETA)->firstOrFail();

        $dungeon = $this->getNonFacadeDungeonWithDungeonFloorSwitchMarkersAndNoMappingForGameVersion($targetGameVersion);

        $sourceMappingVersion = $dungeon->mappingVersions()->orderByDesc('id')->without('dungeon')->firstOrFail();

        $newMappingVersion = null;

        try {
            // Act - a genuinely first-ever import for $targetGameVersion on a dungeon with no facade floor at
            // all: $currentMappingVersion is null.
            $newMappingVersion = $mappingService->createNewMappingVersionFromMDTMapping(
                $dungeon,
                $targetGameVersion,
                null,
            );

            // Assert
            $this->assertFalse(
                (bool)$newMappingVersion->facade_enabled,
                'Sanity check on the fixture: this dungeon must have no facade floor, otherwise this test would not distinguish the fix from the already-covered facade case above.',
            );
            $this->assertSame(
                $sourceMappingVersion->dungeonFloorSwitchMarkers()->count(),
                $newMappingVersion->dungeonFloorSwitchMarkers()->count(),
                'DungeonFloorSwitchMarkers must be cloned even for a dungeon with no facade floor - they are ' .
                'physical geometry that exists on every dungeon, not facade-specific like FloorUnions, so ' .
                'their clone source must not be gated behind $facadeSourceMappingVersion.',
            );
            $this->assertGreaterThan(
                0,
                $newMappingVersion->dungeonFloorSwitchMarkers()->count(),
                'Sanity check on the fixture: the source mapping version this is supposed to clone from must actually have DungeonFloorSwitchMarkers to prove the clone happened.',
            );
        } finally {
            $newMappingVersion?->delete();
        }
    }

    /**
     * A dungeon that (a) physically has NO facade floor at all, (b) has at least one mapping version (of any
     * game version) with a DungeonFloorSwitchMarker, and (c) has zero mapping versions for the target game
     * version, so importing it is a genuine "first ever" case.
     */
    private function getNonFacadeDungeonWithDungeonFloorSwitchMarkersAndNoMappingForGameVersion(GameVersion $gameVersion): Dungeon
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()
            ->with(['mappingVersions', 'floors'])
            ->get()
            ->first(static function (Dungeon $dungeon) use ($gameVersion): bool {
                if ($dungeon->mappingVersions->where('game_version_id', $gameVersion->id)->isNotEmpty()) {
                    return false;
                }

                if ($dungeon->getFacadeFloor() !== null) {
                    return false;
                }

                $newestMappingVersion = $dungeon->mappingVersions->sortByDesc('id')->first();

                return $newestMappingVersion !== null && $newestMappingVersion->dungeonFloorSwitchMarkers()->count() > 0;
            });

        if ($dungeon === null) {
            $this->fail(
                'No dungeon found with no facade floor at all, a DungeonFloorSwitchMarker on its newest ' .
                'mapping version, and no mapping version for the target game version.',
            );
        }

        return $dungeon;
    }

    #[Test]
    public function createNewMappingVersionFromMDTMapping_givenPredecessor_copiesItsContentsAndPropertiesOntoTheNextVersion(): void
    {
        // Arrange
        $mappingService = $this->app->make(MappingServiceInterface::class);
        // One dungeon at a time: the current mapping version is lazy-loaded, which a multi-row result forbids
        $dungeon = null;
        foreach (Dungeon::query()->whereNotNull('challenge_mode_id')->orderBy('id')->pluck('id') as $dungeonId) {
            $candidate      = Dungeon::query()->findOrFail((int)$dungeonId);
            $mappingVersion = $candidate->getCurrentMappingVersion(null, null);
            if ($mappingVersion !== null
                && $mappingVersion->enemy_forces_required > 0
                && $mappingVersion->timer_max_seconds > 0
                && $mappingVersion->mapIcons()->exists()
                && $mappingVersion->dungeonStarts()->exists()) {
                $dungeon = $candidate;
                break;
            }
        }

        if ($dungeon === null) {
            $this->fail('No dungeon found whose current mapping version has enemy forces, a timer, map icons and a dungeon start.');
        }

        $currentMappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($currentMappingVersion);
        $gameVersion       = $currentMappingVersion->gameVersion;
        $newMappingVersion = null;

        try {
            // Act
            $newMappingVersion = $mappingService->createNewMappingVersionFromMDTMapping($dungeon, $gameVersion, $currentMappingVersion);

            // Assert
            $this->assertSame($gameVersion->id, $newMappingVersion->game_version_id);
            $this->assertSame($currentMappingVersion->version + 1, $newMappingVersion->version);
            $this->assertSame($currentMappingVersion->enemy_forces_required, $newMappingVersion->enemy_forces_required);
            $this->assertSame($currentMappingVersion->timer_max_seconds, $newMappingVersion->timer_max_seconds);
            $this->assertSame($currentMappingVersion->mapIcons()->count(), $newMappingVersion->mapIcons()->count());
            $this->assertSame($currentMappingVersion->dungeonStarts()->count(), $newMappingVersion->dungeonStarts()->count());
        } finally {
            $newMappingVersion?->delete();
        }
    }
}
