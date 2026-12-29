<?php

namespace App\Http\Resources\Team;

use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property TeamLineup $resource
 */
class TeamLineupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->resource->id,
            'name'    => $this->resource->name,
            'version' => $this->resource->getVersion(),
            'slots'   => $this->resource->slots->map(static fn(TeamLineupSlot $slot): array => [
                'position'                          => $slot->position,
                'character_class_id'                => $slot->character_class_id,
                'character_class_specialization_id' => $slot->character_class_specialization_id,
                'user_id'                           => $slot->user_id,
            ])->all(),
        ];
    }
}
