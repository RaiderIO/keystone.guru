<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Translation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Translation\APITranslationSuggestionIndexRequest;
use App\Http\Resources\Translation\TranslationSuggestionEnvelopeResource;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;

/**
 * Read-only export of the translations users suggested, so they can be pulled into a checkout's lang files.
 */
class APITranslationSuggestionController extends Controller
{
    /**
     * @OA\Get(
     *     operationId="getTranslationSuggestions",
     *     path="/api/v1/translation-suggestions",
     *     summary="Translation suggestions in ascending id order, one page at a time",
     *     tags={"Translation"},
     *
     *     @OA\Parameter(name="project", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(name="after_id", in="query", required=false, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Successful operation; `deployment` is the answering deployment's app type, which the pull cursor records"),
     *     @OA\Response(response=403, description="Not an admin or AI agent"),
     * )
     */
    public function index(
        APITranslationSuggestionIndexRequest     $request,
        TranslationSuggestionRepositoryInterface $translationSuggestionRepository,
    ): TranslationSuggestionEnvelopeResource {
        return new TranslationSuggestionEnvelopeResource($translationSuggestionRepository->getAfterId(
            $request->getAfterId(),
            $request->getProject(),
            (int)config('keystoneguru.translations.pull_page_size'),
        ));
    }
}
