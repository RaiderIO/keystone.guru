<?php

namespace App\Http\Resources\Team;

use App\Service\Team\Dtos\TeamAssignedRouteContinuationResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property TeamAssignedRouteContinuationResult $resource
 */
class TeamAssignedRouteContinuationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $loss = $this->resource->loss;

        return [
            ...new TeamAssignedRouteResource($this->resource->assignedRoute)->toArray($request),
            'loss' => $loss === null ? null : [
                'original_enemy_count'             => $loss->originalEnemyCount,
                'enemy_count'                      => $loss->enemyCount,
                'original_enemy_forces_percentage' => $loss->originalEnemyForcesPercentage,
                'enemy_forces_percentage'          => $loss->enemyForcesPercentage,
                'edit_url'                         => $loss->copy->getEditUrl(),
            ],
        ];
    }
}
