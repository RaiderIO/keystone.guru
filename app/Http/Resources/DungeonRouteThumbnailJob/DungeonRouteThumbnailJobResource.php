<?php

namespace App\Http\Resources\DungeonRouteThumbnailJob;

use App\Jobs\Enums\QueueName;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Queue;
use Override;

/**
 * @OA\Schema(schema="RouteThumbnailJob")
 * @OA\Property(type="integer", property="id", example="69")
 * @OA\Property(type="string", property="publicKey", example="MS4cR1S")
 * @OA\Property(
 *     type="integer",
 *     property="floorIndex",
 *     example="1",
 *     description="If the dungeon supports combined floors, the highest floor_index represents the floor with all combined floors."
 * )
 * @OA\Property(type="integer", property="status", enum={"queued", "completed", "expired", "error"})
 * @OA\Property(type="integer", property="viewportWidth", example="900")
 * @OA\Property(type="integer", property="viewportHeight", example="600")
 * @OA\Property(type="integer", property="imageWidth", example="900")
 * @OA\Property(type="integer", property="imageHeight", example="600")
 * @OA\Property(type="number", format="float", property="zoomLevel", example="2.2")
 * @OA\Property(type="integer", property="quality", example="90")
 * @OA\Property(type="integer", property="queueSize", example="493")
 * @OA\Property(type="string", property="estimatedCompletion", example="2024-01-25T20:22:14.000000Z")
 * @OA\Property(type="string", property="expiresAt", example="2025-01-25T20:22:14.000000Z")
 * @OA\Property(ref="#/components/schemas/RouteThumbnailJobLinks", property="links")
 *
 * @mixin DungeonRouteThumbnailJob
 */
class DungeonRouteThumbnailJobResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $queueSize = Queue::size(QueueName::ThumbnailApi->queueName());

        $isCompleted = $this->status === DungeonRouteThumbnailJobStatus::Completed;

        return [
            'id'                  => $this->id,
            'publicKey'           => $this->dungeonRoute->public_key,
            'floorIndex'          => $this->floor->index,
            'status'              => $this->status->value,
            'viewportWidth'       => $this->viewport_width ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.viewport_width'),
            'viewportHeight'      => $this->viewport_height ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.viewport_height'),
            'imageWidth'          => $this->image_width ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.image_width'),
            'imageHeight'         => $this->image_height ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.image_height'),
            'zoomLevel'           => $this->zoom_level ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.zoom_level'),
            'quality'             => $this->quality ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.quality'),
            'queueSize'           => $queueSize,
            'estimatedCompletion' => $isCompleted ? null : $this->created_at->addSeconds($queueSize * config('keystoneguru.api.dungeon_route.thumbnail.estimated_generation_time_seconds')),
            'expiresAt'           => $this->created_at->addSeconds(config('keystoneguru.api.dungeon_route.thumbnail.expiration_time_seconds')),
            'links'               => new DungeonRouteThumbnailJobLinksResource($this),
        ];
    }
}
