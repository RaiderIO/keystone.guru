<?php

namespace App\Service\Metric;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Database\Eloquent\Model;

interface MetricServiceInterface
{
    public function storeMetric(?int $modelId, ?string $modelClass, MetricCategory $category, MetricTag $tag, int $value): Metric;

    public function storeMetricByModel(?Model $model, MetricCategory $category, MetricTag $tag, int $value): Metric;

    public function storeMetricAsync(?int $modelId, ?string $modelClass, MetricCategory $category, MetricTag $tag, int $value): void;

    /**


     * @return array<int, mixed>
     */

    public function flushPendingMetrics(?int $groupBySeconds = null): array;

    public function aggregateMetrics(): bool;

    /**
     * @param  array<int, array<string, mixed>> $pendingMetrics
     * @return list<array<string, mixed>>
     */
    public function groupMetrics(array $pendingMetrics, int $seconds = 30): array;
}
