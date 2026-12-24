<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Enemy;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * The scope constraints of /ajax/routes (game version, season, dungeons) that a route picker locks.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerListScopeTest extends AjaxPublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[Test]
    public function get_givenGameVersionIdOfTheRoutesMappingVersion_returnsTheRoute(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            $this->actingAs($user);

            // Act
            self::assertNotNull($route->mappingVersion);
            $response = $this->get($this->mineQuery(['game_version_id' => $route->mappingVersion->game_version_id]));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenAnotherGameVersionId_returnsNoRoutes(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            /** @var GameVersion $otherGameVersion */
            $otherGameVersion = GameVersion::query()
                ->where('id', '!=', $route->getMappingVersionOrFail()->game_version_id)
                ->firstOrFail();
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['game_version_id' => $otherGameVersion->id]));

            // Assert
            $response->assertOk();
            $this->assertSame([], $response->json('data'));
            $this->assertSame(0, $response->json('recordsFiltered'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenChildGameVersionIdOfADungeonItMapsItself_returnsTheChildsRouteAndTheParentsRouteOfAnInheritedDungeon(): void
    {
        // Arrange
        $user           = null;
        $parentRoute    = null;
        $childRoute     = null;
        $inheritedRoute = null;

        try {
            $user    = $this->createUserWithUserRole();
            $dungeon = $this->createDungeon(
                ['expansion_id' => Expansion::ALL[Expansion::EXPANSION_CLASSIC], 'active' => true],
                mappingVersionAttributes: ['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]],
            );
            /** @var MappingVersion $parentMappingVersion */
            $parentMappingVersion = $dungeon->mappingVersions()->firstOrFail();
            $childMappingVersion  = MappingVersion::create([
                'game_version_id'                 => GameVersion::ALL[GameVersion::GAME_VERSION_TBC],
                'dungeon_id'                      => $dungeon->id,
                'version'                         => 1,
                'enemy_forces_required'           => 100,
                'enemy_forces_required_teeming'   => null,
                'enemy_forces_shrouded'           => 0,
                'enemy_forces_shrouded_zul_gamux' => 0,
                'timer_max_seconds'               => 1800,
                'facade_enabled'                  => false,
                'mdt_mapping_hash'                => null,
                'mdt_changes_pending'             => false,
            ]);
            $parentRoute = $this->createOwnRoute($user, [
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $parentMappingVersion->id,
                'season_id'          => null,
            ]);
            $childRoute = $this->createOwnRoute($user, [
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $childMappingVersion->id,
                'season_id'          => null,
            ]);
            $inheritedDungeon = $this->createDungeon(
                ['expansion_id' => Expansion::ALL[Expansion::EXPANSION_CLASSIC], 'active' => true],
                mappingVersionAttributes: ['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]],
            );
            /** @var MappingVersion $inheritedMappingVersion */
            $inheritedMappingVersion = $inheritedDungeon->mappingVersions()->firstOrFail();
            $inheritedRoute          = $this->createOwnRoute($user, [
                'dungeon_id'         => $inheritedDungeon->id,
                'mapping_version_id' => $inheritedMappingVersion->id,
                'season_id'          => null,
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_TBC]]));

            // Assert
            $response->assertOk();
            $this->assertEqualsCanonicalizing(
                [$childRoute->public_key, $inheritedRoute->public_key],
                array_column($response->json('data'), 'public_key'),
            );
        } finally {
            $inheritedRoute?->delete();
            $childRoute?->delete();
            $parentRoute?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenSeasonIdOfTheRoute_returnsTheRoute(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user = $this->createUserWithUserRole();
            /** @var Season $season */
            $season = Season::query()->firstOrFail();
            $route  = $this->createOwnRoute($user, ['season_id' => $season->id]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['season_id' => $season->id]));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenAnotherSeasonId_returnsNoRoutes(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user = $this->createUserWithUserRole();
            /** @var Season $season */
            $season = Season::query()->firstOrFail();
            /** @var Season $otherSeason */
            $otherSeason = Season::query()->where('id', '!=', $season->id)->firstOrFail();
            $route       = $this->createOwnRoute($user, ['season_id' => $season->id]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['season_id' => $otherSeason->id]));

            // Assert
            $response->assertOk();
            $this->assertSame([], $response->json('data'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenDungeonIdsContainingTheRoutesDungeon_returnsTheRoute(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            /** @var Dungeon $otherDungeon */
            $otherDungeon = Dungeon::query()->where('id', '!=', $route->dungeon_id)->firstOrFail();
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['dungeon_ids' => [$otherDungeon->id, $route->dungeon_id]]));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenDungeonIdsWithoutTheRoutesDungeon_returnsNoRoutes(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            /** @var Dungeon $otherDungeon */
            $otherDungeon = Dungeon::query()->where('id', '!=', $route->dungeon_id)->firstOrFail();
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['dungeon_ids' => [$otherDungeon->id]]));

            // Assert
            $response->assertOk();
            $this->assertSame([], $response->json('data'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenAllScopeConstraintsMatchingAnUnpublishedOwnRoute_returnsItWithTheFieldsAPickerRowShows(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user = $this->createUserWithUserRole();
            /** @var Season $season */
            $season = Season::query()->firstOrFail();
            $route  = $this->createOwnRoute($user, [
                'season_id'          => $season->id,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
                'level_min'          => 4,
                'level_max'          => 12,
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery([
                'game_version_id' => $route->getMappingVersionOrFail()->game_version_id,
                'season_id'       => $season->id,
                'dungeon_ids'     => [$route->dungeon_id],
            ]));

            // Assert
            $response->assertOk();
            $response->assertJsonCount(1, 'data');
            $response->assertJsonPath('data.0.public_key', $route->public_key);
            $response->assertJsonPath('data.0.published', PublishedState::UNPUBLISHED);
            $response->assertJsonPath('data.0.level_min', 4);
            $response->assertJsonPath('data.0.level_max', 12);
            $response->assertJsonPath('data.0.dungeon.key', $route->dungeon->key);
            $this->assertArrayHasKey('key', $response->json('data.0.dungeon.expansion'));
            $this->assertArrayHasKey('enemy_forces_required', $response->json('data.0'));
            $this->assertArrayHasKey('has_thumbnail', $response->json('data.0'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenScopeConstraintsWithoutMine_stillOnlyReturnsWorldPublishedRoutes(): void
    {
        // Arrange
        $user       = null;
        $route      = null;
        $worldRoute = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user, [
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $worldRoute = $this->createOwnRoute($user, [
                'title'              => $route->title,
                'dungeon_id'         => $route->dungeon_id,
                'mapping_version_id' => $route->mapping_version_id,
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get(sprintf(
                '/ajax/routes?%s',
                http_build_query(array_merge($this->dataTablesParameters($route->title), [
                    'game_version_id' => $route->getMappingVersionOrFail()->game_version_id,
                    'dungeon_ids'     => [$route->dungeon_id],
                ])),
            ));

            // Assert
            $response->assertOk();
            $publicKeys = array_column($response->json('data'), 'public_key');
            $this->assertContains($worldRoute->public_key, $publicKeys);
            $this->assertNotContains($route->public_key, $publicKeys);
        } finally {
            $worldRoute?->delete();
            $route?->delete();
            $user?->delete();
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[Test]
    #[DataProvider('invalidScopeParametersProvider')]
    public function get_givenInvalidScopeParameter_returnsUnprocessableEntity(array $parameters, string $errorKey): void
    {
        // Arrange
        $query = http_build_query(array_merge($this->dataTablesParameters(''), $parameters));

        // Act
        // The route tables request JSON, so a validation failure answers with a 422 instead of a redirect
        $response = $this->getJson(sprintf('/ajax/routes?%s', $query));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors($errorKey);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidScopeParametersProvider(): array
    {
        return [
            'unknown game version'     => [['game_version_id' => 999999], 'game_version_id'],
            'non-integer game version' => [['game_version_id' => 'retail'], 'game_version_id'],
            'unknown season'           => [['season_id' => 999999], 'season_id'],
            'non-integer season'       => [['season_id' => 'current'], 'season_id'],
            'dungeon ids not a list'   => [['dungeon_ids' => '12'], 'dungeon_ids'],
            'unknown dungeon'          => [['dungeon_ids' => [999999]], 'dungeon_ids.0'],
            'non-integer dungeon'      => [['dungeon_ids' => ['abc']], 'dungeon_ids.0'],
            'duplicate dungeon'        => [['dungeon_ids' => [1, 1]], 'dungeon_ids.0'],
        ];
    }

    private function createUserWithUserRole(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createOwnRoute(User $user, array $attributes = []): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, dungeonActive: true);

        return DungeonRoute::factory()->create(array_merge([
            'author_id'          => $user->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            // A sandbox route never shows up in a route table
            'expires_at' => null,
        ], $attributes));
    }

    #[Test]
    public function get_givenMineScopeAndATaggedRoute_returnsThePersonalTagsOfTheRoute(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            Tag::query()->create([
                'context_id'      => $user->id,
                'context_class'   => User::class,
                'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
                'model_id'        => $route->id,
                'model_class'     => DungeonRoute::class,
                'name'            => 'Pickable',
                'color'           => '#ff0000',
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery([]));

            // Assert
            $response->assertOk();
            $this->assertSame(['Pickable'], array_column($response->json('data.0.tags_personal'), 'name'));
        } finally {
            Tag::query()->where('context_id', $user?->id)->where('context_class', User::class)->delete();
            $route?->delete();
            $user?->delete();
        }
    }

    /**
     * Personal tags are private to their owner: a profile table lists the route to everyone, but only the
     * owner viewing their own profile gets its personal tags.
     *
     * @param string[] $expectedTagNames
     */
    #[Test]
    #[DataProvider('profileViewerProvider')]
    public function get_givenUserIdOfTheAuthor_returnsPersonalTagsOnlyToTheAuthor(bool $viewerIsAuthor, array $expectedTagNames): void
    {
        // Arrange
        $author = null;
        $viewer = null;
        $route  = null;

        try {
            $author = $this->createUserWithUserRole();
            $viewer = $viewerIsAuthor ? $author : $this->createUserWithUserRole();
            $route  = $this->createOwnRoute($author, ['title' => sprintf('profile-tags-%s', uniqid())]);
            Tag::query()->create([
                'context_id'      => $author->id,
                'context_class'   => User::class,
                'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
                'model_id'        => $route->id,
                'model_class'     => DungeonRoute::class,
                'name'            => 'Private label',
                'color'           => '#ff0000',
            ]);
            $this->actingAs($viewer);

            // Act
            $response = $this->get(sprintf(
                '/ajax/routes?%s',
                http_build_query(array_merge($this->dataTablesParameters($route->title), ['user_id' => $author->id])),
            ));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
            $this->assertSame($expectedTagNames, array_column($response->json('data.0.tags_personal') ?? [], 'name'));
        } finally {
            Tag::query()->where('context_id', $author?->id)->where('context_class', User::class)->delete();
            $route?->delete();
            if ($viewer !== null && $viewer !== $author) {
                $viewer->delete();
            }
            $author?->delete();
        }
    }

    /**
     * @return array<string, array{bool, string[]}>
     */
    public static function profileViewerProvider(): array
    {
        return [
            'author viewing own profile'        => [true, ['Private label']],
            'other user viewing author profile' => [false, []],
        ];
    }

    /**
     * The route picker draws a route's pull graph from this, so it asks for it; the route table does not
     * and must not pay for the query.
     */
    #[Test]
    public function get_givenWithPullForces_returnsTheEnemyForcesOfEveryPull(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            [$dungeon, $mappingVersion, $enemy] = $this->findDungeon(
                challengeMode: true,
                dungeonActive: true,
                resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?Enemy => Enemy::query()
                    ->where('mapping_version_id', $mappingVersion->id)
                    ->whereNotNull('npc_id')
                    ->whereNotNull('floor_id')
                    ->first(),
            );
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user, [
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]);
            KillZone::factory()
                ->withEnemies($enemy)
                ->create(['dungeon_route_id' => $route->id, 'floor_id' => $enemy->floor_id, 'index' => 1]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['with_pull_forces' => 1]));

            // Assert
            $response->assertOk();
            $pullForces = $response->json('data.0.pull_forces');
            $this->assertIsArray($pullForces);
            $this->assertCount(1, $pullForces);
            $this->assertArrayHasKey('enemy_forces', $pullForces[0]);
            $this->assertArrayHasKey('has_boss', $pullForces[0]);
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    /**
     * The pull forces read every route's seasonal affix, which reads its season and the season's expansion.
     * Two routes in two seasons, because Eloquent only flags a lazy load on a model that was hydrated
     * alongside others - that goes for the routes and for their seasons.
     */
    #[Test]
    public function get_givenWithPullForcesAndRoutesWithAffixesAndASeason_doesNotLazyLoad(): void
    {
        // Arrange
        Exceptions::fake();
        $user        = null;
        $route       = null;
        $secondRoute = null;

        try {
            /** @var AffixGroup $affixGroup */
            $affixGroup = AffixGroup::query()->whereNotNull('season_id')->firstOrFail();
            /** @var Season $otherSeason */
            $otherSeason = Season::query()->where('id', '!=', $affixGroup->season_id)->firstOrFail();
            $user        = $this->createUserWithUserRole();
            $route       = $this->createOwnRoute($user, ['season_id' => $affixGroup->season_id]);
            $secondRoute = $this->createOwnRoute($user, ['season_id' => $otherSeason->id]);
            foreach ([$route, $secondRoute] as $dungeonRoute) {
                DungeonRouteAffixGroup::create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'affix_group_id'   => $affixGroup->id,
                ]);
            }
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['with_pull_forces' => 1]));

            // Assert
            Exceptions::assertNotReported(LazyLoadingViolationException::class);
            $response->assertOk();
            $this->assertEqualsCanonicalizing(
                [$route->public_key, $secondRoute->public_key],
                array_column($response->json('data'), 'public_key'),
            );
            $this->assertSame([[], []], array_column($response->json('data'), 'pull_forces'));
        } finally {
            $secondRoute?->delete();
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenNoWithPullForces_leavesThemOut(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery([]));

            // Assert
            $response->assertOk();
            $this->assertArrayNotHasKey('pull_forces', $response->json('data.0'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenAStartPastTheFirstPage_returnsTheRecordsTotalOfAllRoutes(): void
    {
        // Arrange
        $user        = null;
        $route       = null;
        $secondRoute = null;

        try {
            $user        = $this->createUserWithUserRole();
            $route       = $this->createOwnRoute($user);
            $secondRoute = $this->createOwnRoute($user);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['start' => 25]));

            // Assert
            $response->assertOk();
            $this->assertSame([], $response->json('data'));
            $this->assertSame(2, $response->json('recordsTotal'));
        } finally {
            $secondRoute?->delete();
            $route?->delete();
            $user?->delete();
        }
    }

    /**
     * @param array<string, mixed> $scopeParameters
     */
    private function mineQuery(array $scopeParameters): string
    {
        return sprintf(
            '/ajax/routes?%s',
            http_build_query(array_merge($this->dataTablesParameters(''), ['mine' => 1], $scopeParameters)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function dataTablesParameters(string $title): array
    {
        return [
            'draw'    => 1,
            'start'   => 0,
            'length'  => 25,
            'columns' => [
                [
                    'data'       => 'title',
                    'name'       => 'title',
                    'searchable' => 'true',
                    'orderable'  => 'true',
                    'search'     => ['value' => $title, 'regex' => 'false'],
                ],
            ],
            'order'  => [['column' => 0, 'dir' => 'asc']],
            'search' => ['value' => '', 'regex' => 'false'],
        ];
    }
}
