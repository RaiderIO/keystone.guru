<?php

namespace App\Http\Controllers;

use App\Http\Requests\Translation\TranslationGroupFormRequest;
use App\Http\Requests\Translation\TranslationSuggestionFormRequest;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TranslationController extends Controller
{
    public function index(TranslationCatalogServiceInterface $translationCatalogService): View
    {
        return view('translate.index', [
            'locales'  => $translationCatalogService->getLocales(),
            'progress' => $translationCatalogService->getLocaleProgress(),
        ]);
    }

    public function locale(TranslationCatalogServiceInterface $translationCatalogService, string $locale): View
    {
        $locales = $translationCatalogService->getLocales();
        abort_unless($locales->has($locale), 404);

        return view('translate.locale', [
            'locale'     => $locale,
            'localeName' => $locales->get($locale),
            'groups'     => $translationCatalogService->getGroups(),
            'progress'   => $translationCatalogService->getGroupProgress($locale),
        ]);
    }

    /**
     * The strings of one group, with the visitor's own latest suggestion filled in for each.
     */
    public function group(
        TranslationGroupFormRequest              $request,
        TranslationCatalogServiceInterface       $translationCatalogService,
        TranslationSuggestionRepositoryInterface $translationSuggestionRepository,
        string                                   $locale,
        string                                   $group,
    ): View {
        $locales = $translationCatalogService->getLocales();
        abort_unless($locales->has($locale) && $translationCatalogService->getGroups()->contains($group), 404);

        $search  = $request->search();
        $strings = $translationCatalogService->getStrings($locale, $group);
        if ($search !== null) {
            $strings = $strings->filter(static fn(TranslatableString $string) => Str::contains(
                implode("\n", [$string->key, $string->source, $string->currentTranslation()]),
                $search,
                true,
            ));
        }

        $perPage = (int)config('keystoneguru.translations.strings_per_page');
        $page    = $strings->forPage($request->page(), $perPage);

        $user = Auth::user();

        return view('translate.group', [
            'locale'     => $locale,
            'localeName' => $locales->get($locale),
            'group'      => $group,
            'search'     => $search,
            'strings'    => new LengthAwarePaginator($page, $strings->count(), $perPage, $request->page(), [
                'path'  => route('translate.group', ['locale' => $locale, 'group' => $group]),
                'query' => array_filter(['search' => $search]),
            ]),
            'ownSuggestions' => $user === null ? collect() : $translationSuggestionRepository->getLatestByUserForKeys(
                $user->id,
                $translationCatalogService->getProject(),
                $locale,
                $page->keys()->all(),
            ),
        ]);
    }

    public function store(
        TranslationSuggestionFormRequest         $request,
        TranslationCatalogServiceInterface       $translationCatalogService,
        TranslationSuggestionRepositoryInterface $translationSuggestionRepository,
    ): RedirectResponse {
        $translatableString = $request->translatableString();
        $locale             = $request->validated('locale');
        $suggestion         = $request->validated('suggestion');
        $project            = $translationCatalogService->getProject();
        $userId             = (int)Auth::id();

        $latest = $translationSuggestionRepository
            ->getLatestByUserForKeys($userId, $project, $locale, [$translatableString->key])
            ->get($translatableString->key);

        if ($latest?->suggestion !== $suggestion) {
            $translationSuggestionRepository->create([
                'project'    => $project,
                'locale'     => $locale,
                'key'        => $translatableString->key,
                'source'     => $translatableString->source,
                'suggestion' => $suggestion,
                'user_id'    => $userId,
            ]);
        }

        Session::flash('status', __('controller.translation.flash.suggestion_saved'));

        return redirect()->back()->withFragment($translatableString->anchor());
    }
}
