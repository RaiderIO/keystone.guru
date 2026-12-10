<?php

namespace App\Models;

use App\Models\Floor\Floor;
use App\Models\Floor\FloorCoupling;
use App\Models\Floor\FloorCouplingDirection;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Mapping\CloneForNewMappingVersionNoRelations;
use App\Models\Mapping\MappingModelCloneableInterface;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Traits\HasLatLng;
use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int                         $id
 * @property int                         $mapping_version_id
 * @property int                         $floor_id
 * @property int                         $source_floor_id
 * @property int                         $target_floor_id
 * @property int|null                    $linked_dungeon_floor_switch_marker_id
 * @property float                       $lat
 * @property float                       $lng
 * @property FloorCouplingDirection|null $direction
 * @property bool                        $hidden_in_facade
 * @property string                      $floorCouplingDirection
 *
 * @property Floor                         $floor
 * @property Floor|null                    $sourceFloor
 * @property Floor                         $targetFloor
 * @property DungeonFloorSwitchMarker|null $linkedDungeonFloorSwitchMarker
 *
 * @mixin Eloquent
 */
class DungeonFloorSwitchMarker extends Model implements HasLatLngInterface, MappingModelCloneableInterface, MappingModelInterface
{
    use CloneForNewMappingVersionNoRelations;
    use HasLatLng;
    use SeederModel;

    protected $appends = ['floorCouplingDirection']; // , 'ingameX', 'ingameY'

    protected $hidden = [
        'mappingVersion',
        'floor',
        'targetFloor',
        'sourceFloor',
        'laravel_through_key',
    ];

    protected $fillable = [
        'id',
        'mapping_version_id',
        'floor_id',
        'source_floor_id',
        'target_floor_id',
        'linked_dungeon_floor_switch_marker_id',
        'direction',
        'hidden_in_facade',
        'lat',
        'lng',
    ];

    public $timestamps = false;

    private string $floorCouplingDirection = 'unknown';

    protected function casts(): array
    {
        return [
            'mapping_version_id'                    => 'integer',
            'floor_id'                              => 'integer',
            'source_floor_id'                       => 'integer',
            'target_floor_id'                       => 'integer',
            'linked_dungeon_floor_switch_marker_id' => 'integer',
            'direction'                             => FloorCouplingDirection::class,
            'hidden_in_facade'                      => 'boolean',
            'lat'                                   => 'float',
            'lng'                                   => 'float',
        ];
    }

    //    /** @var float Future Laravel-me, please find a better solution for this Q.Q */
    //    private float $ingameX = 0;
    //    private float $ingameY = 0;

    public function getFloorCouplingDirectionAttribute(): string
    {
        // Prevent double setting
        if ($this->floorCouplingDirection !== 'unknown') {
            return $this->floorCouplingDirection;
        }

        /** @var FloorCoupling|null $floorCoupling */
        $floorCoupling = FloorCoupling::where('floor1_id', $this->source_floor_id ?? $this->floor_id)
            ->where('floor2_id', $this->target_floor_id)
            ->first();

        return $this->floorCouplingDirection = ($floorCoupling === null ? 'unknown' : $floorCoupling->direction->value);
    }

    //
    //    /**
    //     * @return float
    //     */
    //    public function getIngameXAttribute(): float
    //    {
    //        return $this->ingameX;
    //    }
    //
    //    /**
    //     * @return float
    //     */
    //    public function getIngameYAttribute(): float
    //    {
    //        return $this->ingameY;
    //    }

    /**
     * @return BelongsTo<MappingVersion, $this>
     */
    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class);
    }

    /**
     * @return BelongsTo<Floor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    /**
     * @return BelongsTo<Floor, $this>
     */
    public function sourceFloor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    /**
     * @return BelongsTo<Floor, $this>
     */
    public function targetFloor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    /**
     * @return HasOne<DungeonFloorSwitchMarker, $this>
     */
    public function linkedDungeonFloorSwitchMarker(): HasOne
    {
        return $this->hasOne(DungeonFloorSwitchMarker::class);
    }

    public function getDungeonId(): ?int
    {
        return $this->floor->dungeon_id;
    }

    public function getMdtDirection(): int
    {
        return match ($this->direction) {
            FloorCouplingDirection::Up   => 1,
            FloorCouplingDirection::Down => -1,
            FloorCouplingDirection::Left => -2,
            default                      => 2,
        };
    }
}
