<?php

namespace App\Repositories\Database\Traits;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * For repositories of walk distance rows, which are written per floor of a mapping version.
 */
trait StoresFloorWalkDistances
{
    private const int INSERT_CHUNK_SIZE = 1000;

    public function getByMappingVersionId(int $mappingVersionId): Collection
    {
        return $this->class::query()
            ->where('mapping_version_id', $mappingVersionId)
            ->get()
            ->toBase();
    }

    /**
     * @param array<int, array<string, int|float|null>> $rows
     */
    public function replaceForFloor(int $mappingVersionId, int $floorId, array $rows): void
    {
        $modelClass = $this->class;
        $now        = Carbon::now();

        DB::transaction(static function () use ($modelClass, $mappingVersionId, $floorId, $rows, $now) {
            $modelClass::query()
                ->where('mapping_version_id', $mappingVersionId)
                ->where('floor_id', $floorId)
                ->toBase()
                ->delete();

            foreach (array_chunk($rows, self::INSERT_CHUNK_SIZE) as $chunk) {
                $modelClass::query()->insert(array_map(static fn(array $row) => array_merge($row, [
                    'mapping_version_id' => $mappingVersionId,
                    'floor_id'           => $floorId,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]), $chunk));
            }
        });
    }
}
