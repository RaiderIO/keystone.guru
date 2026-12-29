<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * /ajax/routes with team_public_key and available=1: the routes the route picker's 'mine_without_team'
 * source scope lists - the caller's own routes that are in no team yet.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('Team')]
final class AjaxDungeonRouteControllerListAvailableForTeamTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    private Team $team;

    private User $moderator;

    private User $member;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = $this->createTeam();

        $this->moderator = User::factory()->create();
        $this->moderator->addRole(Role::ROLE_USER);

        $this->member = User::factory()->create();
        $this->member->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $this->moderator->id, 'role' => TeamUserRole::Moderator]);
        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $this->member->id, 'role' => TeamUserRole::Member]);

        $this->actingAs($this->moderator);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->team->delete();
            $this->member->delete();
            $this->moderator->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function get_givenAModerator_returnsOnlyTheirOwnRoutesThatAreInNoTeam(): void
    {
        // Arrange
        $moderatorRoute = $this->createRoute($this->moderator, [
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]);
        $memberRoute         = $this->createRoute($this->member);
        $memberWithLinkRoute = $this->createRoute($this->member, [
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]);

        try {
            // Act
            $response = $this->get($this->availableForTeamQuery());

            // Assert
            $response->assertOk();
            $this->assertSame([$moderatorRoute->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $moderatorRoute->delete();
            $memberRoute->delete();
            $memberWithLinkRoute->delete();
        }
    }

    #[Test]
    public function get_givenAPlainMember_returnsOnlyTheirOwnRoutesThatAreInNoTeam(): void
    {
        // Arrange
        $memberRoute        = $this->createRoute($this->member);
        $moderatorRoute     = $this->createRoute($this->moderator);
        $moderatorLinkRoute = $this->createRoute($this->moderator, [
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]);
        $this->actingAs($this->member);

        try {
            // Act
            $response = $this->get($this->availableForTeamQuery());

            // Assert
            $response->assertOk();
            $this->assertSame([$memberRoute->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $memberRoute->delete();
            $moderatorRoute->delete();
            $moderatorLinkRoute->delete();
        }
    }

    #[Test]
    public function get_givenOwnRoutesThatAreNotAddable_leavesThemOut(): void
    {
        // Arrange
        $otherTeam = $this->createTeam();

        $addable     = $this->createRoute($this->moderator);
        $onThisTeam  = $this->createRoute($this->moderator, ['team_id' => $this->team->id]);
        $onOtherTeam = $this->createRoute($this->moderator, ['team_id' => $otherTeam->id]);
        $draft       = $this->createRoute($this->moderator, [
            'published_state_id'          => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'upgrade_of_dungeon_route_id' => $onOtherTeam->id,
        ]);

        try {
            // Act
            $response = $this->get($this->availableForTeamQuery());

            // Assert
            $response->assertOk();
            $this->assertSame([$addable->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $addable->delete();
            $onThisTeam->delete();
            $onOtherTeam->delete();
            $draft->delete();
            $otherTeam->delete();
        }
    }

    #[Test]
    public function get_givenAnUnpublishedOwnRoute_listsItAsUnpublished(): void
    {
        // Arrange
        $ownRoute = $this->createRoute($this->moderator, [
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $memberRoute = $this->createRoute($this->member, [
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);

        try {
            // Act
            $response = $this->get($this->availableForTeamQuery());

            // Assert
            $response->assertOk();
            $this->assertSame([$ownRoute->public_key], array_column($response->json('data'), 'public_key'));
            $response->assertJsonPath('data.0.published', PublishedState::UNPUBLISHED);
        } finally {
            $ownRoute->delete();
            $memberRoute->delete();
        }
    }

    #[Test]
    public function get_givenTheTeamsOwnRoutes_leavesUnpublishedOnesOut(): void
    {
        // Arrange
        $published   = $this->createRoute($this->moderator, ['team_id' => $this->team->id]);
        $unpublished = $this->createRoute($this->moderator, [
            'team_id'            => $this->team->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);

        try {
            // Act
            $response = $this->get($this->teamRoutesQuery(available: false));

            // Assert
            $response->assertOk();
            $this->assertSame([$published->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $published->delete();
            $unpublished->delete();
        }
    }

    #[Test]
    public function get_givenFiltersThatLeaveARouteOut_returnsHowManyRoutesTheTeamHas(): void
    {
        // Arrange
        $matching = $this->createRoute($this->moderator, ['team_id' => $this->team->id]);
        $filtered = $this->createRoute($this->member, ['team_id' => $this->team->id]);

        try {
            // Act
            $response = $this->get(sprintf('%s&user_id=%d', $this->teamRoutesQuery(available: false), $this->moderator->id));

            // Assert
            $response->assertOk();
            $this->assertSame([$matching->public_key], array_column($response->json('data'), 'public_key'));
            $response->assertJsonPath('teamRouteCount', 2);
        } finally {
            $matching->delete();
            $filtered->delete();
        }
    }

    #[Test]
    public function get_givenANonMember_returnsForbidden(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);
        $this->actingAs($outsider);

        try {
            // Act
            $response = $this->get($this->availableForTeamQuery());

            // Assert
            $response->assertForbidden();
        } finally {
            $outsider->delete();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(User $author, array $attributes = []): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, dungeonActive: true);

        return DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            // A sandbox route never shows up in a route table
            'expires_at' => null,
        ], $attributes));
    }

    private function createTeam(): Team
    {
        return Team::create([
            'name'         => sprintf('Available for team test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxDungeonRouteControllerListAvailableForTeamTest',
            'icon_file_id' => -1,
        ]);
    }

    private function availableForTeamQuery(): string
    {
        return $this->teamRoutesQuery(available: true);
    }

    private function teamRoutesQuery(bool $available): string
    {
        return sprintf('/ajax/routes?%s', http_build_query([
            'draw'    => 1,
            'start'   => 0,
            'length'  => 25,
            'columns' => [
                [
                    'data'       => 'title',
                    'name'       => 'title',
                    'searchable' => 'true',
                    'orderable'  => 'true',
                    'search'     => ['value' => '', 'regex' => 'false'],
                ],
            ],
            'order'           => [['column' => 0, 'dir' => 'asc']],
            'search'          => ['value' => '', 'regex' => 'false'],
            'team_public_key' => $this->team->public_key,
            'available'       => (int)$available,
        ]));
    }
}
