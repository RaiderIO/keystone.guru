<?php

namespace Tests\Feature\Mcp;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcType;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use App\Service\User\ApiTokenScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Mockery\MockInterface;
use Override;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;

/**
 * Calls MCP tools as a freshly created user holding the given token scopes, and cleans every user, route and pull it
 * made up again.
 */
abstract class McpTestCase extends PublicTestCase
{
    use ProvidesDungeon;
    use UsesPassportKeys;

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, DungeonRoute> */
    private array $createdDungeonRoutes = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Resolving the api guard builds Passport's resource server, which needs a key pair even for a fake token
        $this->usePassportKeys();
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->createdDungeonRoutes as $dungeonRoute) {
            $this->deleteDungeonRoute($dungeonRoute->id);
        }
        $this->createdDungeonRoutes = [];

        foreach ($this->createdUsers as $user) {
            DungeonRoute::query()->where('author_id', $user->id)->pluck('id')->each($this->deleteDungeonRoute(...));
            Passport::token()->newQuery()->where('user_id', $user->id)->delete();
            $user->syncRoles([]);
            $user->delete();
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    protected function createUser(string $role = Role::ROLE_USER): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $role)->firstOrFail());
        $this->createdUsers[] = $user;

        return $user;
    }

    /**
     * @param array<int, ApiTokenScope> $scopes
     */
    protected function actingAsMcpUser(User $user, array $scopes = [ApiTokenScope::RoutesWrite], ?Client $client = null): User
    {
        Passport::actingAs($user, array_map(static fn(ApiTokenScope $scope) => $scope->value, $scopes), 'api', $client);

        return $user;
    }

    /**
     * The worth score service returns the scores for this dungeon and mapping version, and none for any other.
     *
     * @param array<int, list<array<string, int|float|null>>> $scores npc id => worth per key level bracket
     */
    protected function mockNpcWorthScores(Dungeon $dungeon, MappingVersion $mappingVersion, array $scores): void
    {
        $this->mock(NpcWorthScoreServiceInterface::class, static function (MockInterface $mock) use ($dungeon, $mappingVersion, $scores) {
            $mock->shouldReceive('getMapContextScores')->andReturnUsing(
                static fn(Dungeon $requestedDungeon, MappingVersion $requestedMappingVersion) => $requestedDungeon->id === $dungeon->id &&
                    $requestedMappingVersion->id === $mappingVersion->id ? $scores : [],
            );
        });
    }

    /**
     * A worth bracket as getMapContextScores() returns it, with no wipe rate.
     *
     * @return array<string, int|float|null>
     */
    protected function createWorthBracket(int $keyLevelMin, ?int $keyLevelMax, float $score): array
    {
        return [
            'key_level_min' => $keyLevelMin,
            'key_level_max' => $keyLevelMax,
            'run_count'     => 42,
            'score'         => $score,
            'kill_rate'     => 0.97,
            'wipe_rate'     => null,
        ];
    }

    /**
     * @param  (Closure(Dungeon, MappingVersion): mixed)|null $resolve Further criteria on the mapping version, as findDungeon()'s: return null to reject the dungeon; the result is element 2.
     * @return array{0: Dungeon, 1: MappingVersion, 2: mixed}
     */
    protected function findPackDungeon(bool $requireDungeonStart = false, ?Closure $resolve = null): array
    {
        return $this->findDungeon(
            challengeMode: true,
            dungeonActive: true,
            minEnemies: 10,
            minEnemyPacks: 3,
            constraint: static fn($query) => $query->has('seasonDungeons')->whereHas('expansion', static fn($expansion) => $expansion->where('active', true)),
            resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion) use ($requireDungeonStart, $resolve): mixed {
                if ($requireDungeonStart && !$mappingVersion->dungeonStarts()->exists()) {
                    return null;
                }

                return $resolve === null ? true : $resolve($dungeon, $mappingVersion);
            },
        );
    }

    /**
     * Packs of the mapping version holding at least $minEnemies enemies, every one of them always pullable and on the
     * pack's own floor, with those enemies loaded - so a pull of the whole pack kills exactly the enemies loaded, and
     * stands on the pack's floor.
     *
     * @return list<EnemyPack>
     */
    protected function getPacksWithEnemies(MappingVersion $mappingVersion, int $count, int $minEnemies = 1): array
    {
        $enemyPacks = $this->queryPacksWithEnemies($mappingVersion, $count, $minEnemies);
        $this->assertCount($count, $enemyPacks, 'The picked dungeon lacks packs with enemies');

        return array_values($enemyPacks->all());
    }

    /**
     * The packs getPacksWithEnemies() returns, without asserting there are enough - for a findPackDungeon() resolver.
     *
     * @return EloquentCollection<int, EnemyPack>
     */
    protected function queryPacksWithEnemies(MappingVersion $mappingVersion, int $count, int $minEnemies = 1): EloquentCollection
    {
        return $mappingVersion->enemyPacks()
            ->whereHas('enemies', null, '>=', $minEnemies)
            ->whereDoesntHave('enemies', static fn(Builder $builder) => $builder->whereNot(self::alwaysPullable(...)))
            ->whereDoesntHave('enemies', static fn(Builder $builder) => $builder->whereColumn('enemies.floor_id', '<>', 'enemy_packs.floor_id'))
            ->with('enemies')
            ->orderBy('id')
            ->limit($count)
            ->get();
    }

    protected function createDungeonRoute(User $author, Dungeon $dungeon, MappingVersion $mappingVersion): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $this->createdDungeonRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }

    /**
     * @param array<int, int> $enemyIds
     */
    protected function createPull(DungeonRoute $dungeonRoute, int $index, array $enemyIds, string $color = '#000000'): KillZone
    {
        $killZone = KillZone::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'color'            => $color,
            'index'            => $index,
        ]);

        foreach (Enemy::query()->whereIn('id', $enemyIds)->get() as $enemy) {
            KillZoneEnemy::create([
                'kill_zone_id' => $killZone->id,
                'enemy_id'     => $enemy->id,
                'npc_id'       => $enemy->npc_id,
                'mdt_id'       => $enemy->mdt_id,
            ]);
        }

        return $killZone;
    }

    /**
     * @return array<string, mixed>
     */
    protected function structuredContent(TestResponse $response): array
    {
        $structuredContent = (fn() => $this->structuredContent())->call($response);
        $this->assertIsArray($structuredContent, 'The tool returned no structured content');

        return $structuredContent;
    }

    /**
     * Query constraint leaving out the MDT placeholders the MCP tools neither list nor pull.
     *
     * @param Builder<Enemy> $builder
     */
    protected static function excludeMdtPlaceholders(Builder $builder): void
    {
        $builder->whereNull('seasonal_type')->orWhereNot('seasonal_type', EnemySeasonalType::MdtPlaceholder);
    }

    /**
     * Query constraint keeping the enemies any route can pull: the MCP pull tools refuse an enemy the route editor
     * hides on the route (Enemy::isIgnoredOnDungeonRoute()), which only a seasonal type, a dungeon difficulty or a
     * critter NPC can cause outside the last boss's pack.
     *
     * @param Builder<Enemy> $builder
     */
    protected static function alwaysPullable(Builder $builder): void
    {
        $builder->whereNull('seasonal_type')
            ->whereNull('dungeon_difficulty')
            ->whereHas('npc', static fn(Builder $npc) => $npc->where('npc_type_id', '<>', NpcType::CRITTER));
    }

    private function deleteDungeonRoute(int $dungeonRouteId): void
    {
        // KillZone::deleting takes the pull's enemies and spells with it
        KillZone::query()->where('dungeon_route_id', $dungeonRouteId)->get()->each(static fn(KillZone $killZone) => $killZone->delete());
        foreach ([DungeonRouteAffixGroup::class, DungeonRouteAttribute::class, DungeonRoutePlayerClass::class, DungeonRoutePlayerSpecialization::class, DungeonRoutePlayerRace::class] as $childModel) {
            $childModel::query()->where('dungeon_route_id', $dungeonRouteId)->delete();
        }
        DungeonRoute::find($dungeonRouteId)?->delete();
    }
}
