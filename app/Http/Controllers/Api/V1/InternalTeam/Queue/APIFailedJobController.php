<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Queue;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Queue\APIFailedJobsRequest;
use App\Http\Resources\Queue\FailedJobSummaryResource;
use App\Repositories\Interfaces\Queue\FailedJobRepositoryInterface;
use App\Service\Queue\Dtos\FailedJobSummary;
use Illuminate\Http\JsonResponse;

/**
 * Read-only summary of the queued jobs that exhausted their attempts, as stored by the failed job provider.
 */
class APIFailedJobController extends Controller
{
    /**
     * @OA\Get(
     *     operationId="getFailedJobs",
     *     path="/api/v1/queue/failed-jobs",
     *     summary="Failure count, first and last failure and the latest exception class and location of every job class and queue that failed in a day range",
     *     description="Sorted by failure count, most first. Neither the job payload nor the exception message is returned: both can carry user data.",
     *     tags={"Queue"},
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
        APIFailedJobsRequest         $request,
        FailedJobRepositoryInterface $failedJobRepository,
    ): JsonResponse {
        $summaries = $failedJobRepository->getFailedJobSummaries($request->getFrom(), $request->getToExclusive());

        return new JsonResponse(['data' => [
            'from'        => $request->getFrom()->toDateString(),
            'to'          => $request->getTo()->toDateString(),
            'failed_jobs' => array_map(
                static fn(FailedJobSummary $summary): FailedJobSummaryResource => new FailedJobSummaryResource($summary),
                $summaries,
            ),
        ]]);
    }
}
