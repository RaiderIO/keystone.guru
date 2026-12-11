<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('AjaxDungeonRouteControllerStore')]
final class AjaxDungeonRouteControllerStoreTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->defaultHeaders = [
            'X-Requested-With' => 'XMLHttpRequest',
        ];
    }

    #[Test]
    public function store_givenTheAuthorMovingTheirRouteToATeamTheyCollaborateOn_assignsTheTeam(): void
    {
        // Arrange
        $author = User::factory()->create();
        $author->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        $team = Team::create([
            'name'         => sprintf('Ajax route store test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxDungeonRouteControllerStoreTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
        $team->addMember($author, TeamUserRole::Collaborator);

        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, challengeMode: true, minEnemies: 1);
        $dungeonRoute               = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'team_id'            => null,
        ]);

        try {
            // Act
            $response = $this->actingAs($author)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $dungeonRoute]), [
                'team_id' => $team->id,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame($team->id, self::freshModel($dungeonRoute)->team_id);
            $this->assertSame($author->id, self::freshModel($dungeonRoute)->author_id);
        } finally {
            $dungeonRoute->delete();
            TeamUser::query()->where('team_id', $team->id)->delete();
            $team->delete();
            $author->syncRoles([]);
            $author->delete();
        }
    }
}
