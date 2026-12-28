<?php

namespace App\Http\Resources\KillZone;

use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Spell\Spell;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Override;

/**
 * @OA\Schema(schema="Pull")
 * @OA\Property(type="string",property="description",example="Pull description, if any",nullable=true)
 * @OA\Property(type="boolean",property="chained",example=false,description="Whether this pull is started before the previous pull dies. Always false for the first pull.")
 * @OA\Property(type="array",property="spells",@OA\Items(type="integer",example="403631"))
 * @OA\Property(
 *     property="enemies",
 *     type="array",
 *     @OA\Items(ref="#/components/schemas/PullEnemy")
 * )
 * @mixin KillZone
 */
class KillZoneResource extends JsonResource
{
    /**
     * @param Collection<int, KillZone> $killZones Every pull of the route.
     */
    public function __construct(KillZone $killZone, private readonly Collection $killZones)
    {
        parent::__construct($killZone);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'description' => $this->description,
            'chained'     => $this->isEffectivelyChained($this->killZones),
            'spells'      => $this->spells->map(fn(Spell $spell) => $spell->id)->toArray(),
            'enemies'     => $this->killZoneEnemies->map(fn(KillZoneEnemy $enemy) => new KillZoneEnemyResource($enemy, $this->dungeonRoute->getMappingVersionOrFail()))->toArray(),
        ];
    }
}
