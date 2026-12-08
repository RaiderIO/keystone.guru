<?php

namespace App\Http\Resources\DungeonRouteThumbnailJob;

use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @OA\Schema(schema="RouteThumbnailJobLinks")
 * @OA\Property(type="string",property="status",example="https://keystone.guru/api/v1/thumbnailJob/1")
 * @OA\Property(type="string",property="result",example="https://uploads.keystone.guru/thumbnails_custom/MS4cR1S/1.jpg")
 *
 * @mixin DungeonRouteThumbnailJob
 */
class DungeonRouteThumbnailJobLinksResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $isCompleted = $this->status === DungeonRouteThumbnailJobStatus::Completed;

        return [
            'status' => route('api.v1.thumbnailjob.show', ['dungeonRouteThumbnailJob' => $this]),
            'result' => $isCompleted ? $this->file?->getURL() : null,
        ];
    }
}
