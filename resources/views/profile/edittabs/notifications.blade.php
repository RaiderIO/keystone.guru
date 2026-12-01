<?php

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\User;

/**
 * @var User                               $user
 * @var array<string, array<string, bool>> $notificationPreferences
 * @var array<int, NotificationChannel>    $availableNotificationChannels
 */
$notificationsEnabled = $user->hasNotificationsEnabled();
?>
<div class="tab-pane fade" id="notifications" role="tabpanel" aria-labelledby="notifications-tab">
    <h4>
        {{ __('view_profile.edittabs.notifications.title') }}
    </h4>
    <p>
        {{ __('view_profile.edittabs.notifications.description') }}
    </p>

    @include('common.general.messages')

    {{ html()->form('PATCH', route('profile.updatenotificationpreferences', $user->id))->open() }}
    <div class="mb-3">
        <div class="form-check form-switch">
            {{ html()->hidden('notifications_enabled', 0)->id('notifications_enabled_off') }}
            {{ html()->checkbox('notifications_enabled', $notificationsEnabled, 1)->class('form-check-input')->attribute('role', 'switch') }}
            {{ html()->label(__('view_profile.edittabs.notifications.notifications_enabled'), 'notifications_enabled')->class('form-check-label') }}
        </div>
        <small class="form-text text-muted">
            {{ __('view_profile.edittabs.notifications.notifications_enabled_help') }}
        </small>
    </div>

    {{-- A disabled fieldset submits none of its inputs, so preferences survive the master switch being off --}}
    <fieldset id="notification_preferences_matrix" class="mb-3{{ $notificationsEnabled ? '' : ' opacity-50' }}" @disabled(!$notificationsEnabled)>
        <table class="default_table table-striped w-100">
            <thead>
            <tr>
                <th>{{ __('view_profile.edittabs.notifications.table_header_type') }}</th>
                @foreach(NotificationChannel::cases() as $channel)
                    <th class="text-center">{{ __(sprintf('view_profile.edittabs.notifications.channel_%s', $channel->value)) }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody>
            @foreach(NotificationType::cases() as $type)
                <tr>
                    <td>{{ __($type->preferenceLangKey()) }}</td>
                    @foreach(NotificationChannel::cases() as $channel)
                        <?php
                        $inputName   = sprintf('preferences[%s][%s]', $type->value, $channel->value);
                        $inputId     = sprintf('notification_preference_%s_%s', $type->value, $channel->value);
                        $isSupported = isset($notificationPreferences[$type->value][$channel->value]);
                        $isAvailable = in_array($channel, $availableNotificationChannels, true);
                        ?>
                        <td class="text-center">
                            @if(!$isSupported)
                                <span class="text-muted" title="{{ __('view_profile.edittabs.notifications.channel_unsupported') }}">-</span>
                            @elseif(!$isAvailable)
                                <input type="checkbox" class="form-check-input" id="{{ $inputId }}" disabled
                                       title="{{ __('view_profile.edittabs.notifications.channel_unavailable') }}"
                                       aria-label="{{ __('view_profile.edittabs.notifications.channel_unavailable') }}">
                            @else
                                <input type="hidden" name="{{ $inputName }}" value="0">
                                <input type="checkbox" class="form-check-input" id="{{ $inputId }}" name="{{ $inputName }}" value="1"
                                       aria-label="{{ sprintf('%s - %s', __($type->preferenceLangKey()), __(sprintf('view_profile.edittabs.notifications.channel_%s', $channel->value))) }}"
                                    @checked($notificationPreferences[$type->value][$channel->value])>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </fieldset>

    {{ html()->input('submit')->value(__('view_profile.edittabs.notifications.submit'))->class('btn btn-info') }}
    {{ html()->form()->close() }}
</div>

@section('scripts')
    @parent

    <script type="text/javascript">
        $(function () {
            $('#notifications_enabled').on('change', function () {
                $('#notification_preferences_matrix')
                    .prop('disabled', !this.checked)
                    .toggleClass('opacity-50', !this.checked);
            });
        });
    </script>
@endsection
