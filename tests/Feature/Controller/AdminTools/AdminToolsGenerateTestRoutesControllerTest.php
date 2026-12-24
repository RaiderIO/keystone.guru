<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\SlowTest;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[SlowTest]
#[Group(Tier::FULL)]
final class AdminToolsGenerateTestRoutesControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.type' => 'local']);
        $this->be(User::findOrFail(1));
    }

    #[Test]
    public function index_givenAdmin_returnsOk(): void
    {
        // Arrange

        // Act
        $response = $this->get(route('admin.tools.dungeonroute.generatetestroutes'));

        // Assert
        $response->assertOk();
        $response->assertSee('id="generate_target"', false);
        $response->assertSee(sprintf('max="%d"', TestDungeonRouteGeneratorServiceInterface::MAX_ROUTES_PER_DUNGEON), false);
        $response->assertSee('"generateBatchUrl"', false);
        $response->assertDontSee('"translations"', false);
    }

    #[Test]
    public function index_givenProductionAppType_returnsNotFound(): void
    {
        // Arrange
        config(['app.type' => 'production']);

        // Act
        $response = $this->get(route('admin.tools.dungeonroute.generatetestroutes'));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function toolsList_givenAppType_showsLinkOnlyOutsideProduction(): void
    {
        // Arrange
        $url = route('admin.tools.dungeonroute.generatetestroutes');

        // Act
        $localResponse = $this->get(route('admin.tools'));
        config(['app.type' => 'production']);
        $productionResponse = $this->get(route('admin.tools'));

        // Assert
        $localResponse->assertSee($url);
        $productionResponse->assertOk();
        $productionResponse->assertDontSee($url);
    }

    #[Test]
    public function generateBatch_givenValidRequest_returnsCreatedRoutesOwnedByTheAdmin(): void
    {
        // Arrange
        $dungeon    = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $publicKeys = [];

        try {
            // Act
            $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
                'dungeon_id'      => $dungeon->id,
                'count'           => 2,
                'published_state' => PublishedState::TEAM,
            ]);
            $publicKeys = $response->json('routes.*.public_key') ?? [];

            // Assert
            $response->assertOk();
            $response->assertJsonCount(2, 'routes');
            $response->assertJsonStructure(['processed', 'dungeon', 'routes' => [['public_key', 'title', 'url', 'enemy_forces']], 'enemy_forces_required', 'generated_count']);
            $response->assertJsonPath('processed', 2);
            $dungeonRoutes = DungeonRoute::query()->whereIn('public_key', $publicKeys)->get();
            $this->assertCount(2, $dungeonRoutes);
            foreach ($dungeonRoutes as $dungeonRoute) {
                $this->assertSame(1, $dungeonRoute->author_id);
                $this->assertSame($dungeon->id, $dungeonRoute->dungeon_id);
                $this->assertSame(PublishedState::ALL[PublishedState::TEAM], $dungeonRoute->published_state_id);
            }
        } finally {
            DungeonRoute::query()->whereIn('public_key', $publicKeys)->get()->each->delete();
        }
    }

    #[Test]
    public function generateBatch_givenCountAboveMax_returnsValidationError(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $before  = DungeonRoute::query()->count();

        // Act
        $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
            'dungeon_id'      => $dungeon->id,
            'count'           => TestDungeonRouteGeneratorServiceInterface::MAX_ROUTES_PER_DUNGEON + 1,
            'published_state' => PublishedState::WORLD,
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['count']);
        $this->assertSame($before, DungeonRoute::query()->count());
    }

    #[Test]
    public function generateBatch_givenDungeonWithoutEnemies_returnsUnprocessableWithTheGeneratorMessage(): void
    {
        // Arrange
        $dungeon = $this->createDungeon();
        $before  = DungeonRoute::query()->count();

        // Act
        $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
            'dungeon_id'      => $dungeon->id,
            'count'           => 1,
            'published_state' => PublishedState::WORLD,
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertExactJson([
            'message' => sprintf('Dungeon %s has no enemies on mapping version %d', $dungeon->key, self::currentMappingVersion($dungeon)->id),
        ]);
        $this->assertSame($before, DungeonRoute::query()->count());
    }

    #[Test]
    public function generateBatch_givenAdminOnAnotherGameVersionForDungeonMappedInSeveral_generatesOnThatGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra            = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $admin                 = User::findOrFail(1);
        $originalGameVersionId = $admin->game_version_id;
        $dungeon               = $this->createDungeon();
        $classicMappingVersion = MappingVersion::create([
            'game_version_id'       => $classicEra->id,
            'dungeon_id'            => $dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
        ]);

        try {
            $admin->update(['game_version_id' => $classicEra->id]);
            $this->be($admin);

            // Act
            $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
                'dungeon_id'      => $dungeon->id,
                'count'           => 1,
                'published_state' => PublishedState::WORLD,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertExactJson([
                'message' => sprintf('Dungeon %s has no enemies on mapping version %d', $dungeon->key, $classicMappingVersion->id),
            ]);
        } finally {
            $admin->update(['game_version_id' => $originalGameVersionId]);
        }
    }

    #[Test]
    public function generateBatch_givenProductionAppType_returnsNotFound(): void
    {
        // Arrange
        config(['app.type' => 'production']);
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $before  = DungeonRoute::query()->count();

        // Act
        $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
            'dungeon_id'      => $dungeon->id,
            'count'           => 1,
            'published_state' => PublishedState::WORLD,
        ]);

        // Assert
        $response->assertNotFound();
        $this->assertSame($before, DungeonRoute::query()->count());
    }

    #[Test]
    public function generateBatch_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $user    = null;

        try {
            $user = User::factory()->create();
            $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
            $this->be($user);

            // Act
            $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.generate_batch'), [
                'dungeon_id'      => $dungeon->id,
                'count'           => 1,
                'published_state' => PublishedState::WORLD,
            ]);

            // Assert
            $response->assertForbidden();
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function deleteBatch_givenProductionAppType_returnsNotFoundAndKeepsTheGeneratedRoutes(): void
    {
        // Arrange
        $dungeon       = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $admin         = null;
        $dungeonRoutes = collect();

        try {
            $admin = User::factory()->create();
            $admin->addRole(Role::query()->where('name', Role::ROLE_ADMIN)->firstOrFail());
            $dungeonRoutes = app(TestDungeonRouteGeneratorServiceInterface::class)
                ->generate($dungeon, $admin, 1, PublishedState::ALL[PublishedState::UNPUBLISHED])
                ->pluck('dungeonRoute');
            $this->be($admin);
            config(['app.type' => 'production']);

            // Act
            $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.delete_batch'));

            // Assert
            $response->assertNotFound();
            $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoutes->firstOrFail()->id)->exists());
        } finally {
            DungeonRoute::query()->whereIn('id', $dungeonRoutes->pluck('id'))->get()->each->delete();
            $admin?->delete();
        }
    }

    #[Test]
    public function deleteBatch_givenGeneratedRoutesOfTwoAdmins_deletesOnlyTheCurrentAdminsRoutes(): void
    {
        // Arrange
        $dungeon       = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $service       = app(TestDungeonRouteGeneratorServiceInterface::class);
        $admin         = null;
        $otherAdmin    = null;
        $dungeonRoutes = collect();

        try {
            $admin      = User::factory()->create();
            $otherAdmin = User::factory()->create();
            $admin->addRole(Role::query()->where('name', Role::ROLE_ADMIN)->firstOrFail());
            $otherAdmin->addRole(Role::query()->where('name', Role::ROLE_ADMIN)->firstOrFail());
            $ownRoutes     = $service->generate($dungeon, $admin, 1, PublishedState::ALL[PublishedState::UNPUBLISHED])->pluck('dungeonRoute');
            $otherRoutes   = $service->generate($dungeon, $otherAdmin, 1, PublishedState::ALL[PublishedState::UNPUBLISHED])->pluck('dungeonRoute');
            $dungeonRoutes = $ownRoutes->concat($otherRoutes);
            $this->be($admin);

            // Act
            $response = $this->postJson(route('admin.tools.dungeonroute.generatetestroutes.delete_batch'));

            // Assert
            $response->assertOk();
            $response->assertExactJson(['processed' => 1, 'remaining' => 0]);
            $this->assertFalse(DungeonRoute::query()->whereKey($ownRoutes->firstOrFail()->id)->exists());
            $this->assertTrue(DungeonRoute::query()->whereKey($otherRoutes->firstOrFail()->id)->exists(), 'Another admin\'s generated route must survive');
        } finally {
            DungeonRoute::query()->whereIn('id', $dungeonRoutes->pluck('id'))->get()->each->delete();
            $admin?->delete();
            $otherAdmin?->delete();
        }
    }
}
