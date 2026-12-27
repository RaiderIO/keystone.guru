<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Season;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group('SetMissingSeasonIdOnDungeonRoutesTableMigration')]
#[Group(Tier::FULL)]
final class SetMissingSeasonIdOnDungeonRoutesTableTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    private const int MIGRATION_CHUNK_SIZE = 1000;

    private const string UPDATED_AT = '2023-01-02 03:04:05';

    /** @var Collection<int, int> The seeded routes the migration also fills in */
    private Collection $seededDungeonRouteIds;

    private int $dungeonId;

    private Season $season;

    private Season $otherSeason;

    /** @var array<int, int> */
    private array $affixGroupIds = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->seededDungeonRouteIds = DungeonRoute::query()->whereNull('season_id')->pluck('id');

        $this->dungeonId   = $this->createDungeon()->id;
        $this->season      = $this->createSeason([], [$this->dungeonId]);
        $this->otherSeason = $this->createSeason([], [$this->dungeonId]);
    }

    #[Override]
    protected function tearDown(): void
    {
        $dungeonRouteIds = DungeonRoute::query()->where('dungeon_id', $this->dungeonId)->select('id');
        DungeonRouteAffixGroup::query()->whereIn('dungeon_route_id', $dungeonRouteIds)->delete();
        DungeonRoute::query()->where('dungeon_id', $this->dungeonId)->delete();
        AffixGroup::query()->whereIn('id', $this->affixGroupIds)->delete();
        DungeonRoute::query()->whereIn('id', $this->seededDungeonRouteIds)->toBase()->update(['season_id' => null]);

        parent::tearDown();
    }

    #[Test]
    public function up_givenAffixGroupsOfOneSeasonWithTheDungeon_setsThatSeasonAndNothingElse(): void
    {
        // Arrange
        $dungeonRouteId = $this->createDungeonRoutes(1, [
            $this->createAffixGroup($this->season),
            $this->createAffixGroup($this->season),
        ])->firstOrFail();
        $before       = $this->getAttributes($dungeonRouteId);
        $updatedEvent = sprintf('eloquent.updated: %s', DungeonRoute::class);
        Event::fake([$updatedEvent]);

        // Act
        $this->migrate();

        // Assert
        $this->assertSame(array_merge($before, ['season_id' => $this->season->id]), $this->getAttributes($dungeonRouteId));
        Event::assertNotDispatched($updatedEvent);
    }

    #[Test]
    public function up_givenAffixGroupsOfSeveralSeasons_leavesTheRouteWithoutASeason(): void
    {
        // Arrange
        $dungeonRouteId = $this->createDungeonRoutes(1, [
            $this->createAffixGroup($this->season),
            $this->createAffixGroup($this->otherSeason),
        ])->firstOrFail();
        $controlId = $this->createDungeonRoutes(1, [$this->createAffixGroup($this->season)])->firstOrFail();

        // Act
        $this->migrate();

        // Assert
        $this->assertSame([null, $this->season->id], $this->getSeasonIds([$dungeonRouteId, $controlId]));
    }

    #[Test]
    public function up_givenADungeonOutsideTheSeasonOfItsAffixGroups_leavesTheRouteWithoutASeason(): void
    {
        // Arrange
        $seasonWithoutDungeon = $this->createSeason();
        $dungeonRouteId       = $this->createDungeonRoutes(1, [$this->createAffixGroup($seasonWithoutDungeon)])->firstOrFail();
        $controlId            = $this->createDungeonRoutes(1, [$this->createAffixGroup($this->season)])->firstOrFail();

        // Act
        $this->migrate();

        // Assert
        $this->assertSame([null, $this->season->id], $this->getSeasonIds([$dungeonRouteId, $controlId]));
    }

    #[Test]
    public function up_givenARouteThatAlreadyHasASeason_keepsThatSeason(): void
    {
        // Arrange
        $affixGroupId   = $this->createAffixGroup($this->season);
        $dungeonRouteId = $this->createDungeonRoutes(1, [$affixGroupId], $this->otherSeason->id)->firstOrFail();
        $controlId      = $this->createDungeonRoutes(1, [$affixGroupId])->firstOrFail();

        // Act
        $this->migrate();

        // Assert
        $this->assertSame([$this->otherSeason->id, $this->season->id], $this->getSeasonIds([$dungeonRouteId, $controlId]));
    }

    #[Test]
    public function up_givenMoreRoutesThanOneChunk_skipsNone(): void
    {
        // Arrange
        $count           = self::MIGRATION_CHUNK_SIZE * 2 + 1;
        $dungeonRouteIds = $this->createDungeonRoutes($count, [$this->createAffixGroup($this->season)]);

        // Act
        $this->migrate();

        // Assert
        $this->assertSame(
            $count,
            DungeonRoute::query()->whereIn('id', $dungeonRouteIds)->where('season_id', $this->season->id)->count(),
        );
    }

    private function migrate(): void
    {
        (require base_path('database/migrations/2026_12_27_000000_set_missing_season_id_on_dungeon_routes_table.php'))->up();
    }

    private function createAffixGroup(Season $season): int
    {
        $affixGroup = AffixGroup::create([
            'season_id'      => $season->id,
            'expansion_id'   => $season->expansion_id,
            'seasonal_index' => null,
            'confirmed'      => true,
        ]);

        return $this->affixGroupIds[] = $affixGroup->id;
    }

    /**
     * @param  array<int, int>      $affixGroupIds
     * @return Collection<int, int>
     */
    private function createDungeonRoutes(int $count, array $affixGroupIds, ?int $seasonId = null): Collection
    {
        $attributes = DungeonRoute::factory()->make([
            'dungeon_id'         => $this->dungeonId,
            'season_id'          => $seasonId,
            'expires_at'         => null,
            'created_at'         => self::UPDATED_AT,
            'updated_at'         => self::UPDATED_AT,
            'content_updated_at' => self::UPDATED_AT,
        ])->getAttributes();

        $publicKeys = collect(range(1, $count))->map(static fn(int $index): string => sprintf('%s%d', uniqid('test'), $index));
        foreach ($publicKeys->chunk(500) as $chunk) {
            DungeonRoute::query()->insert($chunk->map(static fn(string $publicKey): array => ['public_key' => $publicKey] + $attributes)->values()->all());
        }

        $dungeonRouteIds = DungeonRoute::query()->whereIn('public_key', $publicKeys)->orderBy('id')->pluck('id');
        $affixGroupRows  = $dungeonRouteIds->crossJoin($affixGroupIds)->map(static fn(array $pair): array => [
            'dungeon_route_id' => $pair[0],
            'affix_group_id'   => $pair[1],
        ]);
        foreach ($affixGroupRows->chunk(500) as $chunk) {
            DungeonRouteAffixGroup::query()->insert($chunk->values()->all());
        }

        return $dungeonRouteIds;
    }

    /**
     * @return array<string, mixed>
     */
    private function getAttributes(int $dungeonRouteId): array
    {
        return (array)DungeonRoute::query()->whereKey($dungeonRouteId)->toBase()->sole();
    }

    /**
     * @param  array<int, int>      $dungeonRouteIds
     * @return array<int, int|null>
     */
    private function getSeasonIds(array $dungeonRouteIds): array
    {
        return DungeonRoute::query()->whereIn('id', $dungeonRouteIds)->orderBy('id')->pluck('season_id')->all();
    }
}
