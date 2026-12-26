@extends('layouts.sitepage', ['wide' => false, 'title' => __('view_dungeonroute.new.title')])

@section('header-title', __('view_dungeonroute.new.title'))

@section('content')
    {{-- The create route modal, with its own prefix, can be opened on this page too --}}
    @include('common.modal.createroute', ['idPrefix' => ''])
@endsection

