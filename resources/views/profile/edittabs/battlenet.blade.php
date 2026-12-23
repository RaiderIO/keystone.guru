<?php

use App\Models\GameServerRegion;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use Illuminate\Support\Collection;

/**
 * @var User                              $user
 * @var Collection<int, GameServerRegion> $allRegions
 * @var UserBattleNetAccount|null         $userBattleNetAccount
 * @var Collection<int, UserCharacter>    $userCharacters
 */

$minimumLevel = config('keystoneguru.characters.level_cap') - config('keystoneguru.characters.listed_levels_below_cap');

$linkRegions = $allRegions
    ->filter(static fn(GameServerRegion $region): bool => in_array($region->key, BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS, true))
    ->mapWithKeys(static fn(GameServerRegion $region): array => [$region->key => __($region->name)]);

$userRegionKey     = GameServerRegion::getUserOrDefaultRegion($user)->key;
$defaultLinkRegion = $linkRegions->has($userRegionKey) ? $userRegionKey : GameServerRegion::DEFAULT_REGION;

$publicUserCharacter = $userCharacters->first(static fn(UserCharacter $userCharacter): bool => $userCharacter->public_user_id !== null);
?>
<div class="tab-pane fade" id="battlenet" role="tabpanel" aria-labelledby="battlenet-tab">
    <h2 class="h4">
        {{ __('view_profile.edittabs.battlenet.title') }}
    </h2>

    @include('common.general.messages')

    @if($userBattleNetAccount === null)
        <p>
            {{ __('view_profile.edittabs.battlenet.description') }}
            {{ __('view_profile.edittabs.battlenet.login_unaffected') }}
        </p>

        {{ html()->form('POST', route('profile.battlenet.link'))->open() }}
        <div class="mb-3">
            {{ html()->label(__('view_profile.edittabs.battlenet.region'), 'battlenet_link_region')->class('form-label') }}
            {{ html()->select('region', $linkRegions->all())->id('battlenet_link_region')->value($defaultLinkRegion)->class('form-select') }}
        </div>
        <button type="submit" class="btn btn-accent">
            <i class="fab fa-battle-net" aria-hidden="true"></i> {{ __('view_profile.edittabs.battlenet.link') }}
        </button>
        {{ html()->form()->close() }}
    @else
        <p>
            <span class="text-info"><i class="fa fa-check-circle" aria-hidden="true"></i></span>
            {{ __('view_profile.edittabs.battlenet.linked_account', [
                'battletag' => $userBattleNetAccount->battletag,
                'region' => __($userBattleNetAccount->gameServerRegion->name),
                'date' => $userBattleNetAccount->characters_synced_at?->toDateString() ?? '-',
            ]) }}
        </p>

        <div class="d-flex flex-wrap gap-2 mb-2">
            {{ html()->form('POST', route('profile.battlenet.link'))->open() }}
            {{ html()->hidden('region', $userBattleNetAccount->gameServerRegion->key) }}
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-sync" aria-hidden="true"></i> {{ __('view_profile.edittabs.battlenet.refresh') }}
            </button>
            {{ html()->form()->close() }}

            {{ html()->form('DELETE', route('profile.battlenet.unlink'))->id('profile_battlenet_unlink_form')->open() }}
            <button type="submit" class="btn btn-outline-danger">
                <i class="fas fa-unlink" aria-hidden="true"></i> {{ __('view_profile.edittabs.battlenet.unlink') }}
            </button>
            {{ html()->form()->close() }}
        </div>
        <p class="text-muted">
            {{ __('view_profile.edittabs.battlenet.refresh_help') }}
        </p>

        @if($userCharacters->isNotEmpty())
            <h3 class="h5 mt-4">{{ __('view_profile.edittabs.battlenet.public_character_title') }}</h3>
            <p>{{ __('view_profile.edittabs.battlenet.public_character_help') }}</p>
            {{ html()->form('PATCH', route('profile.battlenet.publiccharacter.update'))->open() }}
            <div class="mb-3">
                {{ html()->label(__('view_profile.edittabs.battlenet.public_character'), 'battlenet_public_character')->class('form-label') }}
                <select name="user_character_id" id="battlenet_public_character" class="form-select">
                    <option value="">{{ __('view_profile.edittabs.battlenet.public_character_none') }}</option>
                    @foreach($userCharacters as $userCharacter)
                        <option value="{{ $userCharacter->id }}" @selected($userCharacter->is($publicUserCharacter))>
                            {{ __('view_profile.edittabs.battlenet.public_character_option', [
                                'name' => $userCharacter->name,
                                'realm' => $userCharacter->realm_name,
                                'region' => __($userCharacter->gameServerRegion->name),
                            ]) }}
                        </option>
                    @endforeach
                </select>
            </div>
            {{ html()->input('submit')->value(__('view_profile.edittabs.battlenet.public_character_save'))->class('btn btn-info') }}
            {{ html()->form()->close() }}
        @endif

        <h3 class="h5 mt-4">{{ __('view_profile.edittabs.battlenet.characters_title') }}</h3>
        @if($userCharacters->isEmpty())
            <p>{{ __('view_profile.edittabs.battlenet.characters_empty', ['level' => $minimumLevel]) }}</p>
        @else
            <p>{{ __('view_profile.edittabs.battlenet.characters_help', ['level' => $minimumLevel]) }}</p>
            <table id="profile_battlenet_characters_table" class="default_table table-striped w-100">
                <thead>
                <tr>
                    <th>{{ __('view_profile.edittabs.battlenet.table_header_character') }}</th>
                    <th>{{ __('view_profile.edittabs.battlenet.table_header_realm') }}</th>
                    <th>{{ __('view_profile.edittabs.battlenet.table_header_region') }}</th>
                    <th class="text-end">{{ __('view_profile.edittabs.battlenet.table_header_level') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($userCharacters as $userCharacter)
                    <tr>
                        <td>
                            <span class="text-nowrap">
                                <span class="d-inline-block rounded-circle border me-1" aria-hidden="true"
                                      style="width: 0.75rem; height: 0.75rem; background-color: {{ $userCharacter->characterClass->color }}"></span>
                                {{ $userCharacter->name }}
                            </span>
                            @if($userCharacter->is($publicUserCharacter))
                                <span class="badge text-bg-success">{{ __('view_profile.edittabs.battlenet.characters_public') }}</span>
                            @endif
                            <div class="small text-muted">{{ __($userCharacter->characterClass->name) }}</div>
                        </td>
                        <td>{{ $userCharacter->realm_name }}</td>
                        <td>{{ __($userCharacter->gameServerRegion->name) }}</td>
                        <td class="text-end">{{ $userCharacter->level }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endif
</div>
