<?php

namespace App\Repositories\Database\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Dtos\SchedulerCommandRunMedian;
use App\Service\Telemetry\Dtos\SchedulerCommandRunSummary;
use App\Service\Telemetry\Dtos\TelemetryCatalogEntry;
use App\Service\Telemetry\Dtos\TelemetryLatestValue;
use App\Service\Telemetry\Dtos\TelemetrySeries;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class TelemetryMetricRepository extends DatabaseRepository implements TelemetryMetricRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TelemetryMetric::class);
    }

    public function insertBatch(array $rows): bool
    {
        return TelemetryMetric::query()->insert($rows);
    }

    public function deleteRecordedBefore(Carbon $cutoff, int $batchSize, array $excludedMeasurements = []): int
    {
        return TelemetryMetric::query()
            ->where('recorded_at', '<', $cutoff)
            ->whereNotIn('measurement', $excludedMeasurements)
            ->limit($batchSize)
            ->delete();
    }

    public function getCatalog(Carbon $from, ?Carbon $to = null): array
    {
        $rows = TelemetryMetric::query()
            ->select(['measurement', 'name', 'tag'])
            ->distinct()
            ->where('recorded_at', '>=', $from)
            ->when($to !== null, static fn(EloquentBuilder $query) => $query->where('recorded_at', '<', $to))
            ->orderBy('measurement')
            ->orderBy('name')
            ->orderBy('tag')
            ->get();

        return $rows
            ->map(static fn(TelemetryMetric $row): TelemetryCatalogEntry => new TelemetryCatalogEntry(
                $row->measurement,
                $row->name,
                $row->tag,
            ))
            ->all();
    }

    public function getSeries(string $measurement, ?string $name, Carbon $from, int $bucketSizeMinutes, ?Carbon $to = null): array
    {
        $bucketFormat = $this->getBucketFormat($bucketSizeMinutes);

        $rows = $this->newBucketedQuery($measurement, $name, $from, $to)
            ->selectRaw('`name`, `tag`, DATE_FORMAT(`recorded_at`, ?) AS `bucket`, AVG(`value`) AS `average`, MAX(`value`) AS `maximum`', [$bucketFormat])
            ->groupBy('name', 'tag', 'bucket')
            ->orderBy('name')
            ->orderBy('tag')
            ->orderBy('bucket')
            ->get();

        /** @var array<string, array{name: string, tag: string|null, buckets: array<int, string>, averages: array<int, float>, maximums: array<int, float>}> $seriesByKey */
        $seriesByKey = [];
        foreach ($rows as $row) {
            $key = sprintf('%s|%s', $row->name, $row->tag ?? '');

            $seriesByKey[$key] ??= [
                'name'     => (string)$row->name,
                'tag'      => $row->tag === null ? null : (string)$row->tag,
                'buckets'  => [],
                'averages' => [],
                'maximums' => [],
            ];

            $seriesByKey[$key]['buckets'][]  = (string)$row->bucket;
            $seriesByKey[$key]['averages'][] = (float)$row->average;
            $seriesByKey[$key]['maximums'][] = (float)$row->maximum;
        }

        return array_values(array_map(
            static fn(array $series): TelemetrySeries => new TelemetrySeries(
                $series['name'],
                $series['tag'],
                $series['buckets'],
                $series['averages'],
                $series['maximums'],
            ),
            $seriesByKey,
        ));
    }

    public function getFailureBuckets(string $measurement, ?string $name, Carbon $from, int $bucketSizeMinutes, ?Carbon $to = null): array
    {
        $bucketFormat = $this->getBucketFormat($bucketSizeMinutes);

        return $this->newBucketedQuery($measurement, $name, $from, $to)
            ->selectRaw('DISTINCT DATE_FORMAT(`recorded_at`, ?) AS `bucket`', [$bucketFormat])
            ->where('success', false)
            ->orderBy('bucket')
            ->pluck('bucket')
            ->map(static fn(mixed $bucket): string => (string)$bucket)
            ->all();
    }

    public function getSchedulerCommandRunSummaries(Carbon $from, Carbon $to): array
    {
        $rows = $this->newBucketedQuery(TelemetryMetric::MEASUREMENT_SCHEDULER, null, $from, $to)
            ->selectRaw(
                '`name`, COUNT(*) AS `runs`, SUM(`success` = 0) AS `failed_runs`, SUM(`value`) AS `total`, AVG(`value`) AS `average`, '
                . 'MIN(`value`) AS `minimum`, MAX(`value`) AS `maximum`, MIN(`recorded_at`) AS `first_run_at`, MAX(`recorded_at`) AS `last_run_at`',
            )
            ->groupBy('name')
            ->orderByDesc('total')
            ->orderBy('name')
            ->get();

        return $rows
            ->map(static fn(object $row): SchedulerCommandRunSummary => new SchedulerCommandRunSummary(
                (string)$row->name,
                (int)$row->runs,
                (int)$row->failed_runs,
                (float)$row->total,
                (float)$row->average,
                (float)$row->minimum,
                (float)$row->maximum,
                Carbon::parse((string)$row->first_run_at),
                Carbon::parse((string)$row->last_run_at),
            ))
            ->values()
            ->all();
    }

    public function getSchedulerCommandRunMedian(string $name, Carbon $from, Carbon $to): SchedulerCommandRunMedian
    {
        $runs = $this->newBucketedQuery(TelemetryMetric::MEASUREMENT_SCHEDULER, $name, $from, $to)
            ->where('success', true)
            ->count();

        if ($runs === 0) {
            return new SchedulerCommandRunMedian(0, null);
        }

        // Only the middle one or two values leave the database instead of every run in the window
        $middleValues = $this->newBucketedQuery(TelemetryMetric::MEASUREMENT_SCHEDULER, $name, $from, $to)
            ->where('success', true)
            ->orderBy('value')
            ->offset(intdiv($runs - 1, 2))
            ->limit($runs % 2 === 0 ? 2 : 1)
            ->pluck('value')
            ->map(static fn(mixed $value): float => (float)$value);

        return new SchedulerCommandRunMedian($runs, (float)$middleValues->avg());
    }

    public function getLatestValues(Carbon $from, Carbon $to, ?string $measurement = null, array $excludedMeasurements = []): array
    {
        $rankedRows = TelemetryMetric::query()
            ->toBase()
            ->from('telemetry_metrics')
            ->select(['measurement', 'name', 'tag', 'value', 'recorded_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY `measurement`, `name`, `tag` ORDER BY `recorded_at` DESC, `id` DESC) AS `recency`')
            ->where('recorded_at', '>=', $from)
            ->where('recorded_at', '<', $to)
            ->when($measurement !== null, static fn(Builder $query) => $query->where('measurement', $measurement))
            ->whereNotIn('measurement', $excludedMeasurements);

        $rows = TelemetryMetric::query()
            ->toBase()
            ->fromSub($rankedRows, 'ranked')
            ->select(['measurement', 'name', 'tag', 'value', 'recorded_at'])
            ->where('recency', 1)
            ->orderBy('measurement')
            ->orderBy('name')
            ->orderBy('tag')
            ->get();

        return $rows
            ->map(static fn(object $row): TelemetryLatestValue => new TelemetryLatestValue(
                (string)$row->measurement,
                (string)$row->name,
                $row->tag === null ? null : (string)$row->tag,
                (float)$row->value,
                Carbon::parse((string)$row->recorded_at),
            ))
            ->values()
            ->all();
    }

    private function newBucketedQuery(string $measurement, ?string $name, Carbon $from, ?Carbon $to = null): Builder
    {
        $query = TelemetryMetric::query()
            ->toBase()
            ->from('telemetry_metrics')
            ->where('measurement', $measurement)
            ->where('recorded_at', '>=', $from);

        if ($to !== null) {
            $query->where('recorded_at', '<', $to);
        }

        if ($name !== null) {
            $query->where('name', $name);
        }

        return $query;
    }

    /**
     * MySQL truncates `recorded_at` to the bucket by formatting away everything below it, which keeps the
     * bucket label and the grouping key one and the same expression.
     */
    private function getBucketFormat(int $bucketSizeMinutes): string
    {
        return match ($bucketSizeMinutes) {
            1       => '%Y-%m-%d %H:%i',
            60      => '%Y-%m-%d %H:00',
            1440    => '%Y-%m-%d',
            default => throw new InvalidArgumentException(sprintf('Unsupported telemetry bucket size %d', $bucketSizeMinutes)),
        };
    }
}
