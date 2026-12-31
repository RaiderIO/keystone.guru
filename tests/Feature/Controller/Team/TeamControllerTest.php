<?php

namespace Tests\Feature\Controller\Team;

use App\Http\Requests\Team\TeamAddRoutesFormRequest;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Team')]
final class TeamControllerTest extends PublicTestCase
{
    private Team $team;

    private TeamUser $teamUser;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => 'Test Team',
            'description' => '',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);

        $this->teamUser = TeamUser::create([
            'team_id' => $this->team->id,
            'user_id' => 1,
            'role'    => TeamUserRole::Admin,
        ]);

        $this->actingAs(User::findOrFail(1));
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->teamUser->delete();
            $this->team->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function update_givenADescriptionLongerThanItsColumn_returnsAnErrorAndKeepsTheDescription(): void
    {
        // Arrange
        $description = str_repeat('a', 256);

        // Act
        $response = $this->patch(route('team.update', $this->team), [
            'name'        => $this->team->name,
            'description' => $description,
        ]);

        // Assert
        $response->assertRedirect($this->settingsUrl());
        $response->assertSessionHasErrors(['description']);
        $this->assertSame('', self::freshModel($this->team)->description);
    }

    #[Test]
    public function update_givenATeamMemberWithoutModeratorRole_returnsForbiddenAndKeepsTheTeam(): void
    {
        $member   = null;
        $teamUser = null;

        try {
            // Arrange
            $member = User::factory()->create();
            $member->addRole(Role::ROLE_USER);
            $member->legal_agreed = true;
            $member->save();
            $teamUser   = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $member->id, 'role' => TeamUserRole::Member]);
            $inviteCode = $this->team->invite_code;
            $this->actingAs($member);

            // Act
            $response = $this->patch(route('team.update', $this->team), [
                'name'        => $this->team->name,
                'description' => 'Changed by a member',
            ]);

            // Assert
            $response->assertForbidden();
            $team = $this->team->fresh();
            self::assertNotNull($team);
            $this->assertSame('', $team->description);
            $this->assertSame($inviteCode, $team->invite_code);
        } finally {
            $teamUser?->delete();
            $member?->delete();
        }
    }

    #[Test]
    public function update_givenATeamModeratorWhoIsNoSiteAdmin_changesTheDescription(): void
    {
        $moderator = null;
        $teamUser  = null;

        try {
            // Arrange
            $moderator = User::factory()->create();
            $moderator->addRole(Role::ROLE_USER);
            $moderator->legal_agreed = true;
            $moderator->save();
            $teamUser = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $moderator->id, 'role' => TeamUserRole::Moderator]);
            $this->actingAs($moderator);

            // Act
            $response = $this->patch(route('team.update', $this->team), [
                'name'        => $this->team->name,
                'description' => 'Changed by a moderator',
            ]);

            // Assert
            $response->assertRedirect($this->settingsUrl());
            $this->assertSame('Changed by a moderator', self::freshModel($this->team)->description);
        } finally {
            $teamUser?->delete();
            $moderator?->delete();
        }
    }

    #[Test]
    public function update_givenNoLogo_keepsTheInviteCodeAndTheLogo(): void
    {
        // Arrange
        $iconFileId = 987654321;
        Team::query()->whereKey($this->team->id)->update(['icon_file_id' => $iconFileId]);
        $inviteCode = $this->team->invite_code;

        // Act
        $response = $this->patch(route('team.update', $this->team), [
            'name'        => $this->team->name,
            'description' => 'New description',
        ]);

        // Assert
        $response->assertRedirect($this->settingsUrl());
        $response->assertSessionHas('status', __('controller.team.flash.team_updated'));
        $team = $this->team->fresh();
        self::assertNotNull($team);
        $this->assertSame('New description', $team->description);
        $this->assertSame($inviteCode, $team->invite_code);
        $this->assertSame($iconFileId, $team->icon_file_id);
    }

    #[Test]
    public function savenew_givenValidDetails_createsTheTeamWithAnInviteCodeAndNoLogo(): void
    {
        $name = sprintf('t-%s', Str::random(20));
        $team = null;

        try {
            // Act
            $response = $this->post(route('team.savenew'), [
                'name'        => $name,
                'description' => 'A new team',
            ]);

            // Assert
            $team = Team::query()->where('name', $name)->first();
            $this->assertNotNull($team);
            $response->assertRedirect(route('team.edit', $team));
            $this->assertSame(12, strlen((string)$team->invite_code));
            $this->assertSame(-1, $team->icon_file_id);
        } finally {
            if ($team !== null) {
                TeamUser::where('team_id', $team->id)->delete();
                $team->delete();
            }
        }
    }

    #[Test]
    public function getRouteKey_givenTeam_returnsPublicKeySlugFormat(): void
    {
        // Act
        $routeKey = $this->team->getRouteKey();

        // Assert
        $this->assertSame(
            sprintf('%s-%s', $this->team->public_key, Str::slug($this->team->name)),
            $routeKey,
        );
    }

    #[Test]
    public function resolveRouteBinding_givenPublicKeySlugValue_resolvesTeam(): void
    {
        // Act
        $resolved = new Team()->resolveRouteBinding($this->team->getRouteKey());

        // Assert
        $this->assertNotNull($resolved);
        $this->assertSame($this->team->id, $resolved->id);
    }

    #[Test]
    public function resolveRouteBinding_givenPublicKeyOnly_resolvesTeam(): void
    {
        // Act
        $resolved = new Team()->resolveRouteBinding($this->team->public_key);

        // Assert
        $this->assertNotNull($resolved);
        $this->assertSame($this->team->id, $resolved->id);
    }

    #[Test]
    public function edit_givenCorrectSlugUrl_returnsOk(): void
    {
        // Act
        $response = $this->get(route('team.edit', $this->team));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function edit_givenPublicKeyOnlyUrl_redirectsToCanonicalUrl(): void
    {
        // Act
        $response = $this->get(sprintf('/team/%s', $this->team->public_key));

        // Assert
        $response->assertRedirect(route('team.edit', $this->team));
        $response->assertStatus(301);
    }

    #[Test]
    public function edit_givenWrongSlug_redirectsToCanonicalUrl(): void
    {
        // Act
        $response = $this->get(sprintf('/team/%s-wrong-slug', $this->team->public_key));

        // Assert
        $response->assertRedirect(route('team.edit', $this->team));
        $response->assertStatus(301);
    }

    #[Test]
    public function edit_givenATeamModerator_rendersTheRoutePickerForThisTeam(): void
    {
        // Arrange - setUp() made user 1 the team's admin

        // Act
        $response = $this->get(route('team.edit', $this->team));

        // Assert
        $response->assertOk();
        $response->assertSee('id="team_edit_route_picker"', false);
        $response->assertSee(json_encode(route('ajax.team.route.create.bulk', ['team' => $this->team->public_key]), JSON_THROW_ON_ERROR), false);
        $response->assertSee(sprintf('"max":%d', TeamAddRoutesFormRequest::MAX_ROUTES_PER_REQUEST), false);
        $response->assertDontSee('id="view_existing_routes"', false);
    }

    #[Test]
    public function edit_givenATeamModeratorWhoIsNoSiteAdmin_rendersTheRoutePickerForThisTeam(): void
    {
        // Arrange - user 1 is a site admin, which renders the picker whatever their team role
        $moderator = null;
        $teamUser  = null;

        try {
            $moderator = User::factory()->create();
            $moderator->addRole(Role::ROLE_USER);
            $moderator->legal_agreed = true;
            $moderator->save();
            $teamUser = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $moderator->id, 'role' => TeamUserRole::Moderator]);
            $this->actingAs($moderator);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertSee('id="team_edit_route_picker"', false);
        } finally {
            $teamUser?->delete();
            $moderator?->delete();
        }
    }

    #[Test]
    public function edit_givenUserOutsideTheTeam_returnsForbidden(): void
    {
        // Arrange
        $outsider = null;

        try {
            $outsider = User::factory()->create();
            $outsider->addRole(Role::ROLE_USER);
            $outsider->legal_agreed = true;
            $outsider->save();
            $this->actingAs($outsider);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertForbidden();
        } finally {
            $outsider?->delete();
        }
    }

    #[Test]
    public function edit_givenUserOutsideTheTeamAndPublicKeyOnlyUrl_returnsForbiddenWithoutRedirect(): void
    {
        // Arrange
        $outsider = null;

        try {
            $outsider = User::factory()->create();
            $outsider->addRole(Role::ROLE_USER);
            $outsider->legal_agreed = true;
            $outsider->save();
            $this->actingAs($outsider);

            // Act
            $response = $this->get(sprintf('/team/%s', $this->team->public_key));

            // Assert
            $response->assertForbidden();
            $this->assertNull($response->headers->get('Location'));
        } finally {
            $outsider?->delete();
        }
    }

    #[Test]
    public function edit_givenATeamMemberWithoutModeratorRole_rendersNoRoutePicker(): void
    {
        // Arrange
        $member   = null;
        $teamUser = null;

        try {
            $member = User::factory()->create();
            $member->addRole(Role::ROLE_USER);
            $member->legal_agreed = true;
            $member->save();
            $teamUser = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $member->id, 'role' => TeamUserRole::Member]);
            $this->actingAs($member);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertDontSee('id="team_edit_route_picker"', false);
        } finally {
            $teamUser?->delete();
            $member?->delete();
        }
    }

    #[Test]
    public function edit_givenATeamCollaborator_rendersTheRoutePickerForThisTeam(): void
    {
        // Arrange
        $collaborator = null;
        $teamUser     = null;

        try {
            $collaborator = User::factory()->create();
            $collaborator->addRole(Role::ROLE_USER);
            $collaborator->legal_agreed = true;
            $collaborator->save();
            $teamUser = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $collaborator->id, 'role' => TeamUserRole::Collaborator]);
            $this->actingAs($collaborator);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertSee('id="team_edit_route_picker"', false);
            $response->assertSee('id="add_route_btn"', false);
        } finally {
            $teamUser?->delete();
            $collaborator?->delete();
        }
    }

    #[Test]
    public function edit_givenATeamCollaborator_waitsOnlyForTheInlineCodeRenderedForThem(): void
    {
        // Arrange
        $collaborator = null;
        $teamUser     = null;

        try {
            $collaborator = User::factory()->create();
            $collaborator->addRole(Role::ROLE_USER);
            $collaborator->legal_agreed = true;
            $collaborator->save();
            $teamUser = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $collaborator->id, 'role' => TeamUserRole::Collaborator]);
            $this->actingAs($collaborator);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert - the route publishing table is a moderator's; waiting on it would never activate the page
            $response->assertOk();
            $response->assertSee('"dependenciesById":["team_edit_overview","team_edit_run_sheet","team_edit_routes_table","team_edit_route_picker"]', false);
            $response->assertSee('"userCanRemoveOwnRoute":true', false);
        } finally {
            $teamUser?->delete();
            $collaborator?->delete();
        }
    }

    /**
     * @param list<string> $expectedTabs
     */
    #[Test]
    #[DataProvider('tabsProvider')]
    public function edit_givenATeamRole_rendersTheTabsAndHeaderActionsOfThatRole(
        TeamUserRole $role,
        array        $expectedTabs,
        bool         $canAddRoutes,
        bool         $invitesFromTheHeader,
    ): void {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create();
            $user->addRole(Role::ROLE_USER);
            $user->legal_agreed = true;
            $user->save();
            TeamUser::create(['team_id' => $this->team->id, 'user_id' => $user->id, 'role' => $role]);
            $this->actingAs($user);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertSee('"userCanRemoveOwnRoute":true', false);
            $document = HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
            $tabs     = array_map(
                static fn(Element $tab): ?string => $tab->getAttribute('href'),
                iterator_to_array($document->querySelectorAll('#team_tabs [role="tab"]')),
            );
            $panes = array_map(
                static fn(Element $pane): string => sprintf('#%s', $pane->id),
                iterator_to_array($document->querySelectorAll('.tab-pane[role="tabpanel"]')),
            );
            $this->assertSame($expectedTabs, $tabs);
            $this->assertSame($expectedTabs, array_values(array_intersect($panes, ['#overview', '#routes', '#members', '#settings'])));
            $this->assertSame($canAddRoutes, $document->querySelector('.team_header #add_route_btn') !== null);
            $this->assertSame($invitesFromTheHeader, $document->querySelector('.team_header [data-bs-target="#team_invite_modal"]') !== null);
            $this->assertSame(!$invitesFromTheHeader, $document->querySelector('#members [data-bs-target="#team_invite_modal"]') !== null);
            $this->assertSame(
                route('team.invite', ['invitecode' => $this->team->invite_code]),
                $document->querySelector('#team_invite_modal #team_members_invite_link')?->getAttribute('value'),
            );
            $this->assertSame($invitesFromTheHeader, $document->querySelector('#team_invite_modal #team_invite_link_refresh') !== null);
        } finally {
            if ($user !== null) {
                TeamUser::where('user_id', $user->id)->delete();
                $user->delete();
            }
        }
    }

    /**
     * @return array<string, array{TeamUserRole, list<string>, bool, bool}>
     */
    public static function tabsProvider(): array
    {
        $everybody = ['#overview', '#routes', '#members'];

        return [
            'admin'        => [TeamUserRole::Admin, [...$everybody, '#settings'], true, true],
            'moderator'    => [TeamUserRole::Moderator, [...$everybody, '#settings'], true, true],
            'collaborator' => [TeamUserRole::Collaborator, $everybody, true, false],
            'member'       => [TeamUserRole::Member, $everybody, false, false],
        ];
    }

    #[Test]
    #[TestWith(['details'])]
    #[TestWith(['team_tags'])]
    #[TestWith(['teamtags'])]
    #[TestWith(['route_publishing'])]
    #[TestWith(['routepublishing'])]
    public function edit_givenTheAnchorOfAFormerTab_keepsItInsideTheSettingsTab(string $anchor): void
    {
        // Arrange - setUp() made user 1 the team's admin

        // Act
        $response = $this->get(route('team.edit', $this->team));

        // Assert
        $response->assertOk();
        $document = HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
        $this->assertSame('settings', $document->getElementById($anchor)?->closest('.tab-pane')?->id);
    }

    #[Test]
    public function delete_givenTeamWithAnotherMember_deletesTheTeamAndRedirectsToTheTeamList(): void
    {
        // A second member matters: loading two or more members arms lazy-loading prevention on each
        // of them, so the deleting hook must eager-load their ad-free giveaways
        $member = null;

        try {
            // Arrange
            $member = User::factory()->create();
            $member->addRole(Role::ROLE_USER);
            TeamUser::create(['team_id' => $this->team->id, 'user_id' => $member->id, 'role' => TeamUserRole::Member]);

            // Act
            $response = $this->delete(route('team.delete', $this->team));

            // Assert
            $response->assertRedirect(route('team.list'));
            $this->assertDatabaseMissing('teams', ['id' => $this->team->id]);
            $this->assertDatabaseMissing('team_users', ['team_id' => $this->team->id]);
        } finally {
            if ($member !== null) {
                TeamUser::where('user_id', $member->id)->delete();
                $member->delete();
            }
        }
    }

    #[Test]
    public function edit_givenASiteAdminOutsideTheTeam_rendersTheTeamWithTheTeamAdminControls(): void
    {
        // Arrange
        $siteAdmin = null;

        try {
            $siteAdmin = User::factory()->create();
            $siteAdmin->addRole(Role::ROLE_ADMIN);
            $siteAdmin->legal_agreed = true;
            $siteAdmin->save();
            $this->actingAs($siteAdmin);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertSee('id="delete_team"', false);
            $response->assertSee('id="team_invite_link_refresh"', false);
            $response->assertSee('"currentUserRole":"admin"', false);
        } finally {
            $siteAdmin?->delete();
        }
    }

    #[Test]
    public function edit_givenATeamModeratorWhoIsNoSiteAdmin_rendersNoDeleteButton(): void
    {
        // Arrange - positive control for the delete button: the moderator sees the details tab, not the button
        $moderator = null;

        try {
            $moderator = User::factory()->create();
            $moderator->addRole(Role::ROLE_USER);
            $moderator->legal_agreed = true;
            $moderator->save();
            TeamUser::create(['team_id' => $this->team->id, 'user_id' => $moderator->id, 'role' => TeamUserRole::Moderator]);
            $this->actingAs($moderator);

            // Act
            $response = $this->get(route('team.edit', $this->team));

            // Assert
            $response->assertOk();
            $response->assertSee('id="details"', false);
            $response->assertDontSee('id="delete_team"', false);
        } finally {
            if ($moderator !== null) {
                TeamUser::where('user_id', $moderator->id)->delete();
                $moderator->delete();
            }
        }
    }

    #[Test]
    public function delete_givenASiteAdminOutsideTheTeam_deletesTheTeamAndRedirectsToTheTeamList(): void
    {
        // Arrange
        $siteAdmin = null;

        try {
            $siteAdmin = User::factory()->create();
            $siteAdmin->addRole(Role::ROLE_ADMIN);
            $siteAdmin->legal_agreed = true;
            $siteAdmin->save();
            $this->actingAs($siteAdmin);

            // Act
            $response = $this->delete(route('team.delete', $this->team));

            // Assert
            $response->assertRedirect(route('team.list'));
            $this->assertDatabaseMissing('teams', ['id' => $this->team->id]);
        } finally {
            $siteAdmin?->delete();
        }
    }

    #[Test]
    public function inviteaccept_givenUnknownInviteCode_returnsNotFound(): void
    {
        // Act
        $response = $this->post(route('team.invite.accept', ['invitecode' => 'doesnotexist']));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    #[TestWith([TeamUserRole::Admin])]
    #[TestWith([TeamUserRole::Moderator])]
    public function createTag_givenModeratorOrHigher_createsTheTag(TeamUserRole $role): void
    {
        $user    = null;
        $tagName = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange
            $user = $this->createTeamMember($role);

            // Act
            $response = $this->actingAs($user)
                ->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertRedirect($this->settingsUrl());
            $this->assertDatabaseHas('tags', [
                'context_id'      => $this->team->id,
                'context_class'   => Team::class,
                'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM],
                'name'            => $tagName,
            ]);
        } finally {
            Tag::where('name', $tagName)->delete();
            TeamUser::where('team_id', $this->team->id)->where('user_id', $user?->id)->delete();
            $user?->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Collaborator])]
    #[TestWith([TeamUserRole::Member])]
    public function createTag_givenLowerThanModerator_returnsForbiddenAndCreatesNothing(TeamUserRole $role): void
    {
        $user    = null;
        $tagName = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange
            $user = $this->createTeamMember($role);

            // Act
            $response = $this->actingAs($user)
                ->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $tagName]);
        } finally {
            Tag::where('name', $tagName)->delete();
            TeamUser::where('team_id', $this->team->id)->where('user_id', $user?->id)->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function createTag_givenSiteAdminOutsideTheTeam_createsTheTag(): void
    {
        $tagName = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange - setUp() logs in as the seeded site admin
            $this->teamUser->delete();

            // Act
            $response = $this->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertRedirect();
            $this->assertDatabaseHas('tags', ['context_id' => $this->team->id, 'context_class' => Team::class, 'name' => $tagName]);
        } finally {
            Tag::where('name', $tagName)->delete();
        }
    }

    #[Test]
    public function createTag_givenExistingName_returnsAnErrorAndCreatesNoDuplicate(): void
    {
        $tagName = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange
            $this->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Act
            $response = $this->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertRedirect($this->settingsUrl());
            $response->assertSessionHasErrors(['tag_name_new' => __('controller.team.flash.tag_already_exists')]);
            $this->assertSame(1, Tag::query()
                ->where('context_id', $this->team->id)
                ->where('context_class', Team::class)
                ->where('name', $tagName)
                ->count());
        } finally {
            Tag::where('name', $tagName)->delete();
        }
    }

    #[Test]
    public function createTag_givenNonMember_returnsForbidden(): void
    {
        // The tag manager posts to a team resolved from the URL by its public key. Nothing else in
        // this method looks at who is asking, so without the gate any authenticated user who knows
        // a team's public key can add a tag definition to that team's tag manager.
        $outsider = null;
        $tagName  = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange - the route group is behind 'role:user|admin', so a roleless factory user
            // would be rejected by that middleware and never reach the gate under test
            $outsider = User::factory()->create();
            $outsider->addRole(Role::ROLE_USER);

            // Act
            $response = $this->actingAs($outsider)
                ->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseMissing('tags', ['name' => $tagName]);
        } finally {
            Tag::where('name', $tagName)->delete();
            $outsider?->delete();
        }
    }

    #[Test]
    public function createTag_givenGuest_redirectsToLogin(): void
    {
        $tagName = sprintf('test-team-tag-%s', fake()->uuid());

        try {
            // Arrange - setUp() logs in as user 1, so undo that to actually be a guest
            Auth::logout();

            // Act
            $response = $this->post(route('team.tag.create', $this->team), ['tag_name_new' => $tagName]);

            // Assert
            $response->assertRedirect(route('login'));
            $this->assertDatabaseMissing('tags', ['name' => $tagName]);
        } finally {
            Tag::where('name', $tagName)->delete();
        }
    }

    #[Test]
    public function createTag_givenNoName_returnsToTheSettingsWithAnError(): void
    {
        // Arrange - setUp() made user 1 the team's admin

        // Act
        $response = $this->post(route('team.tag.create', $this->team), ['tag_name_new' => '']);

        // Assert
        $response->assertRedirect($this->settingsUrl());
        $response->assertSessionHasErrors(['tag_name_new']);
    }

    private function createTeamMember(TeamUserRole $role): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);
        $this->team->addMember($user, $role);

        return $user;
    }

    private function settingsUrl(): string
    {
        return sprintf('%s#settings', route('team.edit', $this->team));
    }
}
