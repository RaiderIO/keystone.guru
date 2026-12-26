<?php

namespace App\Http\Resources\Team;

use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An agreed route together with the levels it answers for: `level_min` and `level_max` are what was agreed on, the
 * covered levels leave out those where the lineup has a route of its own.
 *
 * @property TeamAgreedRouteCoverage $resource
 */
class TeamAgreedRouteCoverageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...new TeamAgreedRouteResource($this->resource->agreedRoute)->toArray($request),
            'covered_level_min' => $this->resource->levels->min,
            'covered_level_max' => $this->resource->levels->max,
        ];
    }
}
