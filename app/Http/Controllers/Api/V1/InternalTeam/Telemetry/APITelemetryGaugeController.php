<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Telemetry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Telemetry\APITelemetryGaugesRequest;
use App\Http\Resources\Telemetry\TelemetryGaugeResource;
use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Dtos\TelemetryLatestValue;
use Illuminate\Http\JsonResponse;

/**
 * Read-only access to the gauges `scheduler:telemetry` samples into `telemetry_metrics`: queue sizes, MySQL, Redis
 * and the growth counts. Scheduled command durations have their own endpoint.
 */
class APITelemetryGaugeController extends Controller
{
    /**
     * @OA\Get(
     *     operationId="getTelemetryGauges",
     *     path="/api/v1/telemetry/gauges",
     *     summary="Average and maximum per hour or day, plus the latest value, of every sampled gauge with data in a day range",
     *     description="One entry per (measurement, name, tag). Buckets without a sample are left out. Gauges other than the growth counts are pruned after keystoneguru.telemetry.retention_days (30).",
     *     tags={"Telemetry"},
     *
     *     @OA\Parameter(name="measurement", in="query", required=false, description="Limits the result to one measurement", @OA\Schema(type="string", enum={"user_count", "team_count", "dungeon_route_count", "queue", "mysql", "redis"})),
     *     @OA\Parameter(name="bucket", in="query", required=false, description="hour (default) or day", @OA\Schema(type="string", enum={"hour", "day"})),
     *     @OA\Parameter(name="from", in="query", required=false, description="First day, Y-m-d (default: 6 days before `to`)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, description="Last day, Y-m-d, included (default: today); the range covers at most 31 days", @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(response=200, description="Successful operation"),
     *     @OA\Response(response=403, description="Not an admin or AI agent, or a token without the admin scope"),
     *     @OA\Response(response=422, description="An unknown measurement or bucket, invalid dates or a range longer than 31 days"),
     * )
     */
    public function index(
        APITelemetryGaugesRequest          $request,
        TelemetryMetricRepositoryInterface $telemetryMetricRepository,
    ): JsonResponse {
        $measurement       = $request->getMeasurement();
        $from              = $request->getFrom();
        $toExclusive       = $request->getToExclusive();
        $bucketSizeMinutes = $request->getBucketSizeMinutes();

        $latestValues = [];
        foreach ($telemetryMetricRepository->getLatestValues($from, $toExclusive, $measurement, [TelemetryMetric::MEASUREMENT_SCHEDULER]) as $latestValue) {
            $latestValues[$latestValue->getKey()] = $latestValue;
        }

        $gauges = [];
        foreach ($this->getMeasurementsInRange($telemetryMetricRepository, $request) as $gaugeMeasurement) {
            foreach ($telemetryMetricRepository->getSeries($gaugeMeasurement, null, $from, $bucketSizeMinutes, $toExclusive) as $series) {
                $gauges[] = new TelemetryGaugeResource(
                    $gaugeMeasurement,
                    $series,
                    $latestValues[TelemetryLatestValue::createKey($gaugeMeasurement, $series->name, $series->tag)] ?? null,
                );
            }
        }

        return new JsonResponse(['data' => [
            'from'        => $from->toDateString(),
            'to'          => $request->getTo()->toDateString(),
            'bucket'      => $request->getBucket(),
            'measurement' => $measurement,
            'gauges'      => $gauges,
        ]]);
    }

    /**
     * @return array<int, string>
     */
    private function getMeasurementsInRange(
        TelemetryMetricRepositoryInterface $telemetryMetricRepository,
        APITelemetryGaugesRequest          $request,
    ): array {
        $measurement = $request->getMeasurement();

        $measurements = [];
        foreach ($telemetryMetricRepository->getCatalog($request->getFrom(), $request->getToExclusive()) as $entry) {
            if ($entry->measurement === TelemetryMetric::MEASUREMENT_SCHEDULER || ($measurement !== null && $entry->measurement !== $measurement)) {
                continue;
            }

            $measurements[$entry->measurement] = true;
        }

        return array_keys($measurements);
    }
}
