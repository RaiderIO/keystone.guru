<?php

use App\Models\Feature\FeatureAudience;
use Illuminate\Support\Collection;

/**
 * @var Collection<string, FeatureAudience> $featureAudiences
 */
?>
@extends('layouts.sitepage', ['showAds' => false, 'title' => __('view_admin.tools.features.list.title')])

@section('header-title')
    {{ __('view_admin.tools.features.list.header') }}
@endsection

@section('content')
    <!--suppress HtmlDeprecatedAttribute -->
    <table id="admin_user_table" class="tablesorter default_table table-striped">
        <thead>
        <tr>
            <th width="30%">{{ __('view_admin.tools.features.list.table_header.feature') }}</th>
            <th width="55%">{{ __('view_admin.tools.features.list.table_header.audience') }}</th>
            <th width="15%">{{ __('view_admin.tools.features.list.table_header.actions') }}</th>
        </tr>
        </thead>
        <tbody>
            @foreach($featureAudiences as $feature => $currentAudience)
                <tr>
                    <td>{{ class_basename($feature) }}</td>
                    <td>
                        <form class="d-flex gap-2" method="POST"
                              action="{{ route('admin.tools.features.audience.update') }}">
                            {{ csrf_field() }}
                            <input type="hidden" name="feature" value="{{ $feature }}"/>
                            <select class="form-select" name="audience"
                                    aria-label="{{ __('view_admin.tools.features.list.table_header.audience') }}">
                                @foreach(FeatureAudience::cases() as $audience)
                                    <option value="{{ $audience->value }}" @selected($audience === $currentAudience)>
                                        {{ __(sprintf('view_admin.tools.features.list.audience.%s', $audience->value)) }}
                                    </option>
                                @endforeach
                            </select>
                            <input class="btn btn-info" type="submit"
                                   value="{{ __('view_admin.tools.features.list.actions.save') }}">
                        </form>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('admin.tools.features.forget') }}">
                            {{ csrf_field() }}
                            <input type="hidden" name="feature" value="{{ $feature }}"/>
                            <input class="btn btn-info" type="submit"
                                   value="{{ __('view_admin.tools.features.list.actions.forget') }}">
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
