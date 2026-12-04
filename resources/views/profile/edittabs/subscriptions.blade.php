<?php

use App\Models\Creator\CreatorFollow;
use Illuminate\Support\Collection;

/**
 * @var Collection<int, CreatorFollow> $creatorFollows
 */
?>
<div class="tab-pane fade" id="subscriptions" role="tabpanel" aria-labelledby="subscriptions-tab">
    <h4>
        {{ __('view_profile.edittabs.subscriptions.title') }}
    </h4>
    <p>
        {{ __('view_profile.edittabs.subscriptions.description') }}
    </p>

    <p id="profile_subscriptions_empty" style="{{ $creatorFollows->isNotEmpty() ? 'display: none;' : '' }}">
        {{ __('view_profile.edittabs.subscriptions.empty') }}
    </p>

    <table id="profile_subscriptions_table" class="default_table table-striped w-100"
           style="{{ $creatorFollows->isEmpty() ? 'display: none;' : '' }}">
        <thead>
        <tr>
            <th>{{ __('view_profile.edittabs.subscriptions.table_header_creator') }}</th>
            <th>{{ __('view_profile.edittabs.subscriptions.table_header_followed_since') }}</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @foreach($creatorFollows as $creatorFollow)
            <tr class="profile_subscription_row">
                <td>
                    @include('common.user.name', ['user' => $creatorFollow->creator, 'link' => true, 'showAnonIcon' => false])
                </td>
                <td>{{ $creatorFollow->created_at?->toDateString() }}</td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-danger profile_subscription_unfollow"
                            data-unfollow-url="{{ route('ajax.profile.follow.delete', ['user' => $creatorFollow->creator]) }}">
                        <i class="fas fa-user-minus"></i> {{ __('view_profile.edittabs.subscriptions.unfollow') }}
                    </button>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
