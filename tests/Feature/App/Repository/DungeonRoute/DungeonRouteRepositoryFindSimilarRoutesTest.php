<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Repositories\Database\DungeonRoute\Dtos\SimilarDungeonRoute;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRouteRepository')]
final class DungeonRouteRepositoryFindSimilarRoutesTest extends PublicTestCase
{
    private const int NPC_ID = 987_654_321;

    /** @var Collection<int, DungeonRoute> */
    private Collection $createdRoutes;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->createdRoutes = collect();
    }

    #[Test]
    public function findSimilarRoutes_givenCandidateRoutes_returnsOnlyPartialOverlapsInTheSameMappingVersionBySimilarity(): void
    {
        // Arrange
        $original = $this->createRouteWithPulls([1, 2, 3]);

        try {
            $mostSimilar         = $this->createRouteWithPulls([1, 2], ['mapping_version_id' => $original->mapping_version_id]);
            $leastSimilar        = $this->createRouteWithPulls([1], ['mapping_version_id' => $original->mapping_version_id]);
            $identical           = $this->createRouteWithPulls([1, 2, 3], ['mapping_version_id' => $original->mapping_version_id]);
            $unpopular           = $this->createRouteWithPulls([1, 2], ['mapping_version_id' => $original->mapping_version_id, 'popularity' => 0]);
            $otherMappingVersion = $this->createRouteWithPulls([1, 2], [
                'mapping_version_id' => MappingVersion::query()->where('id', '!=', $original->mapping_version_id)->firstOrFail()->id,
            ]);

            // Act
            $result = app(DungeonRouteRepositoryInterface::class)->findSimilarRoutes($original);

            // Assert
            $this->assertSame(
                [$mostSimilar->id, $leastSimilar->id],
                $result->map(static fn(SimilarDungeonRoute $similar) => $similar->dungeonRoute->id)->all(),
            );
            $this->assertEqualsWithDelta(2 / 3, $result->first()?->similarity, 0.001);
            $this->assertNotContains($identical->id, $result->map(static fn(SimilarDungeonRoute $similar) => $similar->dungeonRoute->id)->all());
            $this->assertNotContains($unpopular->id, $result->map(static fn(SimilarDungeonRoute $similar) => $similar->dungeonRoute->id)->all());
            $this->assertNotContains($otherMappingVersion->id, $result->map(static fn(SimilarDungeonRoute $similar) => $similar->dungeonRoute->id)->all());
        } finally {
            $this->deleteCreatedRoutes();
        }
    }

    #[Test]
    public function findSimilarRoutes_givenLimit_returnsAtMostLimitMostSimilarRoutes(): void
    {
        // Arrange
        $original = $this->createRouteWithPulls([1, 2, 3]);

        try {
            $mostSimilar = $this->createRouteWithPulls([1, 2], ['mapping_version_id' => $original->mapping_version_id]);
            $this->createRouteWithPulls([1], ['mapping_version_id' => $original->mapping_version_id]);

            // Act
            $result = app(DungeonRouteRepositoryInterface::class)->findSimilarRoutes($original, 1);

            // Assert
            $this->assertSame(
                [$mostSimilar->id],
                $result->map(static fn(SimilarDungeonRoute $similar) => $similar->dungeonRoute->id)->all(),
            );
        } finally {
            $this->deleteCreatedRoutes();
        }
    }

    /**
     * @param array<int, int>      $mdtIds     One kill zone enemy per id, all of the same test NPC.
     * @param array<string, mixed> $attributes
     */
    private function createRouteWithPulls(array $mdtIds, array $attributes = []): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create(array_merge([
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'popularity'         => 10,
        ], $attributes));
        $this->createdRoutes->push($dungeonRoute);

        $killZone = KillZone::create(['dungeon_route_id' => $dungeonRoute->id, 'index' => 1, 'color' => '#ff0000']);
        foreach ($mdtIds as $mdtId) {
            KillZoneEnemy::create(['kill_zone_id' => $killZone->id, 'npc_id' => self::NPC_ID, 'mdt_id' => $mdtId]);
        }

        return $dungeonRoute;
    }

    private function deleteCreatedRoutes(): void
    {
        $killZoneIds = KillZone::query()->whereIn('dungeon_route_id', $this->createdRoutes->pluck('id'))->pluck('id');
        KillZoneEnemy::query()->whereIn('kill_zone_id', $killZoneIds)->delete();
        KillZone::query()->whereIn('id', $killZoneIds)->delete();
        $this->createdRoutes->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
    }
}
