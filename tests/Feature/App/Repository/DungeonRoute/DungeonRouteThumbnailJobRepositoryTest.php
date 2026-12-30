<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Repositories\Database\DungeonRoute\DungeonRouteThumbnailJobRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRouteThumbnailJobRepository')]
#[Group(Tier::FULL)]
final class DungeonRouteThumbnailJobRepositoryTest extends PublicTestCase
{
    private DungeonRouteThumbnailJobRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new DungeonRouteThumbnailJobRepository();
    }

    #[Test]
    public function chunkNotExpiredCreatedBefore_givenJobsAroundTheMoment_passesOnlyTheOlderNotExpiredOnesInChunks(): void
    {
        // Arrange
        // Older than any real job, so only the test's own can match
        $createdBefore = Carbon::parse('2001-01-10 12:00:00');
        $dungeonRoute  = DungeonRoute::factory()->create(['expires_at' => null]);

        try {
            $first  = $this->createJob($dungeonRoute, DungeonRouteThumbnailJobStatus::Completed, $createdBefore->copy()->subSecond());
            $second = $this->createJob($dungeonRoute, DungeonRouteThumbnailJobStatus::Queued, $createdBefore->copy()->subDay());
            $third  = $this->createJob($dungeonRoute, DungeonRouteThumbnailJobStatus::Error, $createdBefore->copy()->subDay());
            $this->createJob($dungeonRoute, DungeonRouteThumbnailJobStatus::Expired, $createdBefore->copy()->subDay());
            $this->createJob($dungeonRoute, DungeonRouteThumbnailJobStatus::Queued, $createdBefore);
            $chunks        = [];
            $hasFileLoaded = [];

            // Act
            $this->repository->chunkNotExpiredCreatedBefore(
                $createdBefore,
                2,
                static function (Collection $jobs) use (&$chunks, &$hasFileLoaded): void {
                    $chunks[]      = $jobs->pluck('id')->all();
                    $hasFileLoaded = [...$hasFileLoaded, ...$jobs->map(static fn(DungeonRouteThumbnailJob $job): bool => $job->relationLoaded('file'))->all()];
                },
            );

            // Assert
            $this->assertSame([[$first->id, $second->id], [$third->id]], $chunks);
            $this->assertSame([true, true, true], $hasFileLoaded);
        } finally {
            DungeonRouteThumbnailJob::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->delete();
        }
    }

    private function createJob(DungeonRoute $dungeonRoute, DungeonRouteThumbnailJobStatus $status, Carbon $createdAt): DungeonRouteThumbnailJob
    {
        return DungeonRouteThumbnailJob::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $dungeonRoute->dungeon->floors()->firstOrFail()->id,
            'status'           => $status,
            'created_at'       => $createdAt,
            'updated_at'       => $createdAt,
        ]);
    }
}
