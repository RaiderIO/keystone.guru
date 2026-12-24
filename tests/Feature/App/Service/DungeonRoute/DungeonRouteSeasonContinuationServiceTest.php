<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeonInSeveralSeasons;
use Tests\Tier\Tier;

#[Group('DungeonRouteSeasonContinuationService')]
final class DungeonRouteSeasonContinuationServiceTest extends DungeonRouteSaveServiceTestCase
{
    use ProvidesDungeonInSeveralSeasons;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenRouteInOlderSeason_returnsCopyInNewestSeason(): void
    {
        // Arrange
        [$dungeon, $olderSeason, $newestSeason] = $this->findDungeonInSeveralSeasons();
        $source                                 = $this->createDungeonRouteInSeason($dungeon, $olderSeason);
        $continuation                           = null;

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame($newestSeason->id, $continuation->season_id);
            $this->assertSame($source->public_key, $continuation->clone_of);
            $this->assertSame($source->title, $continuation->title);
            $this->assertSame(PublishedState::ALL[PublishedState::UNPUBLISHED], $continuation->published_state_id);
            $this->assertSame($olderSeason->id, self::freshModel($source)->season_id);
        } finally {
            $continuation?->delete();
            $source->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenANonOwnerWhileAnotherUserIsAuthenticated_attributesTheCopyToThePassedUser(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $owner                   = $this->createUser();
        $authenticated           = $this->createUser();
        $user                    = $this->createUser();
        $source                  = $this->createDungeonRouteInSeason($dungeon, $olderSeason, ['author_id' => $owner->id]);
        $continuation            = null;
        Auth::login($authenticated);

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, $user, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame($user->id, self::freshModel($continuation)->author_id);
            $this->assertSame($owner->id, self::freshModel($source)->author_id);
        } finally {
            // Logging out after the delete would save the user's remember token, inserting the row again
            Auth::logout();
            $continuation?->delete();
            $source->delete();
            $user->delete();
            $authenticated->delete();
            $owner->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenACollaboratorWhileAPlainMemberIsAuthenticated_putsTheCopyOnThatTeam(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $user                    = $this->createUser();
        $authenticated           = $this->createUser();
        $team                    = $this->createTeamWith($user, TeamUserRole::Collaborator);
        $team->addMember($authenticated, TeamUserRole::Member);
        $source       = $this->createDungeonRouteInSeason($dungeon, $olderSeason, ['team_id' => $team->id]);
        $continuation = null;
        Auth::login($authenticated);

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, $user, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame($team->id, self::freshModel($continuation)->team_id);
        } finally {
            // Logging out after the delete would save the user's remember token, inserting the row again
            Auth::logout();
            $continuation?->delete();
            $source->delete();
            $team->delete();
            $authenticated->delete();
            $user->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenACollaboratorContinuingATeamRoute_putsTheCopyOnThatTeam(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $user                    = $this->createUser();
        $team                    = $this->createTeamWith($user, TeamUserRole::Collaborator);
        $source                  = $this->createDungeonRouteInSeason($dungeon, $olderSeason, ['team_id' => $team->id]);
        $continuation            = null;

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, $user, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame($team->id, self::freshModel($continuation)->team_id);
        } finally {
            $continuation?->delete();
            $source->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenAPlainMemberContinuingATeamRoute_leavesTheCopyOffThatTeam(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $user                    = $this->createUser();
        $team                    = $this->createTeamWith($user, TeamUserRole::Member);
        $source                  = $this->createDungeonRouteInSeason($dungeon, $olderSeason, ['team_id' => $team->id]);
        $continuation            = null;

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, $user, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertNotNull($continuation->fresh());
            $this->assertNull($continuation->fresh()->team_id);
        } finally {
            $continuation?->delete();
            $source->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenAffixGroupOfOlderSeason_keepsOnlyAffixGroupsOfNewestSeason(): void
    {
        // Arrange
        [$dungeon, $olderSeason, $newestSeason] = $this->findDungeonInSeveralSeasons();
        $source                                 = $this->createDungeonRouteInSeason($dungeon, $olderSeason);
        $continuation                           = null;

        /** @var AffixGroup $olderAffixGroup */
        $olderAffixGroup = $olderSeason->affixGroups()->firstOrFail();
        DungeonRouteAffixGroup::create(['dungeon_route_id' => $source->id, 'affix_group_id' => $olderAffixGroup->id]);

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());

            // Assert
            $continuationAffixGroups = $continuation->affixes()->get();
            $this->assertNotEmpty($continuationAffixGroups, 'The continuation must get an affix group of the newest season');
            $this->assertNotContains($olderAffixGroup->id, $continuationAffixGroups->pluck('id'));
            foreach ($continuationAffixGroups as $affixGroup) {
                $this->assertSame($newestSeason->id, $affixGroup->season_id);
            }

            $this->assertContains($olderAffixGroup->id, $source->affixes()->pluck('affix_groups.id'));
        } finally {
            $continuation?->delete();
            $source->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenRouteOnOlderMappingVersion_movesOnlyTheCopyToTheLatestMappingVersion(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $existingMappingVersion  = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($existingMappingVersion);
        $source              = $this->createDungeonRouteInSeason($dungeon, $olderSeason);
        $newerMappingVersion = $this->createNewerMappingVersion($dungeon, $existingMappingVersion);
        $continuation        = null;

        try {
            // Act
            $continuation = $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame($newerMappingVersion->id, $continuation->mapping_version_id);
            $this->assertSame($existingMappingVersion->id, self::freshModel($source)->mapping_version_id);
        } finally {
            $continuation?->delete();
            $source->delete();
            $newerMappingVersion->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenRouteInNewestSeason_throwsSeasonContinuationException(): void
    {
        // Arrange
        [$dungeon, , $newestSeason] = $this->findDungeonInSeveralSeasons();
        $source                     = $this->createDungeonRouteInSeason($dungeon, $newestSeason);

        try {
            // Assert
            $this->expectException(SeasonContinuationException::class);

            // Act
            $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());
        } finally {
            $this->assertSame(0, DungeonRoute::query()->where('clone_of', $source->public_key)->count());
            $source->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function continueInNewerSeason_givenRouteAlreadyContinued_throwsSeasonContinuationException(): void
    {
        // Arrange
        [$dungeon, $olderSeason] = $this->findDungeonInSeveralSeasons();
        $source                  = $this->createDungeonRouteInSeason($dungeon, $olderSeason);
        $continuation            = $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());

        try {
            // Assert
            $this->expectException(SeasonContinuationException::class);

            // Act
            $this->service()->continueInNewerSeason($source, User::findOrFail(1), GameServerRegion::getDefaultRegion());
        } finally {
            $this->assertSame(1, DungeonRoute::query()->where('clone_of', $source->public_key)->count());
            $continuation->delete();
            $source->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function getContinuationSeasons_givenRoutesInOlderNewestAndNoSeason_returnsOnlyTheOlderSeasonRoute(): void
    {
        // Arrange
        [$dungeon, $olderSeason, $newestSeason] = $this->findDungeonInSeveralSeasons();
        $olderRoute                             = $this->createDungeonRouteInSeason($dungeon, $olderSeason);
        $newestRoute                            = $this->createDungeonRouteInSeason($dungeon, $newestSeason);
        $seasonlessRoute                        = $this->createDungeonRouteInSeason($dungeon, null);

        try {
            // Act
            $result = $this->service()->getContinuationSeasons(collect([$olderRoute, $newestRoute, $seasonlessRoute]));

            // Assert
            $this->assertSame([$olderRoute->id], $result->keys()->all());
            $this->assertNotNull($result->get($olderRoute->id));
            $this->assertSame($newestSeason->id, $result->get($olderRoute->id)->id);
        } finally {
            $olderRoute->delete();
            $newestRoute->delete();
            $seasonlessRoute->delete();
        }
    }

    #[Test]
    public function getContinuationSeasons_givenNoRoutes_returnsEmptyCollection(): void
    {
        // Act
        $result = $this->service()->getContinuationSeasons(collect());

        // Assert
        $this->assertTrue($result->isEmpty());
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    private function createTeamWith(User $user, TeamUserRole $role): Team
    {
        $team = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('Season continuation test %s', uniqid()),
            'description'  => 'Created by DungeonRouteSeasonContinuationServiceTest',
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
        ]);

        $team->addMember($user, $role);

        return $team;
    }

    private function service(): DungeonRouteSeasonContinuationServiceInterface
    {
        return app(DungeonRouteSeasonContinuationServiceInterface::class);
    }
}
