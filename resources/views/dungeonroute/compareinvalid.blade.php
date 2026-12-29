<?php
/**
 * @var list<string> $messages
 */
?>
@extends('layouts.sitepage', [
    'showLegalModal' => false,
    'isErrorPage' => true,
    'title' => __('view_dungeonroute.compareinvalid.title'),
])

@section('content')
    <div class="row">
        <div class="col">
            <h1 class="h3">{{ __('view_dungeonroute.compareinvalid.title') }}</h1>
            <p>{{ __('view_dungeonroute.compareinvalid.explain') }}</p>
            <ul id="dungeonroute_compare_invalid_messages">
                @foreach($messages as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection
