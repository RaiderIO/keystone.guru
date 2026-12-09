<?php

namespace Tests\Feature\Console\Commands\Scheduler\Thumbnail;

use App\Console\Commands\Scheduler\Thumbnail\DeleteExpiredJobs;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Models\File;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The command sweeps every thumbnail job in the persistent test DB, so assertions only ever look at this class' own ids.
 */
#[Group('Console')]
#[Group('Thumbnail')]
#[Group('DeleteExpiredJobs')]
final class DeleteExpiredJobsTest extends PublicTestCase
{
    private DungeonRoute $dungeonRoute;

    /** @var array<int, File> */
    private array $createdFiles = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::now()->startOfSecond());

        $this->dungeonRoute = DungeonRoute::factory()->create(['expires_at' => null]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if (isset($this->dungeonRoute)) {
                DungeonRouteThumbnailJob::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
                $this->dungeonRoute->delete();
            }

            File::query()->whereIn('id', array_map(static fn(File $file) => $file->id, $this->createdFiles))->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenJobOlderThanExpirationTime_returnsJobExpiredAndItsFileDeleted(): void
    {
        // Arrange
        $oldJob = $this->createJob(DungeonRouteThumbnailJobStatus::Completed, $this->expirationTime()->subSecond(), withFile: true);

        // Act
        $this->artisan(DeleteExpiredJobs::class)->assertSuccessful();

        // Assert
        $this->assertSame(DungeonRouteThumbnailJobStatus::Expired, $oldJob->refresh()->status);
        $this->assertDatabaseMissing('files', ['id' => $oldJob->file_id]);
    }

    #[Test]
    public function handle_givenFreshJobAndJobAtExactlyTheExpirationTime_returnsBothUntouched(): void
    {
        // Arrange
        $oldJob      = $this->createJob(DungeonRouteThumbnailJobStatus::Queued, $this->expirationTime()->subSecond());
        $boundaryJob = $this->createJob(DungeonRouteThumbnailJobStatus::Queued, $this->expirationTime());
        $freshJob    = $this->createJob(DungeonRouteThumbnailJobStatus::Queued, Carbon::now()->subMinute());

        // Act
        $this->artisan(DeleteExpiredJobs::class)->assertSuccessful();

        // Assert
        $this->assertSame(DungeonRouteThumbnailJobStatus::Expired, $oldJob->refresh()->status);
        $this->assertSame(DungeonRouteThumbnailJobStatus::Queued, $boundaryJob->refresh()->status);
        $this->assertSame(DungeonRouteThumbnailJobStatus::Queued, $freshJob->refresh()->status);
    }

    #[Test]
    public function handle_givenAlreadyExpiredJob_returnsJobSkippedAndItsFileKept(): void
    {
        // Arrange
        $oldJob     = $this->createJob(DungeonRouteThumbnailJobStatus::Completed, $this->expirationTime()->subSecond(), withFile: true);
        $expiredJob = $this->createJob(DungeonRouteThumbnailJobStatus::Expired, $this->expirationTime()->subSecond(), withFile: true);

        // Act
        $this->artisan(DeleteExpiredJobs::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('files', ['id' => $oldJob->file_id]);
        $this->assertDatabaseHas('files', ['id' => $expiredJob->file_id]);
    }

    private function expirationTime(): Carbon
    {
        return Carbon::now()->subSeconds(config('keystoneguru.api.dungeon_route.thumbnail.expiration_time_seconds'));
    }

    private function createJob(DungeonRouteThumbnailJobStatus $status, Carbon $createdAt, bool $withFile = false): DungeonRouteThumbnailJob
    {
        $job = DungeonRouteThumbnailJob::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $this->dungeonRoute->dungeon->floors()->firstOrFail()->id,
            'status'           => $status,
            'created_at'       => $createdAt,
            'updated_at'       => $createdAt,
        ]);

        if ($withFile) {
            $file = File::create([
                'model_id'    => $job->id,
                'model_class' => DungeonRouteThumbnailJob::class,
                'disk'        => config('filesystems.default'),
                'path'        => sprintf('thumbnails/delete_expired_jobs_test_%d.jpg', $job->id),
            ]);
            $job->update(['file_id' => $file->id]);

            $this->createdFiles[] = $file;
        }

        return $job;
    }
}
