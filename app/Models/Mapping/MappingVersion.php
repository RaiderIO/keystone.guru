<?php

namespace App\Models\Mapping;

use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\EnemyForcesCheckpoint;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\GameVersion\GameVersion;
use App\Models\Interfaces\CloneForNewMappingVersionInterface;
use App\Models\MapIcon;
use App\Models\MountableArea;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Traits\SeederModel;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Override;

/**
 * @property int         $id
 * @property int         $game_version_id
 * @property int         $dungeon_id
 * @property int         $version
 * @property int         $enemy_forces_required           The amount of total enemy forces required to complete the dungeon.
 * @property int         $enemy_forces_required_teeming   The amount of total enemy forces required to complete the dungeon when Teeming is enabled.
 * @property int         $enemy_forces_shrouded           The amount of enemy forces a regular Shrouded enemy gives in this dungeon.
 * @property int         $enemy_forces_shrouded_zul_gamux The amount of enemy forces the Zul'gamux Shrouded enemy gives in this dungeon.
 * @property int         $timer_max_seconds               The maximum timer (in seconds) that you have to complete the dungeon.
 * @property string|null $mdt_mapping_hash
 * @property int|null    $mdt_addon_version               The MDT addon version this mapping version was imported from (e.g. 6120 for MDT v6.1.20).
 * @property bool        $mdt_changes_pending             True if this mapping version diverges from what MDT ships (created by us, not imported from MDT).
 * @property bool        $facade_enabled                  True if this mapping version uses facades, false if it does not.
 *
 * @property Carbon $updated_at
 * @property Carbon $created_at
 *
 * @property GameVersion $gameVersion
 * @property Dungeon     $dungeon
 *
 * @property EloquentCollection<int, DungeonRoute>             $dungeonRoutes
 * @property EloquentCollection<int, DungeonFloorSwitchMarker> $dungeonFloorSwitchMarkers
 * @property EloquentCollection<int, DungeonStart>             $dungeonStarts
 * @property EloquentCollection<int, DungeonTransport>         $dungeonTransports
 * @property EloquentCollection<int, Enemy>                    $enemies
 * @property EloquentCollection<int, EnemyPack>                $enemyPacks
 * @property EloquentCollection<int, EnemyPatrol>              $enemyPatrols
 * @property EloquentCollection<int, MapIcon>                  $mapIcons
 * @property EloquentCollection<int, MountableArea>            $mountableAreas
 * @property EloquentCollection<int, EnemyForcesCheckpoint>    $enemyForcesCheckpoints
 * @property EloquentCollection<int, FloorUnion>               $floorUnions
 * @property EloquentCollection<int, FloorUnionArea>           $floorUnionAreas
 * @property EloquentCollection<int, NpcEnemyForces>           $npcEnemyForces
 *
 * @mixin Eloquent
 */
class MappingVersion extends Model
{
    /** @use HasFactory<\MappingVersionFactory> */
    use HasFactory;
    use SeederModel;

    protected $visible = [
        'id',
        'game_version_id',
        'dungeon_id',
        'version',
        'enemy_forces_required',
        'enemy_forces_required_teeming',
        'enemy_forces_shrouded',
        'enemy_forces_shrouded_zul_gamux',
        'timer_max_seconds',
        'facade_enabled',
        'mdt_mapping_hash',
        'mdt_addon_version',
        'mdt_changes_pending',
    ];

    protected $fillable = [
        'game_version_id',
        'dungeon_id',
        'version',
        'enemy_forces_required',
        'enemy_forces_required_teeming',
        'enemy_forces_shrouded',
        'enemy_forces_shrouded_zul_gamux',
        'timer_max_seconds',
        'facade_enabled',
        'mdt_mapping_hash',
        'mdt_addon_version',
        'mdt_changes_pending',
        'updated_at',
        'created_at',
    ];

    protected $with = [
        'gameVersion',
        //        'dungeon',
    ];

    public $timestamps = true;

