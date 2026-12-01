<?php

namespace Database\Factories\Notification;

use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GlobalNotificationRead>
 */
class GlobalNotificationReadFactory extends Factory
{
    protected $model = GlobalNotificationRead::class;

    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'user_id'                 => 1, // seeded admin user
            'notification_message_id' => NotificationMessage::factory()->globalAudience(),
            'read_at'                 => now(),
        ];
    }

    public function forMessage(NotificationMessage $notificationMessage): self
    {
        return $this->state(fn(array $attributes) => [
            'notification_message_id' => $notificationMessage->id,
        ]);
    }
}
