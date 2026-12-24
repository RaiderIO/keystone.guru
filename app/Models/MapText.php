<?php

namespace App\Models;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\BelongsToDungeonRouteInterface;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Traits\HasLatLng;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Database\Factories\MapTextFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Text the author of a route wrote on its map. The fields and their ranges are those of the texts of Mythic Dungeon
 * Tools, so that a text survives a round trip. The text is stored as typed: whatever shows it has to escape it.
 *
 * @property int          $id
 * @property int          $dungeon_route_id
 * @property int          $floor_id
 * @property float        $lat              Top of the upright text
 * @property float        $lng              The text's left side, centre or right side, whichever it is aligned to
 * @property string       $text
 * @property string       $color
 * @property int          $font_size        Pixels on the map as Mythic Dungeon Tools draws it: the facade where the dungeon has one, 2.185 pixels to a map unit
 * @property MapTextAlign $align
 * @property bool         $background       Whether the text has a dark box behind it
 * @property int|null     $rotation         Degrees counter-clockwise around the text's centre, null when upright
 * @property float|null   $font_scale       Not stored, see addFontScale()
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
    use HasLatLng {
        getCoordinatesData as private getLocationsData;
    }

    public const int TEXT_MAX_LENGTH = 2000;

    /** @var int Generous: the map is 256 by 384, and nothing stops a text from starting next to it */
    public const int MAX_COORDINATE = 1024;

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
        'font_scale',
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

    /**
     * Adds what the font size is to be multiplied by on the floor the text currently is on. A floor and the part of the
     * facade that stands for it differ in scale, and the text must cover as much of the room on either.
     */
    public function addFontScale(CoordinatesServiceInterface $coordinatesService, MappingVersion $mappingVersion): void
    {
        $this->setAttribute('font_scale', $this->calculateFontScale($coordinatesService, $mappingVersion));
    }

    /** @return array<string, array<string, mixed>> */
    public function getCoordinatesData(CoordinatesServiceInterface $coordinatesService): array
    {
        $data = $this->getLocationsData($coordinatesService);

        if (isset($data['coordinates'])) {
            $data['coordinates'][MapFacadeStyle::SplitFloors->value]['font_scale'] = $this->calculateFontScale(
                $coordinatesService,
                $this->dungeonRoute->getMappingVersionOrFail(),
            );
            $data['coordinates'][MapFacadeStyle::Facade->value]['font_scale'] = 1.0;
        }

        return $data;
    }

    public function setRotationAttribute(int|string|null $value): void
    {
        $degrees = ((int)$value % 360 + 360) % 360;

        $this->attributes['rotation'] = $degrees === 0 ? null : $degrees;
    }

    private function calculateFontScale(CoordinatesServiceInterface $coordinatesService, MappingVersion $mappingVersion): float
    {
        return $this->floor->facade ? 1.0 : 1 / $coordinatesService->getFacadeScale($mappingVersion, $this->getLatLng());
    }
}
