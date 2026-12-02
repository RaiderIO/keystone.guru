<?php

namespace App\Http\Resources\Translation;

use App\Models\Translation\TranslationSuggestion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Override;

class TranslationSuggestionEnvelopeResource extends ResourceCollection
{
    /**
     * @return array{data: array<int, TranslationSuggestionResource>}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(
                static fn(TranslationSuggestion $translationSuggestion) => new TranslationSuggestionResource($translationSuggestion),
            )->values()->all(),
        ];
    }
}
