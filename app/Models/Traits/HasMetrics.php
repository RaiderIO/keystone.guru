<?php

namespace App\Models\Traits;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricAggregation;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property EloquentCollection<int, Metric>            $metrics
 * @property EloquentCollection<int, MetricAggregation> $metricAggregations
 *
 * @mixin Eloquent
 */
trait HasMetrics
{
    public function metric(MetricCategory $category, MetricTag $tag): int
    {
        return (int)$this->hasMany(Metric::class, 'model_id')
            ->where('model_class', $this::class)
            ->where('category', $category)
            ->where('tag', $tag->value)
            ->sum('value');
    }

    public function metricAggregated(MetricCategory $category, MetricTag $tag): int
    {
        /** @var MetricAggregation $metricAggregation */
        $metricAggregation = $this->hasOne(MetricAggregation::class, 'model_id')
            ->where('model_class', $this::class)
            ->where('category', $category)
            ->where('tag', $tag->value)
            ->first();

        return $metricAggregation->value;
    }

    /** @return HasMany<Metric, $this> */
    public function metrics(): HasMany
    {
        return $this->hasMany(Metric::class, 'model_id')
            ->where('model_class', $this::class);
    }

    /** @return HasMany<MetricAggregation, $this> */
    public function metricAggregations(): HasMany
    {
        return $this->hasMany(MetricAggregation::class, 'model_id')
            ->where('model_class', $this::class);
    }
}
