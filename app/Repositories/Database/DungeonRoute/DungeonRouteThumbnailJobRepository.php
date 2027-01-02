<?php

namespace App\Repositories\Database\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteThumbnailJobRepositoryInterface;
use Closure;
use Illuminate\Support\Carbon;

class DungeonRouteThumbnailJobRepository extends DatabaseRepository implements DungeonRouteThumbnailJobRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(DungeonRouteThumbnailJob::class);
    }

    public function chunkNotExpiredCreatedBefore(Carbon $createdBefore, int $chunkSize, Closure $callback): void
    {
        DungeonRouteThumbnailJob::with('file')
            ->where('status', '<>', DungeonRouteThumbnailJobStatus::Expired)
            ->where('created_at', '<', $createdBefore)
            ->chunk($chunkSize, $callback);
    }
}
