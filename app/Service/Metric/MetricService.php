<?php

namespace App\Service\Metric;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Repositories\Interfaces\Metrics\MetricAggregationRepositoryInterface;
use App\Repositories\Interfaces\Metrics\MetricRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class MetricService implements MetricServiceInterface
{
    public function __construct(
        private readonly CacheServiceInterface                $cacheService,
        private readonly MetricRepositoryInterface            $metricRepository,
        private readonly MetricAggregationRepositoryInterface $metricAggregationRepository,
    ) {
    }

    public function storeMetric(?int $modelId, ?string $modelClass, MetricCategory $category, MetricTag $tag, int $value): Metric
    {
        return $this->metricRepository->create([
            'model_id'    => $modelId,
            'model_class' => $modelClass,
            'category'    => $category,
            'tag'         => $tag,
            'value'       => $value,
        ]);
    }

    public function storeMetricByModel(?Model $model, MetricCategory $category, MetricTag $tag, int $value): Metric
    {
        return $this->metricRepository->create([
            'model_id'    => $model?->getKey(),
            'model_class' => $model !== null ? $model::class : null,
            'category'    => $category,
            'tag'         => $tag,
            'value'       => $value,
        ]);
    }

    public function storeMetricAsync(?int $modelId, ?string $modelClass, MetricCategory $category, MetricTag $tag, int $value): void
    {
        $this->cacheService->lock('metrics:pending:lock', function () use (
            $modelId,
            $modelClass,
            $category,
            $tag,
            $value
        ) {
            $key = 'metrics:pending';

            // Get current metrics list or initialize an empty array
            $pendingMetrics = $this->cacheService->get($key) ?? [];

            $now              = Carbon::now()->toDateTimeString();
            $pendingMetrics[] = [
                'model_id'    => $modelId,
                'model_class' => $modelClass,
                'category'    => $category->value,
                'tag'         => $tag->value,
                'value'       => $value,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];

            // Save the updated list back to the cache
            $this->cacheService->set($key, $pendingMetrics);
        });
    }

    public function flushPendingMetrics(?int $groupBySeconds = null): array
    {
        return $this->cacheService->lock('metrics:pending:lock', function () use ($groupBySeconds) {
            $key = 'metrics:pending';

            // Retrieve and clear the pending metrics
            $pendingMetrics = $this->cacheService->get($key) ?? [];
            $this->cacheService->set($key, []); // Reset the list

            return $groupBySeconds !== null ? $this->groupMetrics($pendingMetrics, $groupBySeconds) : $pendingMetrics;
        });
    }

    public function aggregateMetrics(): bool
    {
        return $this->metricAggregationRepository->aggregateFromMetrics();
    }

    /**
     * @param  array<int, array{model_id: int, model_class: string, category: int, tag: string, value: int, created_at: string, updated_at: string}> $pendingMetrics
     * @param  int                                                                                                                                   $seconds
     * @return list<array<string, mixed>>
     */
    public function groupMetrics(array $pendingMetrics, int $seconds = 30): array
    {
        $groupedMetrics = [];

        $cachedCarbon = [];
        foreach ($pendingMetrics as $metric) {
            if (isset($cachedCarbon[$metric['created_at']])) {
                $carbonCache = $cachedCarbon[$metric['created_at']];
            } else {
                $carbon      = Carbon::parse($metric['created_at']);
                $carbonCache = [
                    'carbon'    => $carbon,
                    'timestamp' => $carbon->getTimestamp(),
                ];
                $cachedCarbon[$metric['created_at']] = $carbonCache;
            }

            $timestamp = $carbonCache['timestamp'];

            $groupKey = sprintf(
                '%d-%d-%s-%s-%s',
                $timestamp - ($timestamp % $seconds),
                $metric['model_id'],
                $metric['model_class'],
                $metric['category'],
                $metric['tag'],
            );

            if (!isset($groupedMetrics[$groupKey])) {
                // Ensure that the timestamp is in the correct format
                $metric['created_at']      = $metric['updated_at'] = $carbonCache['carbon']->toDateTimeString();
                $groupedMetrics[$groupKey] = $metric;
            } else {
                $groupedMetrics[$groupKey]['value'] += $metric['value'];
            }
        }

        return array_values($groupedMetrics);
    }
}
