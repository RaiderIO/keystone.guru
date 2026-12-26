<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\Laratrust\Role;
use App\Models\RouteAttribute;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('AjaxDungeonRouteControllerStore')]
#[Group(Tier::FULL)]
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

    #[Test]
    public function store_givenTheFieldsOfTheSettingsTab_keepsThePullGradientAndTheDifficulty(): void
    {
        // Arrange
        $author = User::factory()->create();
        $author->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        $dungeon      = Dungeon::query()->where('speedrun_enabled', true)->has('dungeonSpeedrunDifficulties')->has('mappingVersions')->firstOrFail();
        $difficulty   = $dungeon->getEnabledSpeedrunDifficulties()[0];
        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'                  => $author->id,
            'dungeon_id'                 => $dungeon->id,
            'mapping_version_id'         => $dungeon->getCurrentMappingVersionOrFail()->id,
            'expires_at'                 => null,
            'team_id'                    => null,
            'pull_gradient'              => '0 #ff0000,100 #00ff00',
            'pull_gradient_apply_always' => true,
            'dungeon_difficulty'         => $difficulty,
        ]);

        try {
            // Act
            $response = $this->actingAs($author)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $dungeonRoute]), [
                'dungeon_route_title'       => 'Saved from the settings',
                'dungeon_route_description' => '',
                'dungeon_route_level'       => '4;9',
                'unlisted'                  => 0,
                'demo'                      => 0,
            ]);

            // Assert
            $response->assertSuccessful();
            $saved = self::freshModel($dungeonRoute);
            $this->assertSame('Saved from the settings', $saved->title);
            $this->assertSame('0 #ff0000,100 #00ff00', $saved->pull_gradient);
            $this->assertTrue((bool)$saved->pull_gradient_apply_always);
            $this->assertEquals($difficulty, $saved->dungeon_difficulty);
        } finally {
            $dungeonRoute->delete();
            $author->syncRoles([]);
            $author->delete();
        }
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[Test]
    #[DataProvider('attributesDataProvider')]
    public function store_givenARouteWithAnAttribute_removesItOnlyWhenAsked(array $fields, int $expectedCount): void
    {
        // Arrange
        $author = User::factory()->create();
        $author->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, challengeMode: true, minEnemies: 1);
        $dungeonRoute               = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
        ]);
        DungeonRouteAttribute::create([
            'dungeon_route_id'   => $dungeonRoute->id,
            'route_attribute_id' => RouteAttribute::query()->firstOrFail()->id,
        ]);

        try {
            // Act
            $response = $this->actingAs($author)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $dungeonRoute]), $fields);

            // Assert
            $response->assertSuccessful();
            $this->assertSame('Saved from the settings', self::freshModel($dungeonRoute)->title);
            $this->assertSame($expectedCount, $dungeonRoute->routeAttributesRaw()->count());
        } finally {
            $dungeonRoute->routeAttributesRaw()->delete();
            $dungeonRoute->delete();
            $author->syncRoles([]);
            $author->delete();
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: int}>
     */
    public static function attributesDataProvider(): array
    {
        return [
            'none chosen' => [['dungeon_route_title' => 'Saved from the settings', 'attributes' => ['0']], 0],
            'left out'    => [['dungeon_route_title' => 'Saved from the settings'], 1],
        ];
    }
}
