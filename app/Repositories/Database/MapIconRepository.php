<?php

namespace App\Repositories\Database;

use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\MapIconRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MapIconRepository extends DatabaseRepository implements MapIconRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MapIcon::class);
    }

    public function findByTypeOnFloorsOrFail(int $mapIconTypeId, Collection $floorIds, int $seasonalIndex): MapIcon
    {
        return MapIcon::query()
            ->where('map_icon_type_id', $mapIconTypeId)
            ->whereIn('floor_id', $floorIds)
            ->where(static function (Builder $builder) use ($seasonalIndex) {
                $builder->whereNull('seasonal_index')
                    ->orWhere('seasonal_index', $seasonalIndex);
            })
            ->firstOrFail();
    }

    public function deleteByTypes(MappingVersion $mappingVersion, array $mapIconTypeIds): int
    {
        return $mappingVersion->mapIcons()
            ->whereIn('map_icon_type_id', $mapIconTypeIds)
            ->delete();
    }
}
