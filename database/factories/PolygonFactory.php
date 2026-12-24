<?php

namespace Database\Factories;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Polygon;
use App\Models\Polyline;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Polygon>
 */
class PolygonFactory extends Factory
{
    protected $model = Polygon::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dungeon_route_id' => DungeonRoute::factory(),
            'floor_id'         => static fn(array $attributes) => DungeonRoute::query()
                ->whereKey($attributes['dungeon_route_id'])->firstOrFail()->dungeon->floors()->firstOrFail()->id,
            'polyline_id'  => -1,
            'fill_opacity' => 20,
        ];
    }

    /**
     * @param array<int, array{lat: float|int, lng: float|int}> $vertices
     */
    public function withPolyline(array $vertices = [
        ['lat' => -100, 'lng' => 100],
        ['lat' => -100, 'lng' => 120],
        ['lat' => -120, 'lng' => 110],
    ]): static
    {
        return $this->afterCreating(static function (Polygon $polygon) use ($vertices): void {
            $polyline = Polyline::query()->create([
                'model_id'       => $polygon->id,
                'model_class'    => Polygon::class,
                'color'          => '#ff0000',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => json_encode($vertices),
            ]);

            $polygon->update(['polyline_id' => $polyline->id]);
            $polygon->setRelation('polyline', $polyline);
        });
    }
}
