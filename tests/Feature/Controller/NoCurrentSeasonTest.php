<?php

namespace Tests\Feature\Controller;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Feature\Traits\TravelsToSeasonlessExpansion;
use Tests\TestCases\PublicTestCase;

/**
 * An expansion is released before its first season starts. Pages show the previous season until it does.
 */
#[Group('Controller')]
#[Group('NoCurrentSeason')]
final class NoCurrentSeasonTest extends PublicTestCase
{
    use ProvidesDungeon;
    use TravelsToSeasonlessExpansion;

    #[Test]
    public function create_givenNoCurrentSeason_offersTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason = $this->travelToSeasonlessExpansion();
        $user              = $this->createUser();

        try {
            // Act
            $response = $this->actingAs($user)->get(route('dungeonroute.new'));

            // Assert
            $response->assertOk();
            $response->assertSee(sprintf('<optgroup label="%s">', e($lastStartedSeason->name)), false);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function edit_givenNoCurrentSeason_rendersTheRoute(): void
    {
        // Arrange
        $this->travelToSeasonlessExpansion();
        $user = $this->createUser();

        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, speedrunEnabled: false, dungeonActive: true, requireDefaultFloor: true);
        $dungeonRoute               = DungeonRoute::factory()->create([
            'author_id'          => $user->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
        ]);

        try {
            // Act
            $response = $this->actingAs($user)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertViewIs('dungeonroute.edit');
        } finally {
            $dungeonRoute->delete();
            $user->delete();
        }
    }

    #[Test]
    public function team_givenNoCurrentSeason_offersTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason = $this->travelToSeasonlessExpansion();
        $user              = $this->createUser();
        $team              = Team::create([
            'public_key'   => Team::generateRandomPublicKey(),
            'name'         => sprintf('ZzNoSeason %s', substr(uniqid(), -8)),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
        TeamUser::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => TeamUserRole::Admin]);

        try {
            // Act
            $response = $this->actingAs($user)->get(route('team.edit', ['team' => $team]));

            // Assert
            $response->assertOk();
            $response->assertSee(sprintf('value="season-%d"', $lastStartedSeason->id), false);
        } finally {
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function routes_givenNoCurrentSeason_coversTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason = $this->travelToSeasonlessExpansion();
        $user              = $this->createUser();

        try {
            // Act
            $response = $this->actingAs($user)->get(route('profile.routes'));

            // Assert
            $response->assertOk();
            $html = (string)$response->getContent();
            $this->assertStringContainsString(
                $lastStartedSeason->name_long,
                substr($html, (int)strpos($html, 'id="dungeonroute_coverage_affixgroup_table"'), 500),
            );
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function affixes_givenNoCurrentSeason_marksThisWeekInTheRotationOfTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason = $this->travelToSeasonlessExpansion();

        // Act
        $response = $this->get(route('misc.affixes'));

        // Assert
        $response->assertOk();
        $response->assertSee($lastStartedSeason->name_long);
        $response->assertSee('first_column current_week ', false);
    }

    /**
     * Retail stays on the previous expansion until its seeder is changed, which may well happen before the first
     * season of the new expansion starts.
     */
    #[Test]
    public function discoverCurrentGameVersion_givenRetailOnAnExpansionWithoutASeason_redirectsToTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason   = $this->travelToSeasonlessExpansion();
        $retail              = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $originalExpansionId = $retail->expansion_id;

        try {
            GameVersion::query()->whereKey($retail->id)->update(['expansion_id' => Expansion::ALL[Expansion::EXPANSION_TLT]]);
            $this->app['cache']->flush();

            // Act
            $response = $this->get(route('dungeonroutes.current'));

            // Assert
            $response->assertRedirect(route('dungeonroutes.expansion.season', [
                'expansion' => $lastStartedSeason->expansion,
                'season'    => $lastStartedSeason->index,
            ]));
            $this->get((string)$response->headers->get('Location'))->assertOk();
        } finally {
            GameVersion::query()->whereKey($retail->id)->update(['expansion_id' => $originalExpansionId]);
            $this->app['cache']->flush();
        }
    }

    private function createUser(): User
    {
        $user = User::factory()->create(['legal_agreed' => true]);
        $user->addRole(Role::ROLE_USER);

        return $user;
    }
}
