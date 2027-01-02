<?php

namespace App\Repositories\Database\CombatLog\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

trait FiltersOnCreatedDates
{
    /**
     * Ranges rather than `DATE(created_at)`: MySQL cannot use an index on a column inside a function.
     *
     * @template TModel of Model
     *
     * @param Builder<TModel>         $query
     * @param Collection<int, string> $dates `Y-m-d` dates
     *
     * @return Builder<TModel>
     */
    private function whereCreatedOnDates(Builder $query, Collection $dates): Builder
    {
        return $query->where(static function (Builder $builder) use ($dates): void {
            foreach ($dates as $date) {
                $builder->orWhere(static fn(Builder $day) => $day
                    ->where('created_at', '>=', $date)
                    ->where('created_at', '<', Carbon::parse($date)->addDay()->toDateString()));
            }
        });
    }
}
