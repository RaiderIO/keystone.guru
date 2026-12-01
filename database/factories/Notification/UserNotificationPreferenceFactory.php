<?php

namespace Database\Factories\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\UserNotificationPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserNotificationPreference>
 */
class UserNotificationPreferenceFactory extends Factory
{
    protected $model = UserNotificationPreference::class;

    /**
     * Define the model's default state: an opt-out of the in-app feed, the divergence a row usually records.
     */
    public function definition(): array
    {
        return [
            'type'    => NotificationType::AdminCustom,
            'channel' => NotificationChannel::Internal,
            'enabled' => false,
        ];
    }

    public function forType(NotificationType $type): self
    {
        return $this->state(fn(array $attributes) => [
            'type' => $type,
        ]);
    }

    public function forChannel(NotificationChannel $channel): self
    {
        return $this->state(fn(array $attributes) => [
            'channel' => $channel,
        ]);
    }

    public function enabled(bool $enabled = true): self
    {
        return $this->state(fn(array $attributes) => [
            'enabled' => $enabled,
        ]);
    }
}
