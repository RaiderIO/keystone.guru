<?php

namespace App\Console\Commands\Scheduler\Thumbnail;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DeleteExpiredJobs extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'thumbnail:deleteexpiredjobs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Deletes any expired thumbnail jobs from the database.';

    public function handle(): int
    {
        return $this->trackTime(function () {
            $count = 0;

            DungeonRouteThumbnailJob::with('file')
                ->where('status', '<>', DungeonRouteThumbnailJobStatus::Expired)
                ->where('created_at', '<', Carbon::now()->subSeconds(
                    config('keystoneguru.api.dungeon_route.thumbnail.expiration_time_seconds'),
                ))->chunk(100, static function (Collection $rows) use (&$count): void {
                    /** @var Collection<int, DungeonRouteThumbnailJob> $rows */
                    foreach ($rows as $row) {
                        $row->expire();
                    }
                    $count += $rows->count();
                });

            $this->info(sprintf('Cleaned up %d thumbnail jobs', $count));

            return 0;
        });
    }
}
