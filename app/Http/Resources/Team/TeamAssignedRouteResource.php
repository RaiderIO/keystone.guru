<?php

namespace App\Http\Resources\Team;

use App\Models\Team\TeamAssignedRoute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property TeamAssignedRoute $resource
 */
class TeamAssignedRouteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->resource->id,
            'team_lineup_id'  => $this->resource->team_lineup_id,
            'is_team_default' => $this->resource->isTeamDefault(),
            'dungeon_id'      => $this->resource->dungeon_id,
            'level_min'       => $this->resource->level_min,
            'level_max'       => $this->resource->level_max,
            'dungeon_route'   => [
                'public_key' => $this->resource->dungeonRoute->public_key,
                'title'      => $this->resource->dungeonRoute->title,
            ],
        ];
    }
}
