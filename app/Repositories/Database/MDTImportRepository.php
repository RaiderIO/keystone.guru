<?php

namespace App\Repositories\Database;

use App\Models\MDTImport;
use App\Repositories\Interfaces\MDTImportRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class MDTImportRepository extends DatabaseRepository implements MDTImportRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MDTImport::class);
    }

    /**
     * @return LengthAwarePaginator<int, MDTImport>
     */
    public function paginateFailedNewestFirst(int $perPage): LengthAwarePaginator
    {
        return MDTImport::whereNotNull('error')
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function deleteByDungeonRouteId(int $dungeonRouteId): int
    {
        return MDTImport::query()->where('dungeon_route_id', $dungeonRouteId)->delete();
    }

    public function updateDungeonRouteId(int $oldDungeonRouteId, int $newDungeonRouteId): int
    {
        return MDTImport::query()->where('dungeon_route_id', $oldDungeonRouteId)->update(['dungeon_route_id' => $newDungeonRouteId]);
    }
}
