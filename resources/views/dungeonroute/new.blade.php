@extends('layouts.sitepage', ['wide' => false, 'title' => __('view_dungeonroute.new.title')])

@section('header-title', __('view_dungeonroute.new.title'))

@section('content')
    @include('common.modal.createroute')
@endsection

