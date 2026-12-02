<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsTranslationSuggestionIndexRequest;
use App\Models\Translation\Enums\TranslationSuggestionStatus;
use App\Models\Translation\TranslationSuggestion;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use App\Service\Translation\Dtos\ReviewedTranslationSuggestion;
use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Session;

class AdminToolsTranslationSuggestionController extends Controller
{
    private const int PER_PAGE = 50;

    public function index(
        AdminToolsTranslationSuggestionIndexRequest $request,
        TranslationCatalogServiceInterface          $translationCatalogService,
        TranslationSuggestionRepositoryInterface    $translationSuggestionRepository,
    ): View {
        $status       = $request->status();
        $lastPulledId = $translationCatalogService->getLastPulledSuggestionId();

        /** @var array<string, Collection<string, TranslatableString>> $stringsByLocaleAndGroup */
        $stringsByLocaleAndGroup = [];

        $reviewedSuggestions = $translationSuggestionRepository
            ->getNewestFirst($translationCatalogService->getProject(), $request->locale(), $request->group())
            ->map(static function (TranslationSuggestion $suggestion) use ($translationCatalogService, $lastPulledId, &$stringsByLocaleAndGroup) {
                $group    = Str::before($suggestion->key, '.');
                $cacheKey = sprintf('%s|%s', $suggestion->locale, $group);

                $stringsByLocaleAndGroup[$cacheKey] ??= $translationCatalogService->getStrings($suggestion->locale, $group);
                $translatableString = $stringsByLocaleAndGroup[$cacheKey]->get($suggestion->key);

                return new ReviewedTranslationSuggestion(
                    $suggestion,
                    $translatableString,
                    match (true) {
                        $suggestion->id <= $lastPulledId                     => TranslationSuggestionStatus::Pulled,
                        $translatableString?->source !== $suggestion->source => TranslationSuggestionStatus::Outdated,
                        default                                              => TranslationSuggestionStatus::Pending,
                    },
                );
            })
            ->when($status !== null, static fn(Collection $reviewed) => $reviewed->filter(
                static fn(ReviewedTranslationSuggestion $reviewedSuggestion) => $reviewedSuggestion->status === $status,
            ))
            ->values();

        $filters = array_filter([
            'locale' => $request->locale(),
            'group'  => $request->group(),
            'status' => $status?->value,
        ]);

        return view('admin.tools.translation.suggestions', [
            'locales'             => $translationCatalogService->getLocales(),
            'groups'              => $translationCatalogService->getGroups(),
            'statuses'            => TranslationSuggestionStatus::cases(),
            'filters'             => $filters,
            'reviewedSuggestions' => new LengthAwarePaginator(
                $reviewedSuggestions->forPage($request->page(), self::PER_PAGE),
                $reviewedSuggestions->count(),
                self::PER_PAGE,
                $request->page(),
                [
                    'path'  => route('admin.tools.translation.suggestions.view'),
                    'query' => $filters,
                ],
            ),
        ]);
    }

    public function destroy(
        TranslationSuggestion                    $translationSuggestion,
        TranslationSuggestionRepositoryInterface $translationSuggestionRepository,
    ): RedirectResponse {
        $translationSuggestionRepository->delete($translationSuggestion);

        Session::flash('status', __('controller.admintools.flash.translation_suggestion_deleted'));

        return redirect()->back(fallback: route('admin.tools.translation.suggestions.view'));
    }
}
