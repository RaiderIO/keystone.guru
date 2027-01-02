<?php

use App\Service\Translation\Dtos\TranslationProgress;
use Illuminate\Support\Collection;

/**
 * @var Collection<string, string>              $locales
 * @var Collection<string, TranslationProgress> $progress
 */
?>
@extends('layouts.sitepage', [
    'title' => __('view_translate.index.title'),
])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_translate.index.title'),
        'description' => __('view_translate.index.linkpreview_description'),
    ])
@endsection

@section('header-title')
    {{ __('view_translate.index.header') }}
@endsection

@section('content')
    <p class="text-body-secondary">
        {{ __('view_translate.index.description') }}
    </p>
    <p>
        {{ __('view_translate.index.choose') }}
    </p>

    <div class="translate_locales list-group">
        @foreach($locales as $locale => $localeName)
            <a class="translate_locale list-group-item list-group-item-action"
               href="{{ route('translate.locale', ['locale' => $locale]) }}">
                <div class="row align-items-center g-2">
                    <div class="col-12 col-md-4 d-flex align-items-center gap-2">
                        @include('vendor.language.flag', ['code' => $locale, 'name' => ''])
                        <span lang="{{ str_replace('_', '-', $locale) }}">{{ $localeName }}</span>
                    </div>
                    @if(($progress[$locale] ?? null)?->total > 0)
                        <div class="col-12 col-md-8">
                            @include('translate.progress', ['progress' => $progress[$locale]])
                        </div>
                    @endif
                </div>
            </a>
        @endforeach
    </div>
@endsection
