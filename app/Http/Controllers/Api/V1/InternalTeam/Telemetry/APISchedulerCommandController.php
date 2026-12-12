<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Telemetry;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Telemetry\APISchedulerCommandRunsRequest;
use App\Http\Requests\Api\V1\Telemetry\APISchedulerCommandSeriesRequest;
use App\Http\Resources\Telemetry\SchedulerCommandRunSummaryResource;
use App\Http\Resources\Telemetry\SchedulerCommandSeriesResource;
use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Dtos\SchedulerCommandRunSummary;
use Illuminate\Http\JsonResponse;

/**
 * Read-only run durations of the scheduled commands, as recorded by `SchedulerCommand::trackTime()`.
 */
class APISchedulerCommandController extends Controller
{
    /**
     * @OA\Get(
     *     operationId="getSchedulerCommandRuns",
     *     path="/api/v1/telemetry/scheduler-commands",
     *     summary="Run count, failures and durations of every scheduled command that ran in a day range",
     *     description="Sorted by total time spent, most first. Runs are pruned after keystoneguru.telemetry.retention_days (30).",
     *     tags={"Telemetry"},
     *
     *     @OA\Parameter(name="from", in="query", required=false, description="First day, Y-m-d (default: 6 days before `to`)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, description="Last day, Y-m-d, included (default: today); the range covers at most 31 days", @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(response=200, description="Successful operation"),
     *     @OA\Response(response=403, description="Not an admin or AI agent, or a token without the admin scope"),
     *     @OA\Response(response=422, description="Invalid dates or a range longer than 31 days"),
     * )
     */
    public function index(
        APISchedulerCommandRunsRequest     $request,
        TelemetryMetricRepositoryInterface $telemetryMetricRepository,
    ): JsonResponse {
        $summaries = $telemetryMetricRepository->getSchedulerCommandRunSummaries($request->getFrom(), $request->getToExclusive());

        return new JsonResponse(['data' => [
            'from'     => $request->getFrom()->toDateString(),
            'to'       => $request->getTo()->toDateString(),
            'commands' => array_map(
                static fn(SchedulerCommandRunSummary $summary): SchedulerCommandRunSummaryResource => new SchedulerCommandRunSummaryResource($summary),
                $summaries,
            ),
        ]]);
    }

    /**
     * @OA\Get(
     *     operationId="getSchedulerCommandSeries",
     *     path="/api/v1/telemetry/scheduler-commands/series",
     *     summary="One scheduled command's average and maximum run duration per hour or day",
     *     description="Buckets without a run are left out. has_failure marks a bucket in which at least one run failed.",
     *     tags={"Telemetry"},
     *
     *     @OA\Parameter(name="command", in="query", required=true, description="The command's name, e.g. telemetry:prune", @OA\Schema(type="string")),
     *     @OA\Parameter(name="bucket", in="query", required=false, description="hour (default) or day", @OA\Schema(type="string", enum={"hour", "day"})),
     *     @OA\Parameter(name="from", in="query", required=false, description="First day, Y-m-d (default: 6 days before `to`)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, description="Last day, Y-m-d, included (default: today); the range covers at most 31 days", @OA\Schema(type="string", format="date")),
     *
     *     @OA\Response(response=200, description="Successful operation"),
     *     @OA\Response(response=403, description="Not an admin or AI agent, or a token without the admin scope"),
     *     @OA\Response(response=422, description="A command that never recorded a run, an unknown bucket, invalid dates or a range longer than 31 days"),
     * )
     */
    public function series(
        APISchedulerCommandSeriesRequest   $request,
        TelemetryMetricRepositoryInterface $telemetryMetricRepository,
    ): JsonResponse {
        $command           = $request->getCommand();
        $from              = $request->getFrom();
        $toExclusive       = $request->getToExclusive();
        $bucketSizeMinutes = $request->getBucketSizeMinutes();

        $series         = $telemetryMetricRepository->getSeries(TelemetryMetric::MEASUREMENT_SCHEDULER, $command, $from, $bucketSizeMinutes, $toExclusive);
        $failureBuckets = $telemetryMetricRepository->getFailureBuckets(TelemetryMetric::MEASUREMENT_SCHEDULER, $command, $from, $bucketSizeMinutes, $toExclusive);

        return new JsonResponse(['data' => [
            'command' => $command,
            'from'    => $from->toDateString(),
            'to'      => $request->getTo()->toDateString(),
            'bucket'  => $request->getBucket(),
            'points'  => new SchedulerCommandSeriesResource($series[0] ?? null, $failureBuckets),
        ]]);
    }
}
