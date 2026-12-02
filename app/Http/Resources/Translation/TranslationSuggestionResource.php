<?php

namespace App\Http\Resources\Translation;

use App\Models\Translation\TranslationSuggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Expects `user` loaded.
 *
 * @property TranslationSuggestion $resource
 */
class TranslationSuggestionResource extends JsonResource
{
    /**
     * @return array{
     *     id: int,
     *     project: string,
     *     locale: string,
     *     key: string,
     *     source: string,
     *     suggestion: string,
     *     author: array{id: int, name: string|null},
     *     created_at: string
     * }
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->resource->id,
            'project'    => $this->resource->project,
            'locale'     => $this->resource->locale,
            'key'        => $this->resource->key,
            'source'     => $this->resource->source,
            'suggestion' => $this->resource->suggestion,
            'author'     => [
                'id'   => $this->resource->user_id,
                'name' => $this->resource->user?->name,
            ],
            'created_at' => $this->resource->created_at->toIso8601String(),
        ];
    }
}
