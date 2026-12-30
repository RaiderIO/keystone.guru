<?php
/**
 * @var string|null $messageBanner
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.messagebanner.set.title')])

@section('header-title', __('view_admin.tools.messagebanner.set.header'))

@section('content')
    {{ html()->form('POST', route('admin.tools.messagebanner.set.submit'))->open() }}
    <div class="mb-3">
        {{ html()->label(__('view_admin.tools.messagebanner.set.message'), 'message') }}
        {{ html()->textarea('message', $messageBanner ?? '')->class('form-control')->attribute('aria-describedby', 'message_hint') }}
        <div id="message_hint" class="form-text">{{ __('view_admin.tools.messagebanner.set.message_hint') }}</div>
    </div>
    <div class="mb-3">
        {{ html()->input('submit')->value(__('view_admin.tools.messagebanner.set.submit'))->class('btn btn-primary col-md-auto') }}
        <div class="col-md">

        </div>
    </div>
    {{ html()->form()->close() }}
@endsection
