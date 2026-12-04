<?php

namespace App\Http\Resources\Translation;

use App\Models\Translation\TranslationSuggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;
use Override;

class TranslationSuggestionEnvelopeResource extends ResourceCollection
{
    /** @var Collection<int, mixed> Always set by the ResourceCollection constructor */
    public $collection;

    /**
     * @return array{deployment: string, data: array<int, TranslationSuggestionResource>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'deployment' => (string)config('app.type'),
            'data'       => $this->collection->map(
                static fn(TranslationSuggestion $translationSuggestion) => new TranslationSuggestionResource($translationSuggestion),
            )->values()->all(),
        ];
    }
}
