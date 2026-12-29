@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.userreport.list.title')])

@section('header-title')
    {{ __('view_admin.userreport.list.header') }}
@endsection

<?php

use App\Models\UserReport;
use Illuminate\Support\Collection;

/** @var Collection<int, UserReport> $models */
// eager load the classification
//dd($models);
?>

@include('common.general.inline', ['path' => 'admin/userreport/list', 'options' => [
    'tableSelector' => '#admin_user_reports_table',
    'statusUrl' => route('ajax.userreport.status', ['userreport' => ':id']),
]])

@section('content')
    <table id="admin_user_reports_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="5%">{{ __('view_admin.userreport.list.table_header_id') }}</th>
            <th width="10%">{{ __('view_admin.userreport.list.table_header_author_name') }}</th>
            <th width="10%">{{ __('view_admin.userreport.list.table_header_category') }}</th>
            <th width="40%">{{ __('view_admin.userreport.list.table_header_message') }}</th>
            <th width="10%">{{ __('view_admin.userreport.list.table_header_contact_at') }}</th>
            <th width="10%">{{ __('view_admin.userreport.list.table_header_create_at') }}</th>
            <th width="15%">{{ __('view_admin.userreport.list.table_header_actions') }}</th>
        </tr>
        </thead>

        <tbody>
        @foreach ($models as $report)
                <?php /** @var UserReport $user */ ?>
            <tr>
                <td>{{ $report->id }}</td>
                <td>{{ $report->user->name }}</td>
                <td>
                    <span data-bs-toggle="tooltip" data-bs-placement="right"
                          title="{{ isset($report->model) ? json_encode($report->model->toArray(), JSON_PRETTY_PRINT) : '' }}">{{ $report->category }}
                    </span>
                </td>
                <td>{{ $report->message }}</td>
                <td>{{ $report->contact_ok ? $report->user->email : '-' }}</td>
                <td>{{ $report->created_at }}</td>
                <td>
                    <button class="btn btn-success mark_as_handled_btn" data-id="{{$report->id}}">
                        <i class="fas fa-check-circle"></i> {{ __('view_admin.userreport.list.handled') }}
                    </button>
                </td>
            </tr>
        @endforeach
        </tbody>

    </table>
@endsection
