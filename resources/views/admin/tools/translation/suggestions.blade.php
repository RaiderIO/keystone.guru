<?php

use App\Models\Translation\Enums\TranslationSuggestionStatus;
use App\Service\Translation\Dtos\ReviewedTranslationSuggestion;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @var Collection<string, string>                               $locales
 * @var Collection<int, string>                                  $groups
 * @var array<int, TranslationSuggestionStatus>                  $statuses
 * @var array<string, string>                                    $filters
 * @var LengthAwarePaginator<int, ReviewedTranslationSuggestion> $reviewedSuggestions
 */

$statusBadgeClasses = [
    TranslationSuggestionStatus::Pending->value  => 'text-bg-warning',
    TranslationSuggestionStatus::Outdated->value => 'text-bg-danger',
    TranslationSuggestionStatus::Pulled->value   => 'text-bg-secondary',
];
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.translation.suggestions.title')])

@section('header-title', __('view_admin.tools.translation.suggestions.header'))

@section('content')
    <p class="text-muted">{{ __('view_admin.tools.translation.suggestions.description') }}</p>

    <form method="GET" action="{{ route('admin.tools.translation.suggestions.view') }}" class="mb-4">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="translation_suggestions_locale">{{ __('view_admin.tools.translation.suggestions.filter_locale') }}</label>
                <select class="form-select" id="translation_suggestions_locale" name="locale">
                    <option value="">{{ __('view_admin.tools.translation.suggestions.filter_all') }}</option>
                    @foreach($locales as $locale => $localeName)
                        <option value="{{ $locale }}" @selected(($filters['locale'] ?? null) === $locale)>{{ $localeName }} ({{ $locale }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="translation_suggestions_group">{{ __('view_admin.tools.translation.suggestions.filter_group') }}</label>
                <select class="form-select" id="translation_suggestions_group" name="group">
                    <option value="">{{ __('view_admin.tools.translation.suggestions.filter_all') }}</option>
                    @foreach($groups as $group)
                        <option value="{{ $group }}" @selected(($filters['group'] ?? null) === $group)>{{ $group }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="translation_suggestions_status">{{ __('view_admin.tools.translation.suggestions.filter_status') }}</label>
                <select class="form-select" id="translation_suggestions_status" name="status">
                    <option value="">{{ __('view_admin.tools.translation.suggestions.filter_all') }}</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>
                            {{ __(sprintf('view_admin.tools.translation.suggestions.status.%s', $status->value)) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> {{ __('view_admin.tools.translation.suggestions.filter_submit') }}
                </button>
            </div>
        </div>
    </form>

    @if($reviewedSuggestions->isEmpty())
        <div class="alert alert-success">
            <i class="fas fa-check"></i> {{ __('view_admin.tools.translation.suggestions.empty') }}
        </div>
    @else
        <table class="table table-sm table-striped">
            <thead>
            <tr>
                <th>{{ __('view_admin.tools.translation.suggestions.column_key') }}</th>
                <th>{{ __('view_admin.tools.translation.suggestions.column_source') }}</th>
                <th>{{ __('view_admin.tools.translation.suggestions.column_current') }}</th>
                <th>{{ __('view_admin.tools.translation.suggestions.column_suggestion') }}</th>
                <th>{{ __('view_admin.tools.translation.suggestions.column_author') }}</th>
                <th>{{ __('view_admin.tools.translation.suggestions.column_status') }}</th>
                <th class="text-end">{{ __('view_admin.tools.translation.suggestions.column_actions') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($reviewedSuggestions as $reviewedSuggestion)
                @php($suggestion = $reviewedSuggestion->suggestion)
                <tr data-translation-suggestion-id="{{ $suggestion->id }}" data-translation-suggestion-status="{{ $reviewedSuggestion->status->value }}">
                    <td>
                        <code>{{ $suggestion->key }}</code>
                        <small class="text-muted d-block">{{ $suggestion->locale }}</small>
                    </td>
                    <td>
                        {{ $reviewedSuggestion->translatableString?->source ?? $suggestion->source }}
                        @if($reviewedSuggestion->status === TranslationSuggestionStatus::Outdated)
                            <small class="text-muted d-block">
                                {{ __('view_admin.tools.translation.suggestions.source_at_submission') }}
                                {{ $suggestion->source }}
                            </small>
                        @endif
                    </td>
                    <td>{{ $reviewedSuggestion->translatableString?->currentTranslation() }}</td>
                    <td>{{ $suggestion->suggestion }}</td>
                    <td>
                        {{ $suggestion->user?->name ?? __('view_admin.tools.translation.suggestions.author_unknown') }}
                        <small class="text-muted d-block">{{ $suggestion->created_at }}</small>
                    </td>
                    <td>
                        <span class="badge {{ $statusBadgeClasses[$reviewedSuggestion->status->value] }} rounded-pill">
                            {{ __(sprintf('view_admin.tools.translation.suggestions.status.%s', $reviewedSuggestion->status->value)) }}
                        </span>
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-danger dropdown-toggle" data-bs-toggle="dropdown"
                                    aria-expanded="false">
                                <i class="fas fa-trash"></i> {{ __('view_admin.tools.translation.suggestions.delete') }}
                            </button>
                            <div class="dropdown-menu dropdown-menu-end p-2">
                                <form method="POST"
                                      action="{{ route('admin.tools.translation.suggestions.destroy', ['translationSuggestion' => $suggestion->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger text-nowrap">
                                        {{ __('view_admin.tools.translation.suggestions.confirm_delete') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        {{ $reviewedSuggestions->links() }}
    @endif
@endsection
