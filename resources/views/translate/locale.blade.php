<?php

use App\Service\Translation\Dtos\TranslationProgress;
use Illuminate\Support\Collection;

/**
 * @var string                                  $locale
 * @var string                                  $localeName
 * @var Collection<int, string>                 $groups
 * @var Collection<string, TranslationProgress> $progress
 */
?>
@extends('layouts.sitepage', [
    'title'             => __('view_translate.locale.title', ['language' => $localeName]),
    'breadcrumbsParams' => [$locale, $localeName],
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_translate.locale.title', ['language' => $localeName]),
        'description' => __('view_translate.locale.linkpreview_description', ['language' => $localeName]),
    ])
@endsection

@section('header-title')
    {{ __('view_translate.locale.header', ['language' => $localeName]) }}
@endsection

@section('content')
    <p class="text-body-secondary">
        {{ __('view_translate.locale.description') }}
    </p>

    <div class="translate_groups list-group">
        @foreach($groups as $group)
            <a class="translate_group list-group-item list-group-item-action"
               href="{{ route('translate.group', ['locale' => $locale, 'group' => $group]) }}">
                <div class="row align-items-center g-2">
                    <div class="col-12 col-md-4">{{ $group }}</div>
                    @if(($progress[$group] ?? null)?->total > 0)
                        <div class="col-12 col-md-8">
                            @include('translate.progress', ['progress' => $progress[$group]])
                        </div>
                    @endif
                </div>
            </a>
        @endforeach
    </div>
@endsection
