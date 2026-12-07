<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Notification;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Notification\APINotificationVolumeRequest;
use App\Http\Resources\Notification\NotificationVolumeResource;
use App\Service\Notification\NotificationVolumeServiceInterface;

/**
 * Read-only figures on how many notifications went out, and so how much mail they would have been.
 */
class APINotificationVolumeController extends Controller
{
    /**
     * @OA\Get(
     *     operationId="getNotificationVolume",
     *     path="/api/v1/notifications/volume",
     *     summary="Notifications sent per day and type, with the email volume they would have caused",
     *     description="Counts the rows that still exist: read deliveries are pruned after notifications.read_retention_days (90), so older days undercount.",
     *     tags={"Notification"},
     *
     *     @OA\Parameter(name="from", in="query", required=false, description="First day, Y-m-d (default: 29 days before `to`)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, description="Last day, Y-m-d, included (default: today); the range covers at most 180 days", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="type", in="query", required=false, description="Only this notification type", @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Successful operation"),
     *     @OA\Response(response=403, description="Not an admin or AI agent, or a token without the admin scope"),
     *     @OA\Response(response=422, description="Invalid dates, a range longer than 180 days or an unknown type"),
     * )
     */
    public function volume(
        APINotificationVolumeRequest       $request,
        NotificationVolumeServiceInterface $notificationVolumeService,
    ): NotificationVolumeResource {
        return new NotificationVolumeResource(
            $notificationVolumeService->getVolume($request->getFrom(), $request->getTo(), $request->getType()),
        );
    }
}
