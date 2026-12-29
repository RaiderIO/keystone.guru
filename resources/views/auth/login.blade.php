@extends('layouts.sitepage', ['title' => __('view_auth.login.title'), 'showAds' => false])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_auth.login.title'),
        'description' => __('view_auth.login.linkpreview_description'),
    ])
@endsection

@section('content')
    <div class="pt-4">
        @include('common.forms.login', ['pageHeading' => true])
    </div>
@endsection
