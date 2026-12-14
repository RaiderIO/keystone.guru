<?php

namespace App\Http\Requests;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class NotificationPreferencesFormRequest extends FormRequest
{
    /**
     * Only the user in the URL may change their own preferences.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User && Gate::forUser($this->user())->allows('update', $user);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'notifications_enabled' => [
                'required',
                'boolean',
            ],
            // Only known types may appear as keys, and under them only known channels
            'preferences' => [
                'nullable',
                sprintf('array:%s', implode(',', array_column(NotificationType::cases(), 'value'))),
            ],
            'preferences.*' => [
                sprintf('array:%s', implode(',', array_column(NotificationChannel::cases(), 'value'))),
            ],
            'preferences.*.*' => [
                'required',
                'boolean',
            ],
        ];
    }

    /**
     * The submitted per-type, per-channel choices.
     *
     * @return array<string, array<string, bool>> Keyed by type value, then channel value.
     */
    public function preferences(): array
    {
        /** @var array<string, array<string, mixed>> $submitted */
        $submitted = $this->validated('preferences') ?? [];

        return array_map(
            static fn(array $channelPreferences): array => array_map(
                static fn(mixed $enabled): bool => filter_var($enabled, FILTER_VALIDATE_BOOLEAN),
                $channelPreferences,
            ),
            $submitted,
        );
    }

    /**
     * Back to the Notifications tab rather than the page's first tab, where the errors would be out of sight.
     */
    protected function getRedirectUrl(): string
    {
        return sprintf('%s#notifications', route('profile.edit'));
    }
}