    /** @var EloquentCollection<int, FloorUnion>|null */
    private ?EloquentCollection $cachedFloorUnions = null;

    /** @var array<int, list<FloorUnion>>|null */
    private ?array $cachedFloorUnionsByTargetFloorId = null;

    private ?bool $isLatestForDungeonCache = null;

    protected function casts(): array
    {
        return [
            'game_version_id'                 => 'integer',
            'dungeon_id'                      => 'integer',
            'version'                         => 'integer',
            'enemy_forces_required'           => 'integer',
            'enemy_forces_required_teeming'   => 'integer',
            'enemy_forces_shrouded'           => 'integer',
            'enemy_forces_shrouded_zul_gamux' => 'integer',
            'timer_max_seconds'               => 'integer',
            'facade_enabled'                  => 'integer',
            'mdt_addon_version'               => 'integer',
            'mdt_changes_pending'             => 'boolean',
        ];
    }

    /** @return BelongsTo<GameVersion, $this> */
    public function gameVersion(): BelongsTo
    {
        return $this->belongsTo(GameVersion::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /** @return HasMany<DungeonRoute, $this> */
    public function dungeonRoutes(): HasMany
    {
        return $this->hasMany(DungeonRoute::class);
    }

    /** @return HasMany<DungeonFloorSwitchMarker, $this> */
    public function dungeonFloorSwitchMarkers(): HasMany
    {
        return $this->hasMany(DungeonFloorSwitchMarker::class);
    }

    /** @return HasMany<DungeonStart, $this> */
    public function dungeonStarts(): HasMany
    {
        return $this->hasMany(DungeonStart::class)->orderBy('id');
    }

    /** @return HasMany<DungeonTransport, $this> */
    public function dungeonTransports(): HasMany
    {
        return $this->hasMany(DungeonTransport::class)->orderBy('id');
    }

    /** @return HasMany<Enemy, $this> */
    public function enemies(): HasMany
    {
        return $this->hasMany(Enemy::class)->orderBy('id');
    }

    /** @return HasMany<EnemyPack, $this> */
    public function enemyPacks(): HasMany
    {
        return $this->hasMany(EnemyPack::class);
    }

    /** @return HasMany<EnemyPatrol, $this> */
    public function enemyPatrols(): HasMany
    {
        return $this->hasMany(EnemyPatrol::class);
    }

    /** @return HasMany<MapIcon, $this> */
    public function mapIcons(): HasMany
    {
        return $this->hasMany(MapIcon::class)->whereNotNull('mapping_version_id');
    }

    /** @return HasMany<MountableArea, $this> */
    public function mountableAreas(): HasMany
    {
        return $this->hasMany(MountableArea::class);
    }

    /** @return HasMany<EnemyForcesCheckpoint, $this> */
    public function enemyForcesCheckpoints(): HasMany
    {
        return $this->hasMany(EnemyForcesCheckpoint::class);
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

    /** @return HasMany<NpcEnemyForces, $this> */
    public function npcEnemyForces(): HasMany
    {
        return $this->hasMany(NpcEnemyForces::class);
    }

    public function isLatestForDungeon(): bool
    {
        if ($this->isLatestForDungeonCache === null) {
            $this->isLatestForDungeonCache = MappingVersion::query()
                ->where('dungeon_id', $this->dungeon_id)
                ->where('game_version_id', $this->game_version_id)
                ->max('version') === $this->version;
        }

        return $this->isLatestForDungeonCache ?? false;
    }

    /**
     * Answers isLatestForDungeon() ahead of time, for a caller that looked it up for many mapping versions at once.
     */
    public function setIsLatestForDungeon(bool $isLatestForDungeon): void
    {
        $this->isLatestForDungeonCache = $isLatestForDungeon;
    }

    public function getPrettyName(): string
    {
        $this->load([
            'dungeon' => fn(BelongsTo $query) => $query->without('mappingVersions'),
        ]);

        return sprintf(
            '%s: %s Version %d (%s%d, %s)',
            __($this->gameVersion->name),
            __($this->dungeon->name),
            $this->version,
            !$this->isLatestForDungeon() ? 'previous version, ' : '',
            $this->id,
            $this->created_at,
        );
    }

    public function getTimerUpgradePlusTwoSeconds(): int
    {
        return $this->timer_max_seconds * config('keystoneguru.keystone.timer.plustwofactor');
    }

    public function getTimerUpgradePlusThreeSeconds(): int
    {
        return $this->timer_max_seconds * config('keystoneguru.keystone.timer.plusthreefactor');
    }

    public function getMapIconNearLocation(LatLng $latLng, int $mapIconTypeId): ?MapIcon
    {
        $range = 5;
        /** @var MapIcon|null $mapIcon */
        $mapIcon = $this->mapIcons()
            ->where('lat', '>', $latLng->getLat() - $range)
            ->where('lat', '<', $latLng->getLat() + $range)
            ->where('lng', '>', $latLng->getLng() - $range)
            ->where('lng', '<', $latLng->getLng() + $range)
            ->where('map_icon_type_id', $mapIconTypeId)
            ->first();

        return $mapIcon;
    }

    /**
     * @return EloquentCollection<int, FloorUnion>
     */
    public function getFloorUnionsOnFloor(int $floorId): EloquentCollection
    {
        return $this->getAllFloorUnions()->where('floor_id', $floorId)->values();
    }

    /**
     * @return EloquentCollection<int, FloorUnion>
     */
    public function getFloorUnionsForFloor(Floor $floor): EloquentCollection
    {
        // Looked up for every converted point: a heatmap converts hundreds of thousands of them
        $this->cachedFloorUnionsByTargetFloorId ??= $this->getAllFloorUnions()
            ->groupBy('target_floor_id')
            ->map(static fn(EloquentCollection $floorUnions) => array_values($floorUnions->all()))
            ->all();

        return new EloquentCollection($this->cachedFloorUnionsByTargetFloorId[$floor->id] ?? []);
    }

    public function getFloorUnionForLatLng(
        CoordinatesServiceInterface $coordinatesService,
        LatLng                      $latLng,
    ): ?FloorUnion {
        $floor = $latLng->getFloor();
        if ($floor === null) {
            return null;
        }

        $floorUnions = $this->getFloorUnionsForFloor($floor);

        // Now that we know the floor union candidates, check which floor union we need to use
        $result = null;
        // If we have more than 1 target, we must make a choice based on the floor union areas attached to the floor union
        if ($floorUnions->count() > 1) {
            foreach ($floorUnions as $floorUnion) {
                // We need to translate the target point using this floor union first, before checking the floor union areas
                // Only if the translated point falls in the floor union area, can we properly check if this floor union matches
                $tmpConvertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation($this, $latLng, $floorUnion);
                foreach ($floorUnion->floorUnionAreas as $floorUnionArea) {
                    if ($floorUnionArea->containsPoint($coordinatesService, $tmpConvertedLatLng)) {
                        $result = $floorUnion;
                        break 2;
                    }
                }
            }
        } else {
            $result = $floorUnions->first();
        }

        return $result;
    }

    /**
     * Every floor union of this mapping version, loaded once: coordinate conversions look them up per floor, for
     * every map object on a page.
     *
     * @return EloquentCollection<int, FloorUnion>
     */
    private function getAllFloorUnions(): EloquentCollection
    {
        if ($this->cachedFloorUnions === null) {
            $floorUnions = $this->floorUnions()->get();
            $floors      = $this->relationLoaded('dungeon') && $this->dungeon->relationLoaded('floors') ? $this->dungeon->floors : null;
            Floor::fillRelation($floorUnions, $floors);
            Floor::fillRelation($floorUnions, $floors, 'targetFloor');

            $this->cachedFloorUnions = $floorUnions;
        }

        return $this->cachedFloorUnions;
    }

    /**
     * @return EloquentCollection<int, EnemyPack>
     */
    public function mapContextEnemyPacks(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        /** @var EloquentCollection<int, EnemyPack> $enemyPacks */
        $enemyPacks = $this->enemyPacks()->with([
            'floor',
            'polyline',
            'enemies:enemies.id,enemies.enemy_pack_id',
        ])->get();

        if ($this->facade_enabled && $useFacade) {
            $enemyPacks = $enemyPacks->map(function (EnemyPack $enemyPack) use ($coordinatesService) {
                if ($enemyPack->polyline === null) {
                    return $enemyPack;
                }

                $newFloor = $coordinatesService->convertVerticesForFacade($this, $enemyPack->polyline, $enemyPack->floor);
                $enemyPack->setRelation('floor', $newFloor);
                $enemyPack->floor_id = $newFloor->id;

                return $enemyPack;
            });
        }

        return $enemyPacks;
    }

    /**
     * @return EloquentCollection<int, EnemyPatrol>
     */
    public function mapContextEnemyPatrols(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        /** @var EloquentCollection<int, EnemyPatrol> $enemyPatrols */
        $enemyPatrols = $this->enemyPatrols()->with('floor')->get();

        if ($this->facade_enabled && $useFacade) {
            $enemyPatrols = $enemyPatrols->map(function (EnemyPatrol $enemyPatrol) use ($coordinatesService) {
                if ($enemyPatrol->polyline === null) {
                    return $enemyPatrol;
                }

                $newFloor = $coordinatesService->convertVerticesForFacade($this, $enemyPatrol->polyline, $enemyPatrol->floor);
                $enemyPatrol->setRelation('floor', $newFloor);
                $enemyPatrol->floor_id = $newFloor->id;

                return $enemyPatrol;
            });
        }

        return $enemyPatrols;
    }

    /**
     * @return EloquentCollection<int, MapIcon>
     */
    public function mapContextMapIcons(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        /** @var EloquentCollection<int, MapIcon> $mapIcons */
        $mapIcons = $this->mapIcons()
            ->with(['floor'])
            ->get();

        if ($this->facade_enabled && $useFacade) {
            foreach ($mapIcons as $mapIcon) {
                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this,
                    $mapIcon->getLatLng(),
                );

                $mapIcon->setLatLng($convertedLatLng);
            }
        }

        return $mapIcons;
    }

    /**
     * @return EloquentCollection<int, DungeonFloorSwitchMarker>
     */
    public function mapContextDungeonFloorSwitchMarkers(
        CoordinatesServiceInterface $coordinatesService,
        bool                        $useFacade,
    ): EloquentCollection {
        /** @var EloquentCollection<int, DungeonFloorSwitchMarker> $dungeonFloorSwitchMarkers */
        $dungeonFloorSwitchMarkers = $this->dungeonFloorSwitchMarkers()
            ->whereNull('source_floor_id')
            ->with('floor')
            ->get();

        if ($this->facade_enabled && $useFacade) {
            foreach ($dungeonFloorSwitchMarkers as $dungeonFloorSwitchMarker) {
                // Load some attributes prior to changing the floor_id, otherwise they get messed up
                $dungeonFloorSwitchMarker->setAttribute('source_floor_id', $dungeonFloorSwitchMarker->floor_id);
                $dungeonFloorSwitchMarker->setAttribute('floorCouplingDirection', $dungeonFloorSwitchMarker->getFloorCouplingDirectionAttribute());

                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this,
                    $dungeonFloorSwitchMarker->getLatLng(),
                );

                $dungeonFloorSwitchMarker->setLatLng($convertedLatLng);
            }
        }

        return $dungeonFloorSwitchMarkers;
    }

    /**
     * @return EloquentCollection<int, DungeonStart>
     */
    public function mapContextDungeonStarts(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        /** @var EloquentCollection<int, DungeonStart> $dungeonStarts */
        $dungeonStarts = $this->dungeonStarts()
            ->with(['floor.dungeon', 'targetDungeon'])
            ->get()
            ->append(DungeonStart::DESTINATION_ATTRIBUTES);

        if ($this->facade_enabled && $useFacade) {
            foreach ($dungeonStarts as $dungeonStart) {
                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this,
                    $dungeonStart->getLatLng(),
                );

                $dungeonStart->setLatLng($convertedLatLng);
            }
        }

        return $dungeonStarts;
    }

