<?php

use Illuminate\Support\Collection;

/**
 * @var string                  $locale
 * @var string                  $localeName
 * @var Collection<int, string> $groups
 */
?>
@extends('layouts.sitepage', [
    'title'             => __('view_translate.locale.title', ['language' => $localeName]),
    'breadcrumbsParams' => [$locale, $localeName],
])

@section('header-title')
    {{ __('view_translate.locale.header', ['language' => $localeName]) }}
@endsection

@section('content')
    <p class="text-body-secondary">
        {{ __('view_translate.locale.description') }}
    </p>

    <div class="translate_groups list-group">
        @foreach($groups as $group)
            <a class="list-group-item list-group-item-action"
               href="{{ route('translate.group', ['locale' => $locale, 'group' => $group]) }}">
                {{ $group }}
            </a>
        @endforeach
    </div>
@endsection
