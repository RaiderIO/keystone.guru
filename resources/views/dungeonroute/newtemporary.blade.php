@extends('layouts.sitepage', ['wide' => false, 'title' => __('view_dungeonroute.newtemporary.title')])

@section('linkpreview')
    @include('common.general.linkpreview', [
        'title' => __('view_dungeonroute.newtemporary.title'),
        'description' => __('view_dungeonroute.newtemporary.linkpreview_description', ['hours' => config('keystoneguru.sandbox_dungeon_route_expires_hours')]),
    ])
@endsection
@section('header-title', __('view_dungeonroute.newtemporary.header'))

@section('content')
    @include('common.forms.createroutetemporary')
@endsection

