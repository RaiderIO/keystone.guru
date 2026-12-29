<?php
    use App\Models\Npc\Npc;
    use Illuminate\Support\Collection;
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.npc.list.title')])

@section('header-title')
    {{ __('view_admin.npc.list.header') }}
@endsection
@section('header-addition')
    <a href="{{ route('admin.npc.new') }}" class="btn btn-success" role="button">
        <i class="fas fa-plus"></i> {{ __('view_admin.npc.list.create_npc') }}
    </a>
@endsection

<?php
/** @var  Collection<int, Npc> $models */
// eager load the classification
?>

@include('common.general.inline', ['path' => 'admin/npc/list', 'options' => [
    'tableSelector' => '#admin_npc_table',
    'listUrl' => route('ajax.admin.npc.list'),
]])

@section('content')
    <table id="admin_npc_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="10%">{{ __('view_admin.npc.list.table_header_id') }}</th>
            <th width="25%">{{ __('view_admin.npc.list.table_header_name') }}</th>
            <th width="25%">{{ __('view_admin.npc.list.table_header_dungeon') }}</th>
            <th width="10%">{{ __('view_admin.npc.list.table_header_enemy_forces') }}</th>
            <th width="10%">{{ __('view_admin.npc.list.table_header_enemy_count') }}</th>
            <th width="10%">{{ __('view_admin.npc.list.table_header_classification') }}</th>
            <th width="10%">{{ __('view_admin.npc.list.table_header_actions') }}</th>
        </tr>
        </thead>
    </table>
@endsection