    /**
     * @return EloquentCollection<int, DungeonTransport>
     */
    public function mapContextDungeonTransports(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        /** @var EloquentCollection<int, DungeonTransport> $dungeonTransports */
        $dungeonTransports = $this->dungeonTransports()
            ->with(['floor'])
            ->get();

        if ($this->facade_enabled && $useFacade) {
            foreach ($dungeonTransports as $dungeonTransport) {
                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this,
                    $dungeonTransport->getLatLng(),
                );

                $dungeonTransport->setLatLng($convertedLatLng);
                $dungeonTransport->convertPathVerticesToFacade($coordinatesService, $this);
            }
        } elseif ($this->facade_enabled) {
            foreach ($dungeonTransports as $dungeonTransport) {
                $dungeonTransport->addFacadePathVertices($coordinatesService, $this);
            }
        }

        return $dungeonTransports;
    }

    /**
     * @return EloquentCollection<int, MountableArea>
     */
    public function mapContextMountableAreas(
        CoordinatesServiceInterface $coordinatesService,
        bool                        $useFacade,
    ): EloquentCollection {
        /** @var EloquentCollection<int, MountableArea> $mountableAreas */
        $mountableAreas = $this->mountableAreas()->with('floor')->get();

        if ($this->facade_enabled && $useFacade) {
            $mountableAreas = $mountableAreas->map(function (MountableArea $mountableArea) use ($coordinatesService) {
                if ($mountableArea->polyline === null) {
                    return $mountableArea;
                }

                $newFloor = $coordinatesService->convertVerticesForFacade($this, $mountableArea->polyline, $mountableArea->floor);
                $mountableArea->setRelation('floor', $newFloor);
                $mountableArea->floor_id = $newFloor->id;

                return $mountableArea;
            });
        }

        return $mountableAreas;
    }

    /**
     * @return EloquentCollection<int, EnemyForcesCheckpoint>
     */
    public function mapContextEnemyForcesCheckpoints(
        CoordinatesServiceInterface $coordinatesService,
        bool                        $useFacade,
    ): EloquentCollection {
        /** @var EloquentCollection<int, EnemyForcesCheckpoint> $enemyForcesCheckpoints */
        $enemyForcesCheckpoints = $this->enemyForcesCheckpoints()
            ->with(['floor'])
            ->get();

        if ($this->facade_enabled && $useFacade) {
            foreach ($enemyForcesCheckpoints as $enemyForcesCheckpoint) {
                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this,
                    $enemyForcesCheckpoint->getLatLng(),
                );

                $enemyForcesCheckpoint->setLatLng($convertedLatLng);
            }
        }

        return $enemyForcesCheckpoints;
    }

    /** @return EloquentCollection<int, FloorUnion> */
    public function mapContextFloorUnions(CoordinatesServiceInterface $coordinatesService, bool $useFacade): EloquentCollection
    {
        return $this->floorUnions;
    }

    /** @return EloquentCollection<int, FloorUnionArea> */
    public function mapContextFloorUnionAreas(
        CoordinatesServiceInterface $coordinatesService,
        bool                        $useFacade,
    ): EloquentCollection {
        return $this->floorUnionAreas;
    }

    #[Override]
    protected static function boot()
    {
        parent::boot();

        // If we create a new mapping version, we must create a complete copy of the previous mapping and re-save that to the database.
        static::created(static function (MappingVersion $newMappingVersion) {
            if ($newMappingVersion->dungeon === null) { // @phpstan-ignore identical.alwaysFalse (no foreign keys: the dungeon row can be missing)
                return;
            }
            // Scope by game_version_id - `version` is only unique per game version, so a dungeon with
            // mapping versions on multiple game versions would otherwise have their `version` numbers
            // interleaved when ordered globally, picking the wrong previous mapping version to clone from.
            /** @var EloquentCollection<int, MappingVersion> $existingMappingVersions */
            $existingMappingVersions = $newMappingVersion->dungeon->mappingVersions()
                ->where('game_version_id', $newMappingVersion->game_version_id)
                ->get();
            // Nothing to do if we don't have an older mapping version
            if ($existingMappingVersions->count() < 2) {
                return;
            }
            // We must get the previous mapping version - that contains the mapping we want to clone
            /** @var MappingVersion $previousMappingVersion */
            $previousMappingVersion = $existingMappingVersions[1];
            // Update the existing fields of the old mapping version to the new version
            $newMappingVersion->update([
                'enemy_forces_required'           => $previousMappingVersion->enemy_forces_required,
                'enemy_forces_required_teeming'   => $previousMappingVersion->enemy_forces_required_teeming,
                'enemy_forces_shrouded'           => $previousMappingVersion->enemy_forces_shrouded,
                'enemy_forces_shrouded_zul_gamux' => $previousMappingVersion->enemy_forces_shrouded_zul_gamux,
                'timer_max_seconds'               => $previousMappingVersion->timer_max_seconds,
            ]);
            $previousMappingVersion->load([
                'dungeonFloorSwitchMarkers',
                'dungeonStarts',
                'dungeonTransports',
                'enemies',
                'enemyPacks.polyline',
                'enemyPatrols',
                'mapIcons',
                'mountableAreas',
                'enemyForcesCheckpoints',
                'floorUnions',
                'floorUnionAreas',
                'npcEnemyForces',
            ]);
            /** @var Collection<int, MappingModelInterface|DungeonFloorSwitchMarker|DungeonStart|DungeonTransport|Enemy|EnemyPack|EnemyPatrol|MapIcon|MountableArea|EnemyForcesCheckpoint|FloorUnion|FloorUnionArea|NpcEnemyForces> $previousMapping */
            $previousMapping = collect()
                ->merge($previousMappingVersion->dungeonFloorSwitchMarkers)
                ->merge($previousMappingVersion->dungeonStarts)
                ->merge($previousMappingVersion->dungeonTransports)
                ->merge($previousMappingVersion->enemies)
                ->merge($previousMappingVersion->enemyPacks)
                ->merge($previousMappingVersion->enemyPatrols)
                ->merge($previousMappingVersion->mapIcons)
                ->merge($previousMappingVersion->mountableAreas)
                ->merge($previousMappingVersion->enemyForcesCheckpoints)
                ->merge($previousMappingVersion->floorUnions)
                ->merge($previousMappingVersion->floorUnionAreas)
                ->merge($previousMappingVersion->npcEnemyForces);
            $idMapping = collect([
                DungeonFloorSwitchMarker::class => collect(),
                DungeonStart::class             => collect(),
                DungeonTransport::class         => collect(),
                Enemy::class                    => collect(),
                EnemyPack::class                => collect(),
                EnemyPatrol::class              => collect(),
                MapIcon::class                  => collect(),
                MountableArea::class            => collect(),
                EnemyForcesCheckpoint::class    => collect(),
                FloorUnion::class               => collect(),
                FloorUnionArea::class           => collect(),
                NpcEnemyForces::class           => collect(),
            ]);

            // Take the giant list of models and re-save them one by one for the new version of the mapping
            foreach ($previousMapping as $model) {
                /** @var Model&CloneForNewMappingVersionInterface $model */
                $newModel = $model->cloneForNewMappingVersion($newMappingVersion);

                /** @var Collection<int, array{oldModel: Model, newModel: Model}> $modelMapping */
                $modelMapping = $idMapping->get($model::class);
                $modelMapping->push([
                    'oldModel' => $model,
                    'newModel' => $newModel,
                ]);
            }
            // Change enemy packs of new enemies
            foreach ($idMapping->get(Enemy::class) ?? [] as $enemyRelationCoupling) {
                /** @var array{oldModel: Enemy, newModel: Enemy} $enemyRelationCoupling */
                $oldEnemyPackId = $enemyRelationCoupling['oldModel']->enemy_pack_id;

                // Find the new ID of the pack
                foreach ($idMapping->get(EnemyPack::class) ?? [] as $enemyPackRelationCoupling) {
                    /** @var array{oldModel: EnemyPack, newModel: EnemyPack} $enemyPackRelationCoupling */
                    if ($enemyPackRelationCoupling['oldModel']->id === $oldEnemyPackId) {
                        $enemyRelationCoupling['newModel']->enemy_pack_id = $enemyPackRelationCoupling['newModel']->id;
                        $enemyRelationCoupling['newModel']->save();
                        break;
                    }
                }

                $oldEnemyForcesCheckpointId = $enemyRelationCoupling['oldModel']->enemy_forces_checkpoint_id;
                if ($oldEnemyForcesCheckpointId !== null) {
                    // Find the new ID of the enemy forces checkpoint
                    foreach ($idMapping->get(EnemyForcesCheckpoint::class) ?? [] as $enemyForcesCheckpointRelationCoupling) {
                        /** @var array{oldModel: EnemyForcesCheckpoint, newModel: EnemyForcesCheckpoint} $enemyForcesCheckpointRelationCoupling */
                        if ($enemyForcesCheckpointRelationCoupling['oldModel']->id === $oldEnemyForcesCheckpointId) {
                            $enemyRelationCoupling['newModel']->update([
                                'enemy_forces_checkpoint_id' => $enemyForcesCheckpointRelationCoupling['newModel']->id,
                            ]);
                            break;
                        }
                    }
                }

                $oldEnemyPatrolId = $enemyRelationCoupling['oldModel']->enemy_patrol_id;
                if ($oldEnemyPatrolId !== null) {
                    // Find the new ID of the enemy patrol
                    foreach ($idMapping->get(EnemyPatrol::class) ?? [] as $enemyPatrolRelationCoupling) {
                        /** @var array{oldModel: EnemyPatrol, newModel: EnemyPatrol} $enemyPatrolRelationCoupling */
                        if ($enemyPatrolRelationCoupling['oldModel']->id === $oldEnemyPatrolId) {
                            $enemyRelationCoupling['newModel']->update([
                                'enemy_patrol_id' => $enemyPatrolRelationCoupling['newModel']->id,
                            ]);
                            break;
                        }
                    }
                }
            }
            // Change linked dungeon floor switch markers to point at their new sibling clone
            foreach ($idMapping->get(DungeonFloorSwitchMarker::class) ?? [] as $dungeonFloorSwitchMarkerRelationCoupling) {
                /** @var array{oldModel: DungeonFloorSwitchMarker, newModel: DungeonFloorSwitchMarker} $dungeonFloorSwitchMarkerRelationCoupling */
                $oldLinkedDungeonFloorSwitchMarkerId = $dungeonFloorSwitchMarkerRelationCoupling['oldModel']->linked_dungeon_floor_switch_marker_id;
                if ($oldLinkedDungeonFloorSwitchMarkerId === null) {
                    continue;
                }

                // Find the new ID of the linked dungeon floor switch marker
                $newLinkedDungeonFloorSwitchMarkerId = null;
                foreach ($idMapping->get(DungeonFloorSwitchMarker::class) as $linkedDungeonFloorSwitchMarkerRelationCoupling) {
                    /** @var array{oldModel: DungeonFloorSwitchMarker, newModel: DungeonFloorSwitchMarker} $linkedDungeonFloorSwitchMarkerRelationCoupling */
                    if ($linkedDungeonFloorSwitchMarkerRelationCoupling['oldModel']->id === $oldLinkedDungeonFloorSwitchMarkerId) {
                        $newLinkedDungeonFloorSwitchMarkerId = $linkedDungeonFloorSwitchMarkerRelationCoupling['newModel']->id;
                        break;
                    }
                }

                // The old link may already be dangling (pointing at a marker outside this mapping
                // version), in which case there is no new sibling to point at - null it out rather
                // than silently carrying over a pointer into the previous mapping version's id space.
                $dungeonFloorSwitchMarkerRelationCoupling['newModel']->update([
                    'linked_dungeon_floor_switch_marker_id' => $newLinkedDungeonFloorSwitchMarkerId,
                ]);
            }
            // Change linked dungeon transports to point at their new sibling clone
            $newDungeonTransportIds = ($idMapping->get(DungeonTransport::class) ?? collect())->mapWithKeys(
                /** @param array{oldModel: DungeonTransport, newModel: DungeonTransport} $coupling */
                static fn(array $coupling) => [$coupling['oldModel']->id => $coupling['newModel']->id],
            );
            foreach ($idMapping->get(DungeonTransport::class) ?? [] as $dungeonTransportRelationCoupling) {
                /** @var array{oldModel: DungeonTransport, newModel: DungeonTransport} $dungeonTransportRelationCoupling */
                $oldLinkedDungeonTransportId = $dungeonTransportRelationCoupling['oldModel']->linked_dungeon_transport_id;
                if ($oldLinkedDungeonTransportId === null) {
                    continue;
                }

                $dungeonTransportRelationCoupling['newModel']->update([
                    'linked_dungeon_transport_id' => $newDungeonTransportIds->get($oldLinkedDungeonTransportId),
                ]);
            }
            // Change floor unions of floor union areas
            foreach ($idMapping->get(FloorUnionArea::class) ?? [] as $floorUnionAreaRelationCoupling) {
                /** @var array{oldModel: FloorUnionArea, newModel: FloorUnionArea} $floorUnionAreaRelationCoupling */
                $oldFloorUnionId = $floorUnionAreaRelationCoupling['oldModel']->floor_union_id;

                // Find the new ID of the floor union
                foreach ($idMapping->get(FloorUnion::class) ?? [] as $floorUnionRelationCoupling) {
                    /** @var array{oldModel: FloorUnion, newModel: FloorUnion} $floorUnionRelationCoupling */
                    if ($floorUnionRelationCoupling['oldModel']->id === $oldFloorUnionId) {
                        $floorUnionAreaRelationCoupling['newModel']->update([
                            'floor_union_id' => $floorUnionRelationCoupling['newModel']->id,
                        ]);
                        break;
                    }
                }
            }
        });

        // Deleting a mapping version also causes their relations to be deleted (as does creating a mapping version duplicates them)
        static::deleting(static function (MappingVersion $mappingVersion) {
            $mappingVersion->dungeonFloorSwitchMarkers()->delete();
            $mappingVersion->dungeonStarts()->delete();
            $mappingVersion->dungeonTransports()->delete();
            $mappingVersion->enemies()->delete();
            foreach ($mappingVersion->enemyPacks()->with('polyline')->get() as $enemyPack) {
                $enemyPack->delete();
            }

            foreach ($mappingVersion->enemyPatrols as $enemyPatrol) {
                $enemyPatrol->delete();
            }

            // A mass delete on the relation skips MapIcon::deleting (via HasLinkedAwakenedObelisk),
            // which is what cleans up map_object_to_awakened_obelisk_links
            foreach ($mappingVersion->mapIcons as $mapIcon) {
                $mapIcon->delete();
            }
            foreach ($mappingVersion->mountableAreas as $mountableArea) {
                $mountableArea->delete();
            }
            $mappingVersion->enemyForcesCheckpoints()->delete();
            $mappingVersion->floorUnions()->delete();
            $mappingVersion->floorUnionAreas()->delete();
            $mappingVersion->npcEnemyForces()->delete();
        });
    }
}
