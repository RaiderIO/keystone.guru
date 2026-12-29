@extends('layouts.sitepage', ['title' => __('view_auth.register.title'), 'showAds' => false])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_auth.register.title'),
        'description' => __('view_auth.register.linkpreview_description'),
    ])
@endsection

@section('header-title', __('view_auth.register.header'))
@section('content')
    @include('common.forms.register')
@endsection
