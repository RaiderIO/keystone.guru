<?php

namespace App\Http\Resources\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;
use Override;

/**
 * @OA\Schema(schema="DungeonRouteSummaryEnvelope")
 * @OA\Property(property="data",type="array",@OA\Items(ref="#/components/schemas/DungeonRouteSummary"))
 *
 * @since 30/07/2023
 */
class DungeonRouteSummaryEnvelopeResource extends ResourceCollection
{
    /** @var Collection<int, mixed> Always set by the ResourceCollection constructor */
    public $collection;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(
                static fn(DungeonRoute $dungeonRoute) => new DungeonRouteSummaryResource($dungeonRoute),
            )->toArray(),
        ];
    }
}
