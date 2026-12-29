
<?php

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, PatreonBenefit> $allPatreonBenefits
 * @var Collection<int, Role>           $allRoles
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.user.list.title')])

@section('header-title')
    {{ __('view_admin.user.list.header') }}
@endsection

@include('common.general.inline', ['path' => 'admin/user/list', 'options' => [
    'tableSelector' => '#admin_user_table',
    'listUrl' => route('ajax.admin.user.list'),
    'benefitsUrl' => route('ajax.user.patreon.benefits', ['user' => ':id']),
    'roleUrl' => route('ajax.admin.user.role.update', ['user' => ':id']),
    'ipAddressesModalSelector' => '#user_ip_addresses_modal',
    'ipAddressesTextareaSelector' => '#user_ip_addresses_textarea',
    'grantAllBenefitsModalSelector' => '#grant_all_benefits_modal',
    'grantAllBenefitsFormSelector' => '#grant_all_benefits_form',
    'grantAllBenefitsUserNameSelector' => '#grant_all_benefits_user_name',
    'grantAllBenefitsReasonSelector' => '#grant_all_benefits_reason',
    'patreonBenefits' => $allPatreonBenefits,
    'roles' => $allRoles,
    'userRoleName' => Role::ROLE_USER,
]])

@section('content')
    <table id="admin_user_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="5%">{{ __('view_admin.user.list.table_header_id') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_name') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_email') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_routes') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_roles') }}</th>
            <th width="15%">{{ __('view_admin.user.list.table_header_registered') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_actions') }}</th>
            <th width="10%">{{ __('view_admin.user.list.table_header_patreons') }}</th>
        </tr>
        </thead>
    </table>

    @component('common.general.modal', ['id' => 'user_ip_addresses_modal'])
        <h4>{{ __('view_admin.user.list.ip_addresses_header') }}</h4>
        <p>
            <a href="{{ sprintf('https://dash.cloudflare.com/%s/keystone.guru/security/waf/tools', config('keystoneguru.cloudflare.id')) }}">
                {{ __('view_admin.user.list.ip_addresses_cloudflare_link') }}
            </a>
        </p>
        <textarea id="user_ip_addresses_textarea" class="form-control w-100" rows="20"></textarea>
    @endcomponent

    @component('common.general.modal', ['id' => 'grant_all_benefits_modal'])
        <h4>{{ __('view_admin.user.list.grant_all_benefits_header') }}</h4>
        <p>
            {{ __('view_admin.user.list.grant_all_benefits_description') }}
            <strong id="grant_all_benefits_user_name"></strong>
        </p>
        <form id="grant_all_benefits_form" method="POST" action="" accept-charset="UTF-8" autocomplete="off">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="grant_all_benefits_reason">
                    {{ __('view_admin.user.list.grant_all_benefits_reason') }}
                </label>
                <input type="text" class="form-control" id="grant_all_benefits_reason" name="reason"
                       maxlength="255" required
                       placeholder="{{ __('view_admin.user.list.grant_all_benefits_reason_placeholder') }}">
            </div>
            <button type="submit" class="btn btn-primary">
                {{ __('view_admin.user.list.grant_all_benefits_submit') }}
            </button>
        </form>
    @endcomponent

@endsection
