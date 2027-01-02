@extends('layouts.sitepage', [
    'showLegalModal' => false,
    'isErrorPage' => true,
    'title' => $title
])

@section('title', $title)

@section('content')
    <div class="row">
        <div class="h1 text-center col" style="font-size: 10rem">
            {{ $code }}
        </div>
    </div>
    <hr>
    <div class="row">
        <h1 class="h3 text-center col">
            {{ $message }}
        </h1>
    </div>
@endsection