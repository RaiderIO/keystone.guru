<?php

use App\Models\Translation\TranslationSuggestion;
use App\Service\Translation\Dtos\TranslatableString;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @var string                                       $locale
 * @var string                                       $localeName
 * @var string                                       $group
 * @var string|null                                  $search
 * @var LengthAwarePaginator<string, TranslatableString> $strings
 * @var Collection<string, TranslationSuggestion>    $ownSuggestions
 */
?>
@extends('layouts.sitepage', [
    'title'             => __('view_translate.group.title', ['group' => $group, 'language' => $localeName]),
    'breadcrumbsParams' => [$locale, $localeName, $group],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_translate.group.title', ['group' => $group, 'language' => $localeName]),
        'description' => __('view_translate.group.linkpreview_description', ['group' => $group, 'language' => $localeName]),
    ])
@endsection

@section('header-title')
    {{ __('view_translate.group.header', ['group' => $group, 'language' => $localeName]) }}
@endsection

@section('content')
    <form method="GET" action="{{ route('translate.group', ['locale' => $locale, 'group' => $group]) }}"
          class="row g-2 mb-4" role="search">
        <div class="col-12 col-md-8 col-lg-6">
            <label for="translate_search" class="visually-hidden">
                {{ __('view_translate.group.search_label') }}
            </label>
            <div class="input-group">
                <input type="search" id="translate_search" name="search" class="form-control" maxlength="100"
                       value="{{ $search }}" placeholder="{{ __('view_translate.group.search_placeholder') }}"/>
                <button type="submit" class="btn btn-primary">
                    {{ __('view_translate.group.search_submit') }}
                </button>
            </div>
            @include('common.forms.form-error', ['key' => 'search'])
        </div>
    </form>

    @if($strings->isEmpty())
        <p class="text-body-secondary">
            {{ $search !== null
                ? __('view_translate.group.empty_for_search', ['search' => $search])
                : __('view_translate.group.empty') }}
        </p>
    @else
        @foreach($strings as $string)
            <?php
            /** @var TranslatableString $string */
            $ownSuggestion = $ownSuggestions->get($string->key);
            $isResubmitted = old('key') === $string->key;
            ?>
            <div class="translate_string card mb-3" id="{{ $string->anchor() }}">
                <div class="card-body">
                    <div class="translate_string_key small text-body-secondary font-monospace mb-2">
                        {{ $string->key }}
                    </div>
                    <div class="row g-3">
                        <div class="col-12 col-lg-6">
                            <div class="small text-body-secondary">{{ __('view_translate.group.english') }}</div>
                            <div class="translate_string_source" lang="en">{{ $string->source }}</div>
                        </div>
                        <div class="col-12 col-lg-6">
                            <div class="small text-body-secondary">
                                {{ __('view_translate.group.current') }}
                                @if($string->translation !== '')
                                    <span class="badge text-bg-success">{{ __('view_translate.group.current_human') }}</span>
                                @elseif($string->aiTranslation !== '')
                                    <span class="badge text-bg-info">{{ __('view_translate.group.current_ai') }}</span>
                                @endif
                            </div>
                            @if($string->currentTranslation() !== '')
                                <div class="translate_string_current">{{ $string->currentTranslation() }}</div>
                            @else
                                <div class="translate_string_current text-body-secondary">
                                    {{ __('view_translate.group.current_none') }}
                                </div>
                            @endif
                        </div>
                    </div>

                    @auth
                        <form method="POST" action="{{ route('translate.suggestion.store') }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $locale }}"/>
                            <input type="hidden" name="key" value="{{ $string->key }}"/>
                            <label for="suggestion_{{ $string->anchor() }}" class="form-label small text-body-secondary">
                                {{ __('view_translate.group.suggestion_label') }}
                            </label>
                            <div class="input-group">
                                <textarea id="suggestion_{{ $string->anchor() }}" name="suggestion" rows="2"
                                          class="form-control" required
                                          maxlength="{{ config('keystoneguru.translations.max_suggestion_length') }}"
                                >{{ $isResubmitted ? old('suggestion') : $ownSuggestion?->suggestion }}</textarea>
                                <button type="submit" class="btn btn-primary">
                                    {{ __('view_translate.group.suggestion_submit') }}
                                </button>
                            </div>
                            @if($isResubmitted)
                                @include('common.forms.form-error', ['key' => 'suggestion'])
                                @include('common.forms.form-error', ['key' => 'key'])
                                @include('common.forms.form-error', ['key' => 'locale'])
                            @elseif($ownSuggestion !== null)
                                <div class="translate_string_pending form-text">
                                    {{ __('view_translate.group.suggestion_pending', ['date' => $ownSuggestion->created_at->toFormattedDateString()]) }}
                                </div>
                            @endif
                        </form>
                    @endauth
                </div>
            </div>
        @endforeach

        @guest
            <p>
                <a class="btn btn-primary" href="#" data-bs-toggle="modal" data-bs-target="#login_modal">
                    {{ __('view_translate.group.login') }}
                </a>
            </p>
        @endguest

        <div class="mt-4">
            {{ $strings->links() }}
        </div>
    @endif
@endsection
