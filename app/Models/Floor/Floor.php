<?php

namespace App\Models\Floor;

use App\Logic\Structs\MapBounds;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\EnemyForcesCheckpoint;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\MapIcon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\MountableArea;
use App\Models\Speedrun\DungeonSpeedrunRequiredNpc;
use App\Models\Traits\HasLatLng;
use App\Models\Traits\SeederModel;
use App\Models\User;
use Eloquent;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * @property int         $id
 * @property int         $dungeon_id
 * @property int         $index
 * @property int         $display_order                      Position in floor lists, before index; lets a continent list its zones north to south without renumbering its map tiles
 * @property int|null    $mdt_sub_level
 * @property int|null    $ui_map_id
 * @property string|null $map_name                           The map name that Blizzard gives to this floor
 * @property string      $name
 * @property bool        $default
 * @property bool        $facade
 * @property bool        $facade_navigation                  On a facade floor: hovering a floor union area highlights it, clicking it navigates to that floor
 * @property int         $min_enemy_size
 * @property int         $max_enemy_size
 * @property int|null    $enemy_engagement_max_range         When generating dungeon routes, this is the maximum range from engagement of an enemy where we consider enemies in the mapping to match up
 * @property int|null    $enemy_engagement_max_range_patrols The max range after which we're considering patrols
 * @property float       $ingame_min_x
 * @property float       $ingame_min_y
 * @property float       $ingame_max_x
 * @property float       $ingame_max_y
 * @property int|null    $percentage_display_zoom
 * @property int|null    $zoom_max
 * @property bool        $active
 * @property float|null  $enemy_pack_margin                  Overrides the global enemy pack margin (c.map.enemypack.margin in JS) for this floor when set
 *
 * @property Dungeon         $dungeon
 * @property FloorUnion|null $floorUnion
 *
 * @property EloquentCollection<int, Enemy>                      $enemies
 * @property EloquentCollection<int, EnemyPack>                  $enemypacks
 * @property EloquentCollection<int, EnemyPatrol>                $enemypatrols
 * @property EloquentCollection<int, MapIcon>                    $mapIcons
 * @property EloquentCollection<int, DungeonFloorSwitchMarker>   $dungeonFloorSwitchMarkers
 * @property EloquentCollection<int, MountableArea>              $mountableAreas
 * @property EloquentCollection<int, EnemyForcesCheckpoint>      $enemyForcesCheckpoints
 * @property EloquentCollection<int, FloorUnion>                 $floorUnions
 * @property EloquentCollection<int, FloorUnionArea>             $floorUnionAreas
 * @property EloquentCollection<int, Enemy>                      $enemiesForExport
 * @property EloquentCollection<int, EnemyPack>                  $enemyPacksForExport
 * @property EloquentCollection<int, EnemyPatrol>                $enemyPatrolsForExport
 * @property EloquentCollection<int, MapIcon>                    $mapIconsForExport
 * @property EloquentCollection<int, DungeonFloorSwitchMarker>   $dungeonFloorSwitchMarkersForExport
 * @property EloquentCollection<int, DungeonStart>               $dungeonStartsForExport
 * @property EloquentCollection<int, DungeonTransport>           $dungeonTransportsForExport
 * @property EloquentCollection<int, MountableArea>              $mountableAreasForExport
 * @property EloquentCollection<int, EnemyForcesCheckpoint>      $enemyForcesCheckpointsForExport
 * @property EloquentCollection<int, FloorUnion>                 $floorUnionsForExport
 * @property EloquentCollection<int, FloorUnionArea>             $floorUnionAreasForExport
 * @property EloquentCollection<int, FloorCoupling>              $floorCouplings
 * @property EloquentCollection<int, DungeonSpeedrunRequiredNpc> $dungeonSpeedrunRequiredNpcs
 * @property EloquentCollection<int, Floor>                      $connectedFloors
 * @property EloquentCollection<int, Floor>                      $directConnectedFloors
 * @property EloquentCollection<int, Floor>                      $reverseConnectedFloors
 *
 * @method static Builder<self> active()
 * @method static Builder<self> displayOrdered()
 * @method static Builder<self> indexOrFacade(MappingVersion $mappingVersion, int $floorIndex, MapFacadeStyle $mapFacadeStyle)
 * @method static Builder<self> defaultOrFacade(MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle)
 *
 * @mixin Eloquent
 */
class Floor extends Model implements MappingModelInterface
{
    /** @use HasFactory<\Database\Factories\FloorFactory> */
    use HasFactory;
    use HasLatLng;
    use SeederModel;

