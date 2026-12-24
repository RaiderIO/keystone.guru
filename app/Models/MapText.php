<?php

namespace App\Models;

use App\Logic\Utils\HtmlSanitizer;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\BelongsToDungeonRouteInterface;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Traits\HasLatLng;
use Database\Factories\MapTextFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Text the author of a route wrote on its map. The fields and their ranges are those of the texts of Mythic Dungeon
 * Tools, so that a text survives a round trip.
 *
 * @property int          $id
 * @property int          $dungeon_route_id
 * @property int          $floor_id
 * @property float        $lat              Top of the upright text
 * @property float        $lng              The text's left side, centre or right side, whichever it is aligned to
 * @property string       $text
 * @property string       $color
 * @property int          $font_size        Pixels at a map width of 839 pixels (384 map units of 2.185 pixels each)
 * @property MapTextAlign $align
 * @property bool         $background       Whether the text has a dark box behind it
 * @property int|null     $rotation         Degrees counter-clockwise around the text's centre, null when upright
 *
 * @property Carbon $updated_at
 * @property Carbon $created_at
 *
 * @property DungeonRoute $dungeonRoute
 * @property Floor        $floor
 *
 * @mixin Eloquent
 */
class MapText extends Model implements BelongsToDungeonRouteInterface, HasLatLngInterface
{
    /** @use HasFactory<MapTextFactory> */
    use HasFactory;
    use HasLatLng;

    public const int TEXT_MAX_LENGTH = 2000;

    /** @var list<int> */
    public const array FONT_SIZES = [6, 7, 8, 9, 10, 11, 12, 14, 16, 18, 20, 24, 28, 32, 40, 48];

    protected $visible = [
        'id',
        'floor_id',
        'lat',
        'lng',
        'text',
        'color',
        'font_size',
        'align',
        'background',
        'rotation',
    ];

    protected $fillable = [
        'dungeon_route_id',
        'floor_id',
        'lat',
        'lng',
        'text',
        'color',
        'font_size',
        'align',
        'background',
        'rotation',
        'created_at',
        'updated_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'color'      => '#ffffff',
        'font_size'  => 12,
        'align'      => 'left',
        'background' => false,
        'rotation'   => null,
    ];

    protected function casts(): array
    {
        return [
            'id'               => 'int',
            'dungeon_route_id' => 'int',
            'floor_id'         => 'int',
            'lat'              => 'float',
            'lng'              => 'float',
            'font_size'        => 'int',
            'align'            => MapTextAlign::class,
            'background'       => 'bool',
            'rotation'         => 'int',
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

    public function setTextAttribute(?string $value): void
    {
        $this->attributes['text'] = new HtmlSanitizer()->stripAllTags($value);
    }

    public function setRotationAttribute(int|string|null $value): void
    {
        $degrees = ((int)$value % 360 + 360) % 360;

        $this->attributes['rotation'] = $degrees === 0 ? null : $degrees;
    }
}
