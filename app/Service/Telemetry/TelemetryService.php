<?php

namespace App\Service\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Dtos\SchedulerCommandRunMedian;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;
use App\Service\Telemetry\Logging\TelemetryServiceLoggingInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Carbon;
use Throwable;

class TelemetryService implements TelemetryServiceInterface
{
    public function __construct(
        private readonly TelemetryMetricRepositoryInterface $telemetryMetricRepository,
        private readonly CacheRepository                    $cache,
        private readonly TelemetryServiceLoggingInterface   $log,
    ) {
    }

    public function recordCommandRun(string $commandName, float $elapsedMs, bool $success, ?Carbon $startedAt = null): void
    {
        $startedAt ??= Carbon::now();

        $this->recordDataPoints([
            new TelemetryDataPoint(
                TelemetryMetric::MEASUREMENT_SCHEDULER,
                $commandName,
                $elapsedMs,
                recordedAt: $startedAt,
                success: $success,
            ),
        ]);

        // Failed runs already alert through the command's own failure reporting
        if ($success) {
            $this->checkCommandRunDuration($commandName, $elapsedMs, $startedAt);
        }
    }

    public function recordDataPoints(array $dataPoints): void
    {
        if (count($dataPoints) === 0) {
            return;
        }

        try {
            $this->telemetryMetricRepository->insertBatch(
                array_map(static fn(TelemetryDataPoint $dataPoint) => $dataPoint->toRow(), $dataPoints),
            );
        } catch (Throwable $throwable) {
            $this->log->recordDataPointsFailed(dataPointCount: count($dataPoints), exception: $throwable->getMessage());
        }
    }

    private function checkCommandRunDuration(string $commandName, float $elapsedMs, Carbon $startedAt): void
    {
        try {
            /** @var array{factor: int|float, window_days: int, min_runs: int, min_duration_ms: int|float, cooldown_minutes: int, median_cache_minutes: int} $config */
            $config = config('keystoneguru.telemetry.slow_run_alert');

            if ($elapsedMs < $config['min_duration_ms']) {
                return;
            }

            $median = $this->getCommandRunMedian($commandName, $startedAt, $config['window_days'], $config['median_cache_minutes']);
            if ($median->runs < $config['min_runs'] || $median->medianMs === null) {
                return;
            }

            if ($elapsedMs < $median->medianMs * $config['factor']) {
                return;
            }

            $cooldownKey = sprintf('telemetry:scheduler_slow_run_alert:%s', $commandName);
            if (!$this->cache->add($cooldownKey, true, Carbon::now()->addMinutes($config['cooldown_minutes']))) {
                return;
            }

            $this->log->checkCommandRunDurationSlowRun(
                commandName: $commandName,
                elapsedMs: $elapsedMs,
                medianMs: $median->medianMs,
                runs: $median->runs,
                factor: (float)$config['factor'],
            );
        } catch (Throwable $throwable) {
            $this->log->checkCommandRunDurationFailed(commandName: $commandName, exception: $throwable->getMessage());
        }
    }

    private function getCommandRunMedian(string $commandName, Carbon $startedAt, int $windowDays, int $cacheMinutes): SchedulerCommandRunMedian
    {
        /** @var array{runs: int, medianMs: float|null} $median */
        $median = $this->cache->remember(
            sprintf('telemetry:scheduler_run_median:%s', $commandName),
            Carbon::now()->addMinutes($cacheMinutes),
            fn(): array => $this->telemetryMetricRepository->getSchedulerCommandRunMedian(
                $commandName,
                $startedAt->copy()->subDays($windowDays),
                $startedAt,
            )->toArray(),
        );

        return SchedulerCommandRunMedian::fromArray($median);
    }
}
