<?php

namespace Database\Factories\Notification;

use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserNotification>
 */
class UserNotificationFactory extends Factory
{
    protected $model = UserNotification::class;

    /**
     * Define the model's default state: an unread delivery.
     */
    public function definition(): array
    {
        return [
            'user_id'                 => 1, // seeded admin user
            'notification_message_id' => NotificationMessage::factory(),
            'read_at'                 => null,
        ];
    }

    public function forMessage(NotificationMessage $notificationMessage): self
    {
        return $this->state(fn(array $attributes) => [
            'notification_message_id' => $notificationMessage->id,
        ]);
    }

    public function readAt(?DateTimeInterface $readAt): self
    {
        return $this->state(fn(array $attributes) => [
            'read_at' => $readAt,
        ]);
    }

    public function createdAt(DateTimeInterface $createdAt): self
    {
        return $this->state(fn(array $attributes) => [
            'created_at' => $createdAt,
        ]);
    }
}
