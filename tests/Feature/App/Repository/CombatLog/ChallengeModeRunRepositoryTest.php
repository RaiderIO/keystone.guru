<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\ChallengeModeRun;
use App\Repositories\Database\CombatLog\ChallengeModeRunRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ChallengeModeRunRepository')]
#[Group(Tier::FULL)]
final class ChallengeModeRunRepositoryTest extends PublicTestCase
{
    /** Ids no seeded row has; the combatlog tables have no foreign keys, so nothing needs to exist behind them */
    private const int DUNGEON_ID       = 9_100_001;
    private const int OTHER_DUNGEON_ID = 9_100_002;
    private const int ROUTE_ID         = 9_400_001;

    private ChallengeModeRunRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new ChallengeModeRunRepository();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            ChallengeModeRun::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::OTHER_DUNGEON_ID])->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function getSuccessfulWithDungeonRouteSince_givenRuns_returnsOnlyMatchingRunsKeyedByDungeonRouteId(): void
    {
        // Arrange
        $since    = Carbon::parse('2026-01-10 12:00:00');
        $matching = $this->createRun(['dungeon_route_id' => self::ROUTE_ID, 'created_at' => $since]);
        $this->createRun(['dungeon_route_id' => 9_400_002, 'created_at' => $since->copy()->subSecond()]);
        $this->createRun(['dungeon_route_id' => 9_400_003, 'created_at' => $since, 'success' => false]);
        $this->createRun(['dungeon_route_id' => 9_400_004, 'created_at' => $since, 'dungeon_id' => self::OTHER_DUNGEON_ID]);

        // Act
        $result = $this->repository->getSuccessfulWithDungeonRouteSince([self::DUNGEON_ID], $since);

        // Assert
        $this->assertSame([self::ROUTE_ID => $matching->id], $result->map(static fn(ChallengeModeRun $run): int => $run->id)->all());
    }

    #[Test]
    public function getSuccessfulWithDungeonRouteSince_givenRun_loadsNeitherItsDataNorOtherColumns(): void
    {
        // Arrange
        $this->createRun(['dungeon_route_id' => self::ROUTE_ID]);

        // Act
        $result = $this->repository->getSuccessfulWithDungeonRouteSince([self::DUNGEON_ID], Carbon::now()->subDay());

        // Assert
        $run = $result->firstOrFail();
        $this->assertFalse($run->relationLoaded('challengeModeRunData'));
        $this->assertEqualsCanonicalizing(
            ['id', 'dungeon_id', 'dungeon_route_id', 'level', 'duplicate', 'created_at'],
            array_keys($run->getAttributes()),
        );
    }

    #[Test]
    public function findLatestByDungeonRouteId_givenSeveralRuns_returnsTheOneWithTheHighestId(): void
    {
        // Arrange - the latest run has the older date, so the date cannot decide
        $this->createRun(['dungeon_route_id' => self::ROUTE_ID, 'created_at' => Carbon::now()]);
        $latest = $this->createRun(['dungeon_route_id' => self::ROUTE_ID, 'created_at' => Carbon::now()->subDay()]);
        $this->createRun(['dungeon_route_id' => 9_400_002]);

        // Act
        $result = $this->repository->findLatestByDungeonRouteId(self::ROUTE_ID);

        // Assert
        $this->assertSame($latest->id, $result?->id);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRun(array $attributes): ChallengeModeRun
    {
        return ChallengeModeRun::factory()->create(array_merge(['dungeon_id' => self::DUNGEON_ID], $attributes));
    }
}
