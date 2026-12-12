<?php

namespace App\Http\Requests\Api\V1\Route;

use App\Http\Requests\Api\V1\APIFormRequest;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use Illuminate\Support\Facades\Gate;

/**
 * A thumbnail job, visible to whoever may view the route it renders.
 */
class DungeonRouteThumbnailJobRequest extends APIFormRequest
{
    public function authorize(): bool
    {
        /** @var DungeonRouteThumbnailJob $dungeonRouteThumbnailJob */
        $dungeonRouteThumbnailJob = $this->route('dungeonRouteThumbnailJob');

        return Gate::forUser($this->user())->allows('view', $dungeonRouteThumbnailJob->dungeonRoute);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    protected function getRequestDtoClass(): ?string
    {
        return null;
    }
}
