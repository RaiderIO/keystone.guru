<?php

namespace Database\Factories\Creator;

use App\Models\Creator\CreatorFollow;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreatorFollow>
 */
class CreatorFollowFactory extends Factory
{
    protected $model = CreatorFollow::class;

    /**
     * Define the model's default state: a fresh user following a fresh creator.
     */
    public function definition(): array
    {
        return [
            'user_id'         => User::factory(),
            'creator_user_id' => User::factory(),
        ];
    }

    public function forFollower(User $user): self
    {
        return $this->state(fn(array $attributes) => [
            'user_id' => $user->id,
        ]);
    }

    public function forCreator(User $creator): self
    {
        return $this->state(fn(array $attributes) => [
            'creator_user_id' => $creator->id,
        ]);
    }
}
