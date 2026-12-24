<?php

namespace Tests\Feature\App\Service\AffixGroup;

use App\Models\AffixGroup\AffixGroup;
use App\Models\AffixGroup\AffixGroupEaseTier;
use App\Models\AffixGroup\AffixGroupEaseTierPull;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use DB;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Feature\Traits\LoadsJsonFiles;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\ServiceFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Throwable;

#[Group(Tier::FULL)]
final class AffixGroupEaseTierServiceTest extends PublicTestCase
{
    use LoadsJsonFiles;

    /**
     * @throws Exception
     * @throws Throwable
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenCorrectResponseWithNoExistingPulls_ShouldCreateNewPull(): void
    {
        // Arrange
        $affixGroupId = 124;
        $response     = $this->getJsonData('response');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceMock(
            $this,
            null,
            $log,
            ['getAffixGroupByString'],
        );

        $affixGroupEaseTierService->expects($this->once())
            ->method('getAffixGroupByString')
            // This is the active affix - trust me bro
            ->willReturn(AffixGroup::findOrFail($affixGroupId));

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = null;

        try {
            // Should not be needed if we use repositories, but we're not at the moment..
            DB::transaction(function () use (&$result, $affixGroupEaseTierService, $response) {
                $result = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            });
        } finally {
            // If it was successful, delete the entry again, so we have a clean database.
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
        $this->assertGreaterThan(0, $result->id);
        // Happen to have 4 tiers active now
        $this->assertSame(4, $loggedEvents->count('parseTierListParseTierStart'));
        $this->assertSame(0, $loggedEvents->count('parseTierListUnknownAffixGroup'));
        $this->assertSame(0, $loggedEvents->count('parseTierListUnknownDungeon'));
        // 8 dungeons
        $this->assertSame(8, $loggedEvents->count('parseTierListSavedDungeonTier'));
        $this->assertSame(4, $loggedEvents->count('parseTierListParseTierEnd'));
    }

    /**
     * @throws Exception
     * @throws Throwable
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_givenARegion_matchesTheTierListsAffixesInThatRegion(): void
    {
        // Arrange
        $affixGroup = AffixGroup::findOrFail(124);
        $europe     = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $response   = $this->getJsonData('response');

        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            null,
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            ['getAffixGroupByString'],
        );
        $affixGroupEaseTierService->method('getAffixGroupByString')
            ->willReturnCallback(static fn(string $affixString, GameServerRegion $region): ?AffixGroup => $region->key === GameServerRegion::EUROPE ? $affixGroup : null);

        // Act
        $result = null;

        try {
            DB::transaction(function () use (&$result, $affixGroupEaseTierService, $response, $europe) {
                $result = $affixGroupEaseTierService->parseTierList($response, $europe);
            });
        } finally {
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
        $this->assertSame($affixGroup->id, $result->affix_group_id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenResponseWithUnknownAffix_ShouldLogUnknownAffixError(): void
    {
        // Arrange
        $response = $this->getJsonData('response_unknown_affix');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceMock(
            $this,
            null,
            $log,
            ['getAffixGroupByString', 'getTiersHash'],
        );

        $affixGroupEaseTierService->expects($this->once())
            ->method('getAffixGroupByString')
            // This is the active affix - trust me bro
            ->willReturn(null);

        $affixGroupEaseTierService->expects($this->never())
            ->method('getTiersHash');

        // Act
        $result = null;

        try {
            $result = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
        } finally {
            // If it was successful, delete the entry again, so we have a clean database.
            $result?->delete();
        }

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     * @throws Throwable
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenResponseWithArchonDungeonNamesRequiringMapping_ShouldResolveThemAndNotLogUnknownDungeon(): void
    {
        // Arrange
        // "Sethraliss" and "Kings' Rest" are how Archon.gg names Temple of Sethraliss and King's Rest respectively -
        // they must resolve via DUNGEON_NAME_MAPPING rather than being logged as unknown dungeons (#4153)
        $affixGroupId = 124;
        $response     = $this->getJsonData('response_dungeon_name_mapping');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceMock(
            $this,
            null,
            $log,
            ['getAffixGroupByString'],
        );

        $affixGroupEaseTierService->expects($this->once())
            ->method('getAffixGroupByString')
            ->willReturn(AffixGroup::findOrFail($affixGroupId));

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = null;

        try {
            DB::transaction(function () use (&$result, $affixGroupEaseTierService, $response) {
                $result = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            });
        } finally {
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
        $this->assertGreaterThan(0, $result->id);
        $this->assertSame(0, $loggedEvents->count('parseTierListUnknownDungeon'));
        // 8 dungeons, including Sethraliss and Kings' Rest
        $this->assertSame(8, $loggedEvents->count('parseTierListSavedDungeonTier'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenResponseWithUnknownDungeon_ShouldLogUnknownDungeonError(): void
    {
        // Arrange
        $response = $this->getJsonData('response_unknown_dungeon');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(),
            $log,
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = null;

        try {
            $result = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
        } finally {
            // If it was successful, delete the entry again, so we have a clean database.
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
        $this->assertSame(1, $loggedEvents->count('parseTierListUnknownDungeon'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenResponseWithDifferentAffixes_ShouldCreateNewPull(): void
    {
        // Arrange
        $response               = $this->getJsonData('response');
        $responseDifferentAffix = $this->getJsonData('response_different_affix');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(),
            $log,
        );
        // Act
        $result                         = null;
        $previousAffixGroupEaseTierPull = null;

        try {
            $previousAffixGroupEaseTierPull = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            $result                         = $affixGroupEaseTierService->parseTierList($responseDifferentAffix, GameServerRegion::getDefaultRegion());
        } finally {
            // If it was successful, delete the entry again, so we have a clean database.
            $previousAffixGroupEaseTierPull?->delete();
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $previousAffixGroupEaseTierPull);
        $this->assertGreaterThan(0, $previousAffixGroupEaseTierPull->id);

        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
        $this->assertGreaterThan(0, $result->id);

        $this->assertNotEquals($previousAffixGroupEaseTierPull->id, $result->id);
        $this->assertNotEquals($previousAffixGroupEaseTierPull->affix_group_id, $result->affix_group_id);
        $this->assertNotEquals($previousAffixGroupEaseTierPull->tiers_hash, $result->tiers_hash);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenResponseWithInvalidLastUpdated_ShouldLogUnknownLastUpdatedError(): void
    {
        // Arrange
        $responseDifferentAffix = $this->getJsonData('response_invalid_last_updated');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(),
            $log,
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = $affixGroupEaseTierService->parseTierList($responseDifferentAffix, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('parseTierListInvalidLastUpdated'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_GivenSameResponse_ShouldReturnNull(): void
    {
        // Arrange
        $response = $this->getJsonData('response');

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(),
            $log,
        );

        // Act
        $result                         = null;
        $previousAffixGroupEaseTierPull = null;

        try {
            $previousAffixGroupEaseTierPull = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            $result                         = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
        } finally {
            // If it was successful, delete the entry again, so we have a clean database.
            $previousAffixGroupEaseTierPull?->delete();
            $result?->delete();
        }

        // Assert
        $this->assertInstanceOf(AffixGroupEaseTierPull::class, $previousAffixGroupEaseTierPull);
        $this->assertGreaterThan(0, $previousAffixGroupEaseTierPull->id);

        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    #[DataProvider('affixStringProvider')]
    public function getAffixGroupByString_givenAffixStringOfTheCurrentSeason_returnsAffixGroupWithThoseAffixes(
        int    $seasonId,
        string $affixString,
    ): void {
        // Arrange
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService($seasonId),
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            [],
            $this->getSeasonAffixGroupService(null),
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString($affixString, GameServerRegion::getDefaultRegion());

        // Assert
        // Multiple affix groups of a season have the exact same affixes, so assert the affixes of the affix group we
        // found rather than which affix group specifically we found - which affix group of those is the correct one
        // is decided by the current affix group instead, see getAffixGroupByString_givenAffixesOfTheCurrentAffixGroup_
        $this->assertInstanceOf(AffixGroup::class, $result);
        $this->assertSame($seasonId, $result->season_id);
        // The affixes are compared by name, which is currently the same as the key of an affix
        $this->assertEqualsCanonicalizing(
            explode(', ', $affixString),
            $result->affixes->pluck('key')->toArray(),
        );
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function affixStringProvider(): array
    {
        return [
            // The amount of affixes an affix group has differs per season - it must not be assumed to be 3 or 4
            'DF S4 (3 affixes)'            => [Season::SEASON_DF_S4, 'Fortified, Entangling, Bolstering'],
            'TWW S3 (4 affixes)'           => [Season::SEASON_TWW_S3, "Xal'atath's Bargain: Ascendant, Fortified, Tyrannical, Xal'atath's Guile"],
            'Midnight S1 (5 affixes)'      => [Season::SEASON_MIDNIGHT_S1, "Lindormi's Guidance, Fortified, Tyrannical, Xal'atath's Bargain: Devour, Xal'atath's Guile"],
            'Affixes in a different order' => [Season::SEASON_MIDNIGHT_S1, "Xal'atath's Guile, Tyrannical, Lindormi's Guidance, Xal'atath's Bargain: Devour, Fortified"],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenAffixesOfTheCurrentAffixGroup_returnsTheCurrentAffixGroup(): void
    {
        // Arrange
        // A season has multiple affix groups with the exact same affixes - the one of the current week must be
        // returned, since ease tiers are looked up by the id of the current affix group. Deliberately take the last
        // of those affix groups, so that this test fails if the first affix group having the affixes is returned.
        $affixGroupsWithTheSameAffixes = $this->getAffixGroupsWithTheSameAffixes(
            Season::SEASON_MIDNIGHT_S1,
            "Lindormi's Guidance, Fortified, Tyrannical, Xal'atath's Bargain: Devour, Xal'atath's Guile",
        );
        $this->assertGreaterThan(1, $affixGroupsWithTheSameAffixes->count());

        $currentAffixGroup = $affixGroupsWithTheSameAffixes->last();
        $this->assertNotNull($currentAffixGroup);

        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            [],
            $this->getSeasonAffixGroupService($currentAffixGroup),
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString(
            $currentAffixGroup->affixes->pluck('key')->join(', '),
            GameServerRegion::getDefaultRegion(),
        );
        $this->assertNotNull($result);

        // Assert
        $this->assertInstanceOf(AffixGroup::class, $result);
        $this->assertSame($currentAffixGroup->id, $result->id);
    }

    /**
     * The current season and the current week's affix group differ per region between the Americas and European
     * resets, so both must be looked up in the region the tier list is matched for.
     *
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenARegion_prefersTheCurrentAffixGroupOfThatRegion(): void
    {
        // Arrange
        $europe                        = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $season                        = Season::findOrFail(Season::SEASON_MIDNIGHT_S1);
        $affixGroupsWithTheSameAffixes = $this->getAffixGroupsWithTheSameAffixes(
            Season::SEASON_MIDNIGHT_S1,
            "Lindormi's Guidance, Fortified, Tyrannical, Xal'atath's Bargain: Devour, Xal'atath's Guile",
        );
        $this->assertGreaterThan(1, $affixGroupsWithTheSameAffixes->count());

        $europeCurrentAffixGroup = $affixGroupsWithTheSameAffixes->last();
        $otherCurrentAffixGroup  = $affixGroupsWithTheSameAffixes->first();
        $this->assertNotNull($europeCurrentAffixGroup);
        $this->assertNotNull($otherCurrentAffixGroup);

        $seasonService = ServiceFixtures::getSeasonServiceMock($this, null, ['getCurrentSeason'], collect([$season]));
        $seasonService->method('getCurrentSeason')
            ->willReturnCallback(static fn(GameServerRegion $region): ?Season => $region->key === GameServerRegion::EUROPE ? $season : null);

        $seasonAffixGroupService = ServiceFixtures::getSeasonAffixGroupServiceMock($this, null, ['getCurrentAffixGroup']);
        $seasonAffixGroupService->method('getCurrentAffixGroup')
            ->willReturnCallback(static fn(Season $season, GameServerRegion $region): AffixGroup => $region->key === GameServerRegion::EUROPE ? $europeCurrentAffixGroup : $otherCurrentAffixGroup);

        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $seasonService,
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            [],
            $seasonAffixGroupService,
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString(
            $europeCurrentAffixGroup->affixes->pluck('key')->join(', '),
            $europe,
        );

        // Assert
        $this->assertInstanceOf(AffixGroup::class, $result);
        $this->assertSame($europeCurrentAffixGroup->id, $result->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenAffixesOfAnotherWeekThanTheCurrentAffixGroup_returnsThatOtherAffixGroup(): void
    {
        // Arrange
        // Archon may still be serving the tier list of the previous week shortly after a reset - the affix group of
        // those affixes must be returned then, not the affix group of the current week
        $affixString       = "Lindormi's Guidance, Fortified, Tyrannical, Xal'atath's Bargain: Ascendant, Xal'atath's Guile";
        $currentAffixGroup = $this->getAffixGroupsWithTheSameAffixes(
            Season::SEASON_MIDNIGHT_S1,
            "Lindormi's Guidance, Fortified, Tyrannical, Xal'atath's Bargain: Devour, Xal'atath's Guile",
        )->firstOrFail();

        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            [],
            $this->getSeasonAffixGroupService($currentAffixGroup),
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString($affixString, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertInstanceOf(AffixGroup::class, $result);
        $this->assertNotSame($currentAffixGroup->id, $result->id);
        $this->assertEqualsCanonicalizing(
            explode(', ', $affixString),
            $result->affixes->pluck('key')->toArray(),
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenCurrentAffixGroupIsOfADifferentSeason_doesNotShortCircuitToThatAffixGroup(): void
    {
        // Arrange
        // Pick a current affix group of another season whose affixes would otherwise satisfy the requested string,
        // to prove the season_id guard - not a lack of matching affixes - is what stops the wrong affix group from
        // being returned.
        $affixGroupsOfADifferentSeason = $this->getAffixGroupsWithTheSameAffixes(
            Season::SEASON_DF_S4,
            'Fortified, Entangling, Bolstering',
        );
        $this->assertGreaterThan(0, $affixGroupsOfADifferentSeason->count());
        $currentAffixGroupOfADifferentSeason = $affixGroupsOfADifferentSeason->first();
        $this->assertInstanceOf(AffixGroup::class, $currentAffixGroupOfADifferentSeason);

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            $log,
            [],
            $this->getSeasonAffixGroupService($currentAffixGroupOfADifferentSeason),
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        // None of Midnight S1's affix groups have Entangling or Bolstering, so without the season_id guard this
        // would incorrectly short-circuit to $currentAffixGroupOfADifferentSeason instead of falling through
        $result = $affixGroupEaseTierService->getAffixGroupByString('Fortified, Entangling, Bolstering', GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringNoMatchingAffixGroup'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenPartialAffixStringOfTheCurrentSeason_returnsAffixGroupHavingThoseAffixes(): void
    {
        // Arrange
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            [],
            $this->getSeasonAffixGroupService(null),
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString("Fortified, Xal'atath's Bargain: Devour", GameServerRegion::getDefaultRegion());

        // Assert
        // Only the affix groups of the Devour weeks have both affixes, and they all have the exact same affixes
        $this->assertInstanceOf(AffixGroup::class, $result);
        $this->assertEqualsCanonicalizing(
            ["Lindormi's Guidance", 'Fortified', 'Tyrannical', "Xal'atath's Bargain: Devour", "Xal'atath's Guile"],
            $result->affixes->pluck('key')->toArray(),
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenTooFewAffixesToTellAffixGroupsApart_returnsNull(): void
    {
        // Arrange
        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_DF_S3),
            $log,
            [],
            $this->getSeasonAffixGroupService(null),
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        // Five affix groups of DF S3 have Tyrannical, all with different other affixes
        $result = $affixGroupEaseTierService->getAffixGroupByString('Tyrannical', GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringAmbiguousAffixes'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenTooFewAffixesToTellAffixGroupsApartAndACurrentAffixGroupThatDoesNotMatch_returnsNull(): void
    {
        // Arrange
        // Unlike getAffixGroupByString_givenTooFewAffixesToTellAffixGroupsApart_returnsNull, this sets a real current
        // affix group (a live season always has one) that does not have the requested affixes, so the current-week
        // fast path is skipped on its own merits and the ambiguity check below it is reached the way it would be in
        // production, not only because getCurrentAffixGroup() was mocked to null.
        $currentAffixGroup = $this->getAffixGroupsWithTheSameAffixes(
            Season::SEASON_DF_S3,
            'Fortified, Incorporeal, Sanguine',
        )->firstOrFail();
        $this->assertInstanceOf(AffixGroup::class, $currentAffixGroup);

        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_DF_S3),
            $log,
            [],
            $this->getSeasonAffixGroupService($currentAffixGroup),
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        // Five affix groups of DF S3 have Tyrannical, all with different other affixes; the current affix group
        // (Fortified, Incorporeal, Sanguine) is not one of them
        $result = $affixGroupEaseTierService->getAffixGroupByString('Tyrannical', GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringAmbiguousAffixes'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenAffixesThatNoSingleAffixGroupHas_returnsNull(): void
    {
        // Arrange
        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            $log,
            [],
            $this->getSeasonAffixGroupService(null),
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString(
            "Xal'atath's Bargain: Devour, Xal'atath's Bargain: Pulsar",
            GameServerRegion::getDefaultRegion(),
        );

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringNoMatchingAffixGroup'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenUnknownAffix_returnsNullAndLogsTheUnknownAffixes(): void
    {
        // Arrange
        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            $log,
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString('Fortified, Breaking', GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringUnknownAffixes'));
        $this->assertSame(['unknownAffixes' => 'Breaking'], $loggedEvents->context('getAffixGroupByStringUnknownAffixes'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    #[DataProvider('emptyAffixStringProvider')]
    public function getAffixGroupByString_givenAffixStringWithoutAnyAffixes_returnsNull(string $affixString): void
    {
        // Arrange
        $log                       = LoggingFixtures::createAffixGroupEaseTierServiceLogging($this);
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(Season::SEASON_MIDNIGHT_S1),
            $log,
        );

        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString($affixString, GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
        $this->assertSame(1, $loggedEvents->count('getAffixGroupByStringNoAffixes'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyAffixStringProvider(): array
    {
        return [
            'Empty string'    => [''],
            'Whitespace only' => ['   '],
            'Separators only' => [', ,'],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function getAffixGroupByString_givenNoCurrentSeason_returnsNull(): void
    {
        // Arrange
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceStub(
            $this,
            $this->getSeasonService(null),
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
        );

        // Act
        $result = $affixGroupEaseTierService->getAffixGroupByString('Fortified, Entangling, Bolstering', GameServerRegion::getDefaultRegion());

        // Assert
        $this->assertNull($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_givenCorrectResponse_storesTheTierOfEveryListedDungeon(): void
    {
        // Arrange
        $affixGroup                = AffixGroup::findOrFail(124);
        $response                  = $this->getJsonData('response');
        $affixGroupEaseTierService = $this->getAffixGroupEaseTierServiceReturningAffixGroups($affixGroup);
        $result                    = null;

        try {
            // Act
            $result = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
            $this->assertSame($affixGroup->id, $result->affix_group_id);
            $this->assertEquals([
                'blackrookhold'                        => 'S',
                'ataldazar'                            => 'A',
                'dawn_of_the_infinite_galakronds_fall' => 'A',
                'waycrestmanor'                        => 'A',
                'darkheartthicket'                     => 'B',
                'throne_of_the_tides'                  => 'C',
                'dawn_of_the_infinite_murozonds_rise'  => 'C',
                'theeverbloom'                         => 'C',
            ], $this->getStoredTiersByDungeonKey($result, $affixGroup));
        } finally {
            $result?->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_givenTheSameTiersForADifferentAffixGroup_createsNewPull(): void
    {
        // Arrange
        $previousAffixGroup             = AffixGroup::findOrFail(124);
        $affixGroup                     = AffixGroup::findOrFail(125);
        $response                       = $this->getJsonData('response');
        $affixGroupEaseTierService      = $this->getAffixGroupEaseTierServiceReturningAffixGroups($previousAffixGroup, $affixGroup);
        $previousAffixGroupEaseTierPull = null;
        $result                         = null;

        try {
            // Act
            $previousAffixGroupEaseTierPull = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            $result                         = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertInstanceOf(AffixGroupEaseTierPull::class, $previousAffixGroupEaseTierPull);
            $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
            $this->assertSame($previousAffixGroupEaseTierPull->tiers_hash, $result->tiers_hash);
            $this->assertSame($affixGroup->id, $result->affix_group_id);
        } finally {
            $previousAffixGroupEaseTierPull?->delete();
            $result?->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('AffixGroupEaseTierService')]
    public function parseTierList_givenDifferentTiersForTheSameAffixGroup_createsNewPull(): void
    {
        // Arrange
        $affixGroup                                                                      = AffixGroup::findOrFail(124);
        $response                                                                        = $this->getJsonData('response');
        $responseDifferentTiers                                                          = $response;
        $responseDifferentTiers['encounterTierList']['tierLists'][0]['tiers'][0]['tier'] = 'F';
        $affixGroupEaseTierService                                                       = $this->getAffixGroupEaseTierServiceReturningAffixGroups($affixGroup, $affixGroup);
        $previousAffixGroupEaseTierPull                                                  = null;
        $result                                                                          = null;

        try {
            // Act
            $previousAffixGroupEaseTierPull = $affixGroupEaseTierService->parseTierList($response, GameServerRegion::getDefaultRegion());
            $result                         = $affixGroupEaseTierService->parseTierList($responseDifferentTiers, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertInstanceOf(AffixGroupEaseTierPull::class, $previousAffixGroupEaseTierPull);
            $this->assertInstanceOf(AffixGroupEaseTierPull::class, $result);
            $this->assertSame($affixGroup->id, $result->affix_group_id);
            $this->assertNotSame($previousAffixGroupEaseTierPull->tiers_hash, $result->tiers_hash);
            $this->assertSame('F', $this->getStoredTiersByDungeonKey($result, $affixGroup)['blackrookhold'] ?? null);
        } finally {
            $previousAffixGroupEaseTierPull?->delete();
            $result?->delete();
        }
    }

    /**
     * @return AffixGroupEaseTierServiceInterface&MockObject Resolves the response's affix string to the given affix
     *                                                       groups, one per call
     * @throws Exception
     */
    private function getAffixGroupEaseTierServiceReturningAffixGroups(
        AffixGroup ...$affixGroups,
    ): MockObject&AffixGroupEaseTierServiceInterface {
        $affixGroupEaseTierService = ServiceFixtures::getAffixGroupEaseTierServiceMock(
            $this,
            null,
            LoggingFixtures::createAffixGroupEaseTierServiceLogging($this),
            ['getAffixGroupByString'],
        );

        $affixGroupEaseTierService->expects($this->exactly(count($affixGroups)))
            ->method('getAffixGroupByString')
            ->willReturnOnConsecutiveCalls(...array_values($affixGroups));

        return $affixGroupEaseTierService;
    }

