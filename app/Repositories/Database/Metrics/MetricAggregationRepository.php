<?php

namespace App\Repositories\Database\Metrics;

use App\Models\Metrics\MetricAggregation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Metrics\MetricAggregationRepositoryInterface;
use Illuminate\Support\Facades\DB;

class MetricAggregationRepository extends DatabaseRepository implements MetricAggregationRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(MetricAggregation::class);
    }

    /**
     * A group whose count did not change keeps its updated_at, so InnoDB leaves the row unwritten and only groups
     * that received new metrics cost write I/O. The assignments run left to right: updated_at has to come first.
     */
    public function aggregateFromMetrics(): bool
    {
        return DB::insert("
            INSERT INTO metric_aggregations (model_id, model_class, category, tag, value, created_at, updated_at)
            SELECT model_id, model_class, category, tag, value, created_at, updated_at
            FROM (
                SELECT IF(model_id is null, -1, model_id) as model_id,
                       IF(model_class is null, '', model_class) as model_class,
                       category,
                       tag,
                       count(0) as value,
                       NOW() as created_at,
                       NOW() as updated_at
                FROM metrics
                GROUP BY model_id, model_class, category, tag
            ) as metrics
        ON DUPLICATE KEY UPDATE
            metric_aggregations.updated_at = IF(metric_aggregations.value = metrics.value, metric_aggregations.updated_at, metrics.updated_at),
            metric_aggregations.value = metrics.value;
        ");
    }
}
