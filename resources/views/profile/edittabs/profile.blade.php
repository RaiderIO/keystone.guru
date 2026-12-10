<?php

use App\Models\CharacterClass;
use App\Models\GameServerRegion;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * @var User                            $user
 * @var Collection<int, CharacterClass> $allClasses
 */
?>
<div class="tab-pane fade show active" id="profile" role="tabpanel" aria-labelledby="profile-tab">
    {{ html()->modelForm($user, 'PATCH', route('profile.update', $user->id))->acceptsFiles()->open() }}
    <h2 class="h4">
        {{ __('view_profile.edit.profile') }}
    </h2>

    @include('common.general.messages')

    @method('PATCH')

    <div class="mb-3{{ $errors->has('avatar') ? ' has-error' : '' }}">
        {{ html()->label(__('view_profile.edit.avatar'), 'avatar') }}
        {{ html()->file('avatar')->class('form-control') }}
        @include('common.forms.form-error', ['key' => 'avatar'])
    </div>

    @if(isset($user->iconfile))
        <div class="mb-3">
            {{__('view_profile.edit.avatar')}}: <img src="{{ $user->iconfile->getURL() }}"
                                                     alt="{{ __('view_profile.edit.avatar_alt') }}"
                                                     style="max-width: 48px"/>
        </div>
    @endif

    @if($isOAuth && !$user->changed_username)
        <div class="mb-3{{ $errors->has('name') ? ' has-error' : '' }}">
            <label for="name">
                {{ __('view_profile.edit.username') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                   title="{{ __('view_profile.edit.username_title') }}"></i>
            </label>
            {{ html()->text('name')->class('form-control') }}
            @include('common.forms.form-error', ['key' => 'name'])
        </div>
    @endif

    @if(!$isOAuth)
        <div class="mb-3{{ $errors->has('email') ? ' has-error' : '' }}">
            {{ html()->label(__('view_profile.edit.email'), 'email') }}
            {{ html()->text('email')->class('form-control') }}
            @include('common.forms.form-error', ['key' => 'email'])
        </div>

        <div class="mb-3{{ $errors->has('current_password') ? ' has-error' : '' }}">
            <label for="current_password">
                {{ __('view_profile.edit.email_current_password') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                   title="{{ __('view_profile.edit.email_current_password_title') }}"></i>
            </label>
            {{ html()->password('current_password')->class('form-control')->attribute('autocomplete', 'current-password') }}
            @include('common.forms.form-error', ['key' => 'current_password'])
        </div>
    @endif

    <div class="mb-3{{ $errors->has('game_server_region_id') ? ' has-error' : '' }}">
        {{ html()->label(__('view_profile.edit.region'), 'game_server_region_id') }}
        {{ html()->select('game_server_region_id', array_merge(['0' => __('view_profile.edit.select_region')], $allRegions->mapWithKeys(function (GameServerRegion $region) {
    return [$region->id => __($region->name)];
})->toArray()))->class('form-select') }}
        @include('common.forms.form-error', ['key' => 'game_server_region_id'])
    </div>

    <div class="mb-3{{ $errors->has('timezone') ? ' has-error' : '' }}">
        @include('common.forms.timezoneselect', ['selected' => $user->timezone])
    </div>

    <div class="mb-3{{ $errors->has('echo_anonymous') ? ' has-error' : '' }}">
        <div class="form-check">
            {{ html()->checkbox('echo_anonymous', $user->echo_anonymous, 1)->class('form-check-input') }}
            <label for="echo_anonymous" class="form-check-label">
                {{ __('view_profile.edit.show_as_anonymous') }}
                <i class="fas fa-info-circle" data-bs-toggle="tooltip"
                   title="{{ __('view_profile.edit.show_as_anonymous_title') }}"></i>
            </label>
        </div>
    </div>

    <div class="mb-3{{ $errors->has('echo_color') ? ' has-error' : '' }}">
        <label for="echo_color">
            {{ __('view_profile.edit.echo_color') }}
            <i class="fas fa-info-circle" data-bs-toggle="tooltip"
               title="{{ __('view_profile.edit.echo_color_title') }}"></i>
        </label>
        {{ html()->input('color', 'echo_color')->id('echo_color')->class('form-control') }}

        <?php
        foreach ($allClasses->chunk(13) as $chunk) { ?>
        <div class="row g-0 pt-1">
                <?php foreach ($chunk as $class) { ?>
            <div class="col-md profile_class_color border-dark"
                 data-color="{{ $class->color }}"
                 style="background-color: {{ $class->color }};">
            </div>
            <?php }
                ?>
        </div>
        <?php }
        ?>
    </div>

    {{ html()->input('submit')->value(__('view_profile.edit.save'))->class('btn btn-info') }}
    {{ html()->closeModelForm() }}
</div>
