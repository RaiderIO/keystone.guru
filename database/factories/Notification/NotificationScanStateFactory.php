<?php

namespace Database\Factories\Notification;

use App\Models\Notification\NotificationScanState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationScanState>
 */
class NotificationScanStateFactory extends Factory
{
    protected $model = NotificationScanState::class;

    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'key'             => sprintf('test_scan_%s', uniqid()),
            'last_seen_id'    => null,
            'observed_max_id' => null,
            'observed_at'     => null,
            'last_run_at'     => null,
        ];
    }
}