    /**
     * @return array<string, string> The tiers the pull stored for the affix group, keyed by dungeon key
     */
    private function getStoredTiersByDungeonKey(AffixGroupEaseTierPull $affixGroupEaseTierPull, AffixGroup $affixGroup): array
    {
        $affixGroupEaseTiers = AffixGroupEaseTier::query()
            ->where('affix_group_ease_tier_pull_id', $affixGroupEaseTierPull->id)
            ->where('affix_group_id', $affixGroup->id)
            ->get();

        $dungeonKeys = Dungeon::query()->whereIn('id', $affixGroupEaseTiers->pluck('dungeon_id'))->pluck('key', 'id');

        return $affixGroupEaseTiers
            ->mapWithKeys(static fn(AffixGroupEaseTier $affixGroupEaseTier): array => [
                $dungeonKeys->get($affixGroupEaseTier->dungeon_id) => $affixGroupEaseTier->tier,
            ])
            ->all();
    }

    /**
     * @param  int|null                    $seasonId Which season should act as the current season, DF S4 by default
     * @return SeasonServiceInterface&Stub
     * @throws Exception
     */
    private function getSeasonService(?int $seasonId = Season::SEASON_DF_S4): Stub&SeasonServiceInterface
    {
        // Hard code a season that fits the affix groups for the response, DF S4
        $season        = $seasonId === null ? null : Season::findOrFail($seasonId);
        $seasonService = ServiceFixtures::getSeasonServiceMock(
            $this,
            null,
            ['getCurrentSeason'],
            collect(array_filter([
                $season,
            ])),
        );
        $seasonService->method('getCurrentSeason')
            ->willReturn($season);

        return $seasonService;
    }

    /**
     * @return Collection<int, AffixGroup> All affix groups of the season that have exactly the given affixes
     */
    private function getAffixGroupsWithTheSameAffixes(int $seasonId, string $affixString): Collection
    {
        $affixKeys = collect(explode(', ', $affixString))->sort()->values();

        return Season::findOrFail($seasonId)->affixGroups->filter(
            static fn(AffixGroup $affixGroup): bool => $affixGroup->affixes->pluck('key')->sort()->values()
                ->toArray() === $affixKeys->toArray(),
        );
    }

    /**
     * @param  AffixGroup|null                       $currentAffixGroup Which affix group is active this week
     * @return SeasonAffixGroupServiceInterface&Stub
     * @throws Exception
     */
    private function getSeasonAffixGroupService(
        ?AffixGroup $currentAffixGroup,
    ): Stub&SeasonAffixGroupServiceInterface {
        $seasonAffixGroupService = ServiceFixtures::getSeasonAffixGroupServiceMock(
            $this,
            null,
            ['getCurrentAffixGroup'],
        );
        $seasonAffixGroupService->method('getCurrentAffixGroup')
            ->willReturn($currentAffixGroup);

        return $seasonAffixGroupService;
    }
}
