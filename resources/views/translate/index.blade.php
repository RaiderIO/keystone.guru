<?php

use Illuminate\Support\Collection;

/**
 * @var Collection<string, string> $locales
 */
?>
@extends('layouts.sitepage', [
    'title' => __('view_translate.index.title'),
])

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
            <a class="list-group-item list-group-item-action" href="{{ route('translate.locale', ['locale' => $locale]) }}">
                {{ $localeName }}
            </a>
        @endforeach
    </div>
@endsection