    // Can map certain floors to others here, so that we can put enemies that are on their own floor (like some final
    // bosses) and put them on the main floor without introducing a 2nd floor.
    public const array UI_MAP_ID_MAPPING = [
        // Court of Stars
        762 => 761,
        763 => 761,
        // Siege of Boralus
        876 => 1162,
        // Kul Tiras -> Siege of Boralus
        895 => 1162,
        // Tiragarde Sound -> Siege of Boralus
        //        1533 => 1162, // Bastion -> Siege of Boralus ????
        // Brackenhide Hollow
        2106 => 2096,
        // Mists of Tirna Scithe
        1565 => 1669,
        // Ardenweald -> Mists of Tirna Scithe
        // Temple of the Jade Serpent
        430 => 429,
        // Algeth'ar Academy
        2099 => 2097,
        // Ruby Life Pools (Dragon Isles zone)
        1978 => 2095,
        // Nokhud Offensive
        2023 => 2093,
        // City of Threads,
        2216 => 2357,
        // City of Threads (Lower) -> City of Echoes
        // The Dawnbreaker
        2215 => 2359,
        // Harrowfall -> The Dawnbreaker
        // Twilight Highlands -> Grim Batol
        241 => 293,
        // Karazhan
        809 => 350, // Servant's Quarters
        810 => 351, // Upper Livery Stables
        811 => 352, // The Banquet Hall
        812 => 353, // The Guest Chambers
        813 => 354, // Opera Hall Balcony
        814 => 355, // Master's Terrace
        815 => 356, // Lower Broken Stair
        816 => 357, // Upper Broken Stair
        817 => 358, // The Menagerie
        818 => 359, // Guardian's Library
        819 => 360, // Library Floor
        820 => 361, // Upper Library
        821 => 362, // Gamesman's Hall
        822 => 363, // Netherspace
    ];

    /**
     * Some IDs which are open world, and we cannot resolve to a dungeon floor.
     */
    public const array UI_MAP_ID_OPEN_WORLD = [
        // Unknown
        0,
        // Eastern Kingdoms
        13,
        // Deadwind Pass
        42,
        // Broken Isles
        619,
        // Azsuna
        630,
        // Highmountain
        650,
        // Suramar
        680,
        // Mechagon
        1490,
        // Mechagon
        1493,
        // Revendreth
        1525,
        // Maldraxxus
        1536,
        // The Shadowlands
        1550,
        // Torghast
        1804,
        1896,
        1914,
        // Bastion
        1533,
        1813,
        // Maldraxxus
        1814,
        // Fungal Terminus
        1819,
        // Pit of Anguish
        1820,
        // The Root Cellar
        1825,
        // Tazavesh, the Veiled Market
        2016,
        // Resonant Peaks
        2059,
        // Vault of the Incarnates
        2119,
        2120,
        2121,
        2122,
        2123,
        2124,
        2125,
        2126,
        // Ohn'ahran Plains
        2129,
        // The Forbidden Reach
        2151,
        // Abberus
        2170,
        // The Ringing Deeps
        2214,
        // The Nighthold
        2220,
        // Isle of Dorn
        2248,
        // Khaz Algar
        2274,
        // Hall of Awakening
        2322,
        // Dornogal
        2339,
        // Undermine
        2346,
        // Slayer's Rise
        2397,
        // Tazavesh
        2472,
        // ???
        1411,
        1414,
        1421,
        1436,
        1450,
        1897,
        1916,
        1918,
        2116,
        2137,
        2138,
        2324,
        2399,
    ];

    public const int DARKFLAME_CLEFT_SHADOW_REALM_UI_MAP_ID = 2304;

    protected $fillable = [
        'dungeon_id',
        'index',
        'display_order',
        'mdt_sub_level',
        'ui_map_id',
        'map_name',
        'name',
        'default',
        'facade',
        'facade_navigation',
        'min_enemy_size',
        'max_enemy_size',
        'enemy_engagement_max_range',
        'enemy_engagement_max_range_patrols',
        'ingame_min_x',
        'ingame_min_y',
        'ingame_max_x',
        'ingame_max_y',
        'percentage_display_zoom',
        'zoom_max',
        'active',
        'enemy_pack_margin',
    ];

    public $timestamps = false;

