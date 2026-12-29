<?php

namespace App\Models;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\BelongsToDungeonRouteInterface;
use App\Models\Interfaces\HasPolylineInterface;
use App\Models\Traits\HasPolyline;
use Database\Factories\PolygonFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Override;

/**
 * @property int $id
 * @property int $dungeon_route_id
 * @property int $floor_id
 * @property int $polyline_id
 * @property int $fill_opacity     Percentage; 0 draws the outline only
 *
 * @property Carbon $updated_at
 * @property Carbon $created_at
 *
 * @property DungeonRoute  $dungeonRoute
 * @property Polyline|null $polyline
 * @property Floor         $floor
 *
 * @mixin Eloquent
 */
class Polygon extends Model implements BelongsToDungeonRouteInterface, HasPolylineInterface
{
    /** @use HasFactory<PolygonFactory> */
    use HasFactory;
    use HasPolyline;

    public const int VERTICES_MIN = 3;
    public const int VERTICES_MAX = 100;

    protected $visible = [
        'id',
        'floor_id',
        'fill_opacity',
        'polyline',
    ];

    protected $fillable = [
        'dungeon_route_id',
        'floor_id',
        'polyline_id',
        'fill_opacity',
        'created_at',
        'updated_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'fill_opacity' => 20,
    ];

    protected $with = ['polyline'];

    protected function casts(): array
    {
        return [
            'id'               => 'int',
            'dungeon_route_id' => 'int',
            'floor_id'         => 'int',
            'polyline_id'      => 'int',
            'fill_opacity'     => 'int',
        ];
    }

    /** @return BelongsTo<DungeonRoute, $this> */
    public function dungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class);
    }

    /** @return BelongsTo<Floor, $this> */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        static::deleting(static function (Polygon $polygon) {
            $polygon->polyline()->delete();
        });
    }
}
