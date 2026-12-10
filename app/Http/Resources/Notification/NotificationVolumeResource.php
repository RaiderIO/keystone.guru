<?php

namespace App\Http\Resources\Notification;

use App\Service\Notification\Dtos\NotificationVolume;
use App\Service\Notification\Dtos\NotificationVolumeFigures;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The notification volume over a date range: per day and type, summed over the range, and the busiest day.
 *
 * `email_upper_bound` is the mail the volume would have cost had every user opted into email for every type;
 * `max_day` is the day with the highest such bound over all types. See {@see NotificationVolumeFiguresResource}
 * for which figures are estimates.
 *
 * @property NotificationVolume $resource
 */
class NotificationVolumeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'from'    => $this->resource->from->toDateString(),
            'to'      => $this->resource->to->toDateString(),
            'type'    => $this->resource->type?->value,
            'days'    => array_map(static fn(NotificationVolumeFigures $day): NotificationVolumeFiguresResource => new NotificationVolumeFiguresResource($day), $this->resource->days),
            'totals'  => new NotificationVolumeFiguresResource($this->resource->totals),
            'max_day' => $this->resource->maxDay === null ? null : new NotificationVolumeFiguresResource($this->resource->maxDay),
        ];
    }
}
