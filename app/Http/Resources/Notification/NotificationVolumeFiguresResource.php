<?php

namespace App\Http\Resources\Notification;

use App\Service\Notification\Dtos\NotificationVolumeFigures;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One day and type's notification volume, or a sum of them.
 *
 * `global_audience` is an estimate: it counts the users registered today (in the message's game version when it
 * is scoped to one), not those that existed when the message went out. `reads` counts read deliveries plus the
 * read markers of site-wide messages; a user who cleared a site-wide message with "mark all as read" writes no
 * marker and is not counted.
 *
 * Every figure counts the rows that still exist: the notification prune deletes read deliveries after
 * `notifications.read_retention_days`, unread ones after `notifications.unread_retention_days`, and expired
 * messages with all their rows, so a day older than the read retention undercounts deliveries, reads and the
 * email upper bound.
 *
 * @property NotificationVolumeFigures $resource
 */
class NotificationVolumeFiguresResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...($this->resource->date === null ? [] : ['date' => $this->resource->date]),
            ...($this->resource->type === null ? [] : ['type' => $this->resource->type]),
            'targeted_messages'   => $this->resource->targetedMessages,
            'targeted_deliveries' => $this->resource->targetedDeliveries,
            'global_messages'     => $this->resource->globalMessages,
            'global_audience'     => $this->resource->globalAudience,
            'reads'               => $this->resource->reads,
            'email_upper_bound'   => $this->resource->emailUpperBound(),
        ];
    }
}
