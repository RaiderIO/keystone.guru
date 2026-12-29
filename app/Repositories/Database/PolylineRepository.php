<?php

namespace App\Repositories\Database;

use App\Models\Polyline;
use App\Repositories\Interfaces\PolylineRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PolylineRepository extends DatabaseRepository implements PolylineRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Polyline::class);
    }

    public function insertAndGetIds(array $attributes, array $modelIdsByModelClass): Collection
    {
        $this->insert($attributes);

        // Without an owner the query below has no condition left, and would return every polyline there is
        if ($modelIdsByModelClass === []) {
            return collect();
        }

        return Polyline::query()
            ->where(static function (Builder $builder) use ($modelIdsByModelClass) {
                foreach ($modelIdsByModelClass as $modelClass => $modelIds) {
                    $builder->orWhere(static function (Builder $builder) use ($modelClass, $modelIds) {
                        $builder->whereIn('model_id', $modelIds)
                            ->where('model_class', $modelClass);
                    });
                }
            })
            ->orderBy('id')
            ->pluck('id');
    }
}
