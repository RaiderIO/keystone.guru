<?php

namespace Database\Factories\Queue;

use App\Models\Queue\FailedJob;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FailedJob>
 */
class FailedJobFactory extends Factory
{
    /**
     * Define the model's default state: a job on the default queue that failed with a RuntimeException.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'connection' => 'redis',
            'queue'      => 'default',
            'payload'    => $this->createPayload('App\\Jobs\\ProcessRouteFloorThumbnail'),
            'exception'  => "RuntimeException: Something went wrong in /var/www/app/Jobs/ProcessRouteFloorThumbnail.php:42\nStack trace:\n#0 {main}",
            'failed_at'  => now(),
        ];
    }

    public function forJob(string $jobClass): static
    {
        return $this->state(fn(): array => [
            'payload' => $this->createPayload($jobClass),
        ]);
    }

    /**
     * The shape Laravel's queue writes, trimmed to the keys that matter here.
     */
    private function createPayload(string $jobClass): string
    {
        return (string)json_encode([
            'uuid'        => $this->faker->uuid(),
            'displayName' => $jobClass,
            'job'         => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries'    => null,
            'data'        => [
                'commandName' => $jobClass,
                'command'     => 'O:8:"stdClass":0:{}',
            ],
        ]);
    }
}