    public $hidden = [
        'dungeon_id',
        'mdt_sub_level',
        'ui_map_id',
        'map_name',
        'enemy_engagement_max_range',
        'enemy_engagement_max_range_patrols',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enemy_pack_margin' => 'float',
        ];
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /** @return HasMany<Enemy, $this> */
    public function enemies(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(Enemy::class)
            ->where('enemies.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<EnemyPack, $this> */
    public function enemypacks(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(EnemyPack::class)
            ->where('enemy_packs.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<EnemyPatrol, $this> */
    public function enemypatrols(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(EnemyPatrol::class)
            ->where('enemy_patrols.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<MapIcon, $this> */
    public function mapIcons(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(MapIcon::class)->whereNull('dungeon_route_id')
            ->where('map_icons.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<MountableArea, $this> */
    public function mountableAreas(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(MountableArea::class)
            ->where('mountable_areas.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<EnemyForcesCheckpoint, $this> */
    public function enemyForcesCheckpoints(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(EnemyForcesCheckpoint::class)
            ->where('enemy_forces_checkpoints.mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<DungeonFloorSwitchMarker, $this> */
    public function dungeonFloorSwitchMarkers(?MappingVersion $mappingVersion = null): HasMany
    {
        return $this->hasMany(DungeonFloorSwitchMarker::class)
            ->where('mapping_version_id', ($mappingVersion ?? $this->dungeon->getCurrentMappingVersionOrFail())->id);
    }

    /** @return HasMany<Enemy, $this> */
    public function enemiesForExport(): HasMany
    {
        return $this->hasMany(Enemy::class)->orderBy('id');
    }

    /** @return HasMany<EnemyPack, $this> */
    public function enemyPacksForExport(): HasMany
    {
        return $this->hasMany(EnemyPack::class)->with('polyline')->orderBy('id');
    }

    /** @return HasMany<EnemyPatrol, $this> */
    public function enemyPatrolsForExport(): HasMany
    {
        return $this->hasMany(EnemyPatrol::class)->with('mdtPolyline')->orderBy('id');
    }

    /** @return HasMany<MapIcon, $this> */
    public function mapIconsForExport(): HasMany
    {
        return $this->hasMany(MapIcon::class)->whereNotNull('mapping_version_id')->orderBy('id');
    }

    /** @return HasMany<MountableArea, $this> */
    public function mountableAreasForExport(): HasMany
    {
        return $this->hasMany(MountableArea::class)->orderBy('id');
    }

    /** @return HasMany<EnemyForcesCheckpoint, $this> */
    public function enemyForcesCheckpointsForExport(): HasMany
    {
        return $this->hasMany(EnemyForcesCheckpoint::class)->orderBy('id');
    }

    /** @return HasMany<FloorUnion, $this> */
    public function floorUnionsForExport(): HasMany
    {
        return $this->hasMany(FloorUnion::class)->orderBy('id');
    }

    /** @return HasMany<FloorUnionArea, $this> */
    public function floorUnionAreasForExport(): HasMany
    {
        return $this->hasMany(FloorUnionArea::class)->orderBy('id');
    }

    /** @return HasMany<DungeonFloorSwitchMarker, $this> */
    public function dungeonFloorSwitchMarkersForExport(): HasMany
    {
        return $this->hasMany(DungeonFloorSwitchMarker::class)->orderBy('id');
    }

    /** @return HasMany<DungeonStart, $this> */
    public function dungeonStartsForExport(): HasMany
    {
        return $this->hasMany(DungeonStart::class)->orderBy('id');
    }

    /** @return HasMany<DungeonTransport, $this> */
    public function dungeonTransportsForExport(): HasMany
    {
        return $this->hasMany(DungeonTransport::class)->orderBy('id');
    }

    /** @return HasMany<FloorCoupling, $this> */
    public function floorCouplings(): HasMany
    {
        return $this->hasMany(FloorCoupling::class, 'floor1_id');
    }

    /** @return HasMany<FloorUnion, $this> */
    public function floorUnions(): HasMany
    {
        return $this->hasMany(FloorUnion::class);
    }

    /** @return HasMany<FloorUnionArea, $this> */
    public function floorUnionAreas(): HasMany
    {
        return $this->hasMany(FloorUnionArea::class);
    }

    /**
     * If this floor is in a union to another floor (this floor will not contain enemies and delegates it to this other floor instead)
     */
    /** @return HasOne<FloorUnion, $this> */
    public function floorUnion(): HasOne
    {
        return $this->hasOne(FloorUnion::class, 'target_floor_id');
    }

    /**
     * @return Collection<int, Floor> A list of all connected floors, regardless of direction
     */
    public function connectedFloors(): Collection
    {
        return $this->directConnectedFloors->merge($this->reverseConnectedFloors);
    }

    /** @return BelongsToMany<Floor, $this> */
    public function directConnectedFloors(): BelongsToMany
    {
        return $this->belongsToMany(Floor::class, 'floor_couplings', 'floor1_id', 'floor2_id');
    }

    /** @return BelongsToMany<Floor, $this> */
    public function reverseConnectedFloors(): BelongsToMany
    {
        return $this->belongsToMany(Floor::class, 'floor_couplings', 'floor2_id', 'floor1_id');
    }

    /** @return HasMany<DungeonSpeedrunRequiredNpc, $this> */
    public function dungeonSpeedrunRequiredNpcs(): HasMany
    {
        return $this->hasMany(DungeonSpeedrunRequiredNpc::class);
    }

    /**
     * Scope a query to only include active floors.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('floors.active', 1);
    }

    /**
     * Replaces any existing ordering, so it also applies to relations that already order by index.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function displayOrdered(Builder $query): Builder
    {
        return $query->reorder('floors.display_order')->orderBy('floors.index');
    }

    /**
     * @param  Builder<self> $builder
     * @return Builder<self>
     */
    #[Scope]
    protected function indexOrFacade(
        Builder        $builder,
        MappingVersion $mappingVersion,
        int            $floorIndex,
        MapFacadeStyle $mapFacadeStyle,
    ): Builder {
        $useFacade = ($mapFacadeStyle === MapFacadeStyle::Facade) && $mappingVersion->facade_enabled;

        if ($useFacade && User::shouldUseFacadeNavigation($mappingVersion, $mapFacadeStyle)) {
            // Resolve the requested floor, facade or not, otherwise fall back to the facade floor
            return $builder->where(
                static fn(Builder $builder) => $builder->where('index', $floorIndex)
                    ->orWhere('facade', 1),
            )->orderByRaw('(`index` = ?) DESC', [$floorIndex])
                ->orderByDesc('facade')
                ->limit(1);
        }

        // Facade should be FORCED to use floor index 1
        if ($useFacade && $floorIndex > 1) {
            $floorIndex = 1;
        }

        // Either grab the facade floor, or grab the requested floor _as long as it's not the facade floor_, otherwise return the default floor
        return $builder->where(
            static fn(Builder $builder) => $builder->when(
                $useFacade,
                static fn(Builder $builder) => $builder->where('facade', 1)->orWhere('default', 1),
            )->when(
                !$useFacade,
                static fn(Builder $builder) => $builder->where('facade', 0)
                    ->where(static function (Builder $builder) use ($floorIndex) {
                        // Either try to resolve the actual floor, or revert to the default if not found
                        $builder->where('index', $floorIndex)
                            ->orWhere('default', 1);
                    }),
            ),
        )->when($useFacade, static fn(Builder $builder) => $builder->orderByDesc('facade'))
            ->when(
                !$useFacade,
                static fn(Builder $builder) => $builder
                    ->orderByRaw('(`index` = ?) DESC', [$floorIndex]) // preferred match first
                    ->orderByDesc('default'), // fallback if index not found
            )
            ->limit(1);
    }

    /**
     * @param  Builder<self> $builder
     * @return Builder<self>
     */
    #[Scope]
    protected function defaultOrFacade(Builder $builder, MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): Builder
    {
        $useFacade = ($mapFacadeStyle === MapFacadeStyle::Facade) && $mappingVersion->facade_enabled;

        return $builder->where(static function (Builder $builder) {
            $builder->where('facade', 1)
                ->orWhere('default', 1);
        })->orderByDesc($useFacade ? 'facade' : 'default')
            ->limit(1);
    }

    public function getDungeonId(): ?int
    {
        return $this->dungeon_id;
    }

    public function getMapBounds(): MapBounds
    {
        return new MapBounds($this->ingame_min_x, $this->ingame_min_y, $this->ingame_max_x, $this->ingame_max_y);
    }

    public static function isUiMapIdOpenWorld(int $uiMapId): bool
    {
        return in_array($uiMapId, self::UI_MAP_ID_OPEN_WORLD);
    }

    /**
     * Gives every model its $relation floor out of $floors instead of querying it. A floor that $floors does not hold
     * is still queried, and without $floors all of them are.
     *
     * @param EloquentCollection<int, covariant Model> $models all of one class, $relation a BelongsTo to a floor
     * @param Collection<int, Floor>|null              $floors
     */
    public static function fillRelation(EloquentCollection $models, ?Collection $floors, string $relation = 'floor'): void
    {
        $first = $models->first();
        if ($first === null) {
            return;
        }

        if ($floors === null) {
            $models->load($relation);

            return;
        }

        /** @var BelongsTo<Floor, Model> $belongsTo */
        $belongsTo  = $first->{$relation}();
        $foreignKey = $belongsTo->getForeignKeyName();
        $floorsById = $floors->keyBy('id');

        $unresolved = $models->filter(static function (Model $model) use ($floorsById, $foreignKey, $relation): bool {
            $floorId = $model->getAttribute($foreignKey);
            $floor   = $floorId === null ? null : $floorsById->get($floorId);
            if ($floorId !== null && $floor === null) {
                return true;
            }

            $model->setRelation($relation, $floor);

            return false;
        });

        if ($unresolved->isNotEmpty()) {
            $unresolved->values()->load($relation);
        }
    }
}
