<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\CombatLog\ChallengeModeRun;
use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\DungeonRoute\DungeonRouteCollectionRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRouteRepository')]
#[Group(Tier::FULL)]
final class DungeonRouteRepositoryServiceQueriesTest extends PublicTestCase
{
    private const string TAG_NAME = 'test-repository-tag';

    private User $owner;

    private User $otherUser;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->owner     = User::factory()->create();
        $this->otherUser = User::factory()->create();

        $this->beforeApplicationDestroyed(function (): void {
            foreach ([$this->owner, $this->otherUser] as $user) {
                DungeonRouteCollection::query()->where('user_id', $user->id)->get()->each->delete();
                foreach (DungeonRoute::query()->where('author_id', $user->id)->pluck('id') as $dungeonRouteId) {
                    DungeonRoute::query()->whereKey($dungeonRouteId)->firstOrFail()->delete();
                }
                Tag::query()->where('context_class', User::class)->where('context_id', $user->id)->delete();
                $user->delete();
            }
        });
    }

    #[Test]
    public function resetThumbnailRefreshQueuedAt_givenQueuedRoutes_resetsOnlyTheMarkerOfTheGivenRoute(): void
    {
        // Arrange
        $attributes = [
            'thumbnail_refresh_queued_at' => '2025-01-02 03:04:05',
            'thumbnail_updated_at'        => '2025-01-02 03:04:05',
            'updated_at'                  => '2025-01-02 03:04:05',
        ];
        $dungeonRoute = $this->route();
        $otherRoute   = $this->route();
        DungeonRoute::query()->whereKey([$dungeonRoute->id, $otherRoute->id])->toBase()->update($attributes);

        // Act
        $result = $this->repository()->resetThumbnailRefreshQueuedAt($dungeonRoute->id);

        // Assert
        $columns = array_keys($attributes);
        $this->assertSame(1, $result);
        $this->assertSame(
            array_merge($attributes, ['thumbnail_refresh_queued_at' => '1970-01-01 00:00:00']),
            (array)DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->first($columns),
        );
        $this->assertSame($attributes, (array)DungeonRoute::query()->whereKey($otherRoute->id)->toBase()->first($columns));
    }

    #[Test]
    public function findWithChallengeModeRunData_givenRouteWithRun_returnsTheRouteWithItsRunAndData(): void
    {
        // Arrange
        $dungeonRoute     = $this->route();
        $challengeModeRun = ChallengeModeRun::create([
            'dungeon_id'       => $dungeonRoute->dungeon_id,
            'dungeon_route_id' => $dungeonRoute->id,
            'level'            => 10,
            'success'          => 1,
            'total_time_ms'    => 1000,
            'duplicate'        => 0,
        ]);
        $challengeModeRunData = ChallengeModeRunData::create([
            'challenge_mode_run_id' => $challengeModeRun->id,
            'run_id'                => 'test - repository',
            'correlation_id'        => 'test-repository',
            'post_body'             => '{}',
            'processed'             => 0,
        ]);

        try {
            // Act
            $result = $this->repository()->findWithChallengeModeRunData($dungeonRoute->id);

            // Assert
            $this->assertSame($dungeonRoute->id, $result?->id);
            $this->assertTrue($result->relationLoaded('challengeModeRun'));
            $this->assertSame($challengeModeRunData->id, $result->challengeModeRun?->challengeModeRunData->id);
        } finally {
            $challengeModeRunData->delete();
            $challengeModeRun->delete();
        }
    }

    #[Test]
    public function getTaggedByAuthor_givenOtherTags_returnsOnlyRoutesTheirAuthorTaggedOrderedById(): void
    {
        // Arrange
        $first  = $this->taggedRoute($this->owner);
        $second = $this->taggedRoute($this->owner);
        $third  = $this->taggedRoute($this->owner);
        $others = $this->taggedRoute($this->otherUser);
        $this->taggedRoute($this->owner, ['name' => 'test-another-tag']);
        $this->taggedRoute($this->owner, ['context_id' => $this->otherUser->id]);
        $this->taggedRoute($this->owner, ['tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM]]);

        // Act
        $ofOwner    = $this->repository()->getTaggedByAuthor(self::TAG_NAME, $this->owner, 10);
        $limited    = $this->repository()->getTaggedByAuthor(self::TAG_NAME, $this->owner, 2);
        $ofEveryone = $this->repository()->getTaggedByAuthor(self::TAG_NAME, null, 10);

        // Assert
        $this->assertSame([$first->id, $second->id, $third->id], $ofOwner->pluck('id')->all());
        $this->assertSame([$first->id, $second->id], $limited->pluck('id')->all());
        $this->assertSame([$first->id, $second->id, $third->id, $others->id], $ofEveryone->pluck('id')->all());
    }

    #[Test]
    public function countTaggedByAuthor_givenRoutesOfTwoAuthors_returnsTheCountOfTheAuthorOrOfEveryone(): void
    {
        // Arrange
        $this->taggedRoute($this->owner);
        $this->taggedRoute($this->owner);
        $this->taggedRoute($this->otherUser);
        $this->route();

        // Act + Assert
        $this->assertSame(2, $this->repository()->countTaggedByAuthor(self::TAG_NAME, $this->owner));
        $this->assertSame(3, $this->repository()->countTaggedByAuthor(self::TAG_NAME, null));
    }

    #[Test]
    public function getWithoutExpiryByAuthorAndSeasonWithHasEnemyForces_givenMixedRoutes_returnsTheAuthorsPermanentRoutesOfTheSeason(): void
    {
        // Arrange
        [$season, $otherSeason] = Season::query()->orderBy('id')->limit(2)->get()->all();
        $complete               = $this->route(['season_id' => $season->id]);
        $incomplete             = $this->route(['season_id' => $season->id]);
        $required               = $complete->mappingVersion->enemy_forces_required ?? 0;
        DungeonRoute::query()->whereKey($incomplete->id)->update([
            'dungeon_id'         => $complete->dungeon_id,
            'mapping_version_id' => $complete->mapping_version_id,
            'enemy_forces'       => $required - 1,
        ]);
        DungeonRoute::query()->whereKey($complete->id)->update(['enemy_forces' => $required]);
        $this->route(['season_id' => $otherSeason->id]);
        $this->route(['season_id' => $season->id, 'expires_at' => now()->addHour()]);
        $this->route(['season_id' => $season->id, 'author_id' => $this->otherUser->id]);

        // Act
        $result = $this->repository()->getWithoutExpiryByAuthorAndSeasonWithHasEnemyForces($this->owner, $season);

        // Assert
        $this->assertEquals([$complete->id => 1, $incomplete->id => 0], $result->pluck('has_enemy_forces', 'id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('affixes'));
    }

    #[Test]
    public function getByCollectionAndPublishedStateIds_givenTwoCollections_returnsTheRoutesOfTheGivenOneInThoseStates(): void
    {
        // Arrange
        $unpublished = $this->route(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $withLink    = $this->route(['published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK]]);
        $world       = $this->route(['published_state_id' => PublishedState::ALL[PublishedState::WORLD]]);
        $elsewhere   = $this->route(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $collection  = $this->collection([$unpublished, $withLink, $world]);
        $this->collection([$elsewhere]);

        // Act
        $result = $this->repository()->getByCollectionAndPublishedStateIds($collection, collect([
            PublishedState::ALL[PublishedState::UNPUBLISHED],
            PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]));

        // Assert
        $this->assertEqualsCanonicalizing([$unpublished->id, $withLink->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('team'));
        $this->assertTrue($result->firstOrFail()->relationLoaded('dungeon'));
    }

    private function repository(): DungeonRouteRepositoryInterface
    {
        return app(DungeonRouteRepositoryInterface::class);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function route(array $attributes = []): DungeonRoute
    {
        return DungeonRoute::factory()->create(array_merge(['author_id' => $this->owner->id, 'expires_at' => null], $attributes));
    }

    /**
     * @param array<string, mixed> $tagAttributes
     */
    private function taggedRoute(User $author, array $tagAttributes = []): DungeonRoute
    {
        $dungeonRoute = $this->route(['author_id' => $author->id]);

        Tag::create(array_merge([
            'context_id'      => $author->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => self::TAG_NAME,
        ], $tagAttributes));

        return $dungeonRoute;
    }

    /**
     * @param array<int, DungeonRoute> $dungeonRoutes
     */
    private function collection(array $dungeonRoutes): DungeonRouteCollection
    {
        $collection = DungeonRouteCollection::factory()
            ->freeForm(GameVersion::query()->findOrFail(GameVersion::ALL[GameVersion::GAME_VERSION_RETAIL]))
            ->create(['user_id' => $this->owner->id]);

        foreach ($dungeonRoutes as $order => $dungeonRoute) {
            DungeonRouteCollectionRoute::create([
                'dungeon_route_collection_id' => $collection->id,
                'dungeon_route_id'            => $dungeonRoute->id,
                'order'                       => $order,
            ]);
        }

        return $collection;
    }
}
