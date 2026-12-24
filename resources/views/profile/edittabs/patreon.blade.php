<?php

use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;

/**
 * @var User $user
 */
$receivedGiveawayLangKey = null;
if (!$user->hasPatreonBenefit(PatreonBenefit::AD_FREE)) {
    if ($user->hasAdFreeGiveaway()) {
        $receivedGiveawayLangKey = 'view_profile.edit.ad_free_giveaway.received_active';
    } elseif ($user->patreonAdFreeGiveaway()->whereHas('giver')->exists()) {
        $receivedGiveawayLangKey = 'view_profile.edit.ad_free_giveaway.received_paused';
    }
}
?>
<div class="tab-pane fade" id="patreon" role="tabpanel" aria-labelledby="patreon-tab">
    <h2 class="h4">
        {{ __('view_profile.edit.patreon') }}
    </h2>

    @include('common.general.messages')

    @if($receivedGiveawayLangKey !== null)
        @component('common.general.alert', ['type' => 'info', 'name' => 'ad-free-giveaway-received', 'dismiss' => false])
            {{ __($receivedGiveawayLangKey) }}
        @endcomponent
    @endif

    @if(isset($user->patreonUserLink))
        @php(ob_start())
        @include('common.thirdparty.patreon.fancylink')
        @php($patreonLink = trim(ob_get_clean()))

        @if($user->is_admin)
            <p class="mt-2">
                <span class="text-info"><i class="fa fa-check-circle"></i></span>
                {!! __('view_profile.edit.patreon_status_for_admin', ['patreon' => $patreonLink]) !!}
            </p>
        @elseif($user->patreonUserLink->refresh_token === PatreonUserLink::PERMANENT_TOKEN)
            <p class="mt-2">
                <span class="text-info"><i class="fa fa-check-circle"></i></span>
                {!! __('view_profile.edit.patreon_status_granted_manually', ['patreon' => $patreonLink]) !!}
            </p>
        @else
            <form method="POST" action="{{ route('patreon.unlink') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn patreon-color text-white">
                    {{ __('view_profile.edit.unlink_from_patreon') }}
                </button>
            </form>

            <p class="mt-2">
                <span class="text-info"><i class="fa fa-check-circle"></i></span>
                {!! __('view_profile.edit.link_to_patreon_success', ['patreon' => $patreonLink]) !!}
            </p>
        @endif

        <table class="default_table table-striped">
            <tr>
                <th class="ps-1">
                    {{ __('view_profile.edit.patreon_benefit_table.header_active') }}
                </th>
                <th>
                    {{ __('view_profile.edit.patreon_benefit_table.header_benefit') }}
                </th>
            </tr>
            @foreach(PatreonBenefit::all() as $patreonBenefit)
                    <?php /** @var PatreonBenefit $patreonBenefit */ ?>
                <tr>
                    <td class="ps-1">
                        <i class="fas fa-{{ $user->hasPatreonBenefit($patreonBenefit->key) ? 'check-circle text-success' : 'times-circle text-danger' }}"></i>
                    </td>
                    <td>
                        {{ __($patreonBenefit->name) }}
                    </td>
                </tr>
            @endforeach

        </table>

        @php($patreonBenefits = $user->getPatreonBenefits())
        @if($patreonBenefits->contains(PatreonBenefit::AD_FREE_TEAM_MEMBERS) || $user->is_admin)
            <h2 class="h4 mt-4">
                {{ __('view_profile.edit.ad_free_giveaway.title') }}
            </h2>

            <div class="mb-3">
                @php($maxAdFreeGiveaways = config('keystoneguru.patreon.ad_free_giveaways'))
                @php($countLeft = PatreonAdFreeGiveaway::getCountLeft($user))
                @if($countLeft > 0)
                    {!! __('view_profile.edit.ad_free_giveaway.ad_free_giveaway_description_available', ['patreon' => $patreonLink, 'current' => $countLeft]) !!}
                @else
                    {!! __('view_profile.edit.ad_free_giveaway.ad_free_giveaway_description_not_available', ['patreon' => $patreonLink, 'max' => $maxAdFreeGiveaways]) !!}
                @endif
                {{ __('view_profile.edit.ad_free_giveaway.pauses') }}
            </div>

            <table id="profile_ad_free_giveaway_table" class="default_table table-striped w-100">
                <thead>
                <tr>
                    <th>{{ __('view_profile.edit.ad_free_giveaway.table_header_team') }}</th>
                    <th>{{ __('view_profile.edit.ad_free_giveaway.table_header_member') }}</th>
                    <th>{{ __('view_profile.edit.ad_free_giveaway.table_header_ad_free') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($user->teams as $team)
                    @foreach($team->members as $member)
                        @if($member->id !== $user->id)
                            <tr>
                                <td>{{ $team->name }}</td>
                                <td>{{ $member->name }}</td>
                                <td>
                                    @include('common.forms.adfreegiveaway', ['user' => $member])
                                </td>
                            </tr>
                        @endif
                    @endforeach
                @endforeach
                </tbody>
            </table>
        @endif
    @else
        @if($user->is_admin)
            <p class="mt-2">
                <span class="text-danger"><i class="fa fa-exclamation-triangle"></i></span>
                {{ __('view_profile.edit.link_to_patreon_admin') }}
            </p>
        @endif

        <a class="btn patreon-color text-white" href="{{
                        'https://patreon.com/oauth2/authorize?' . http_build_query(
                            ['response_type' => 'code',
                            'client_id' => config('keystoneguru.patreon.oauth.client_id'),
                            'redirect_uri' => route('patreon.link'),
                            'scope' => config('keystoneguru.patreon.oauth.scope'),
                            'state' => csrf_token(),
                            ])
                        }}">
            {{ __('view_profile.edit.link_to_patreon') }}
        </a>

        <p class="mt-2">
            <span class="text-info"><i class="fa fa-info-circle"></i></span>
            {{ __('view_profile.edit.link_to_patreon_description') }}
        </p>
    @endisset
</div>
