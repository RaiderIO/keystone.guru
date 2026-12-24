<?php

namespace Database\Factories;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapText;
use App\Models\MapTextAlign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MapText>
 */
class MapTextFactory extends Factory
{
    protected $model = MapText::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dungeon_route_id' => DungeonRoute::factory(),
            'floor_id'         => static fn(array $attributes) => DungeonRoute::query()
                ->whereKey($attributes['dungeon_route_id'])->firstOrFail()->dungeon->floors()->where('facade', false)->firstOrFail()->id,
            'lat'        => -100,
            'lng'        => 100,
            'text'       => fake()->sentence(),
            'color'      => '#ffffff',
            'font_size'  => 12,
            'align'      => MapTextAlign::Left,
            'background' => false,
            'rotation'   => null,
        ];
    }
}
