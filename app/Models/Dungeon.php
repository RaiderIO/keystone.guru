<?php

namespace App\Models;

use App\Logic\MDT\Conversion;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Interfaces\CombatLogCriterionModelInterface;
use App\Models\Interfaces\TracksPageViewInterface;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcType;
use App\Models\Speedrun\DungeonSpeedrunDifficulty;
use App\Models\Speedrun\DungeonSpeedrunRequiredNpc;
use App\Models\Spell\Spell;
use App\Models\Traits\HasCombatLogCriterion;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use Eloquent;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Override;
use UnexpectedValueException;

/**
 * @property int      $id                  The ID of this Dungeon.
 * @property int      $expansion_id        The linked expansion to this dungeon.
 * @property int      $zone_id             The ID of the location that WoW has given this dungeon.
 * @property int|null $map_id              The ID of the map (used internally in the game, used for simulation craft purposes). 0 is a real map (Eastern Kingdoms), null means unknown.
 * @property int|null $instance_id         The ID of the instance (used internally in the game, used for MDT mapping export purposes)
 * @property int|null $challenge_mode_id   The ID of the M+ for this dungeon (used internally in the game, used for ARC)
 * @property int      $mdt_id              The ID that MDT has given this dungeon.
 * @property bool     $raid                True if the dungeon is actually a raid, false if it is not.
 * @property string   $name                The name of the dungeon.
 * @property string   $abbreviation        HOV for Halls of Valor, GAMBIT for Tazavesh: Gambit etc.
 * @property string   $slug                The url friendly slug of the dungeon.
 * @property string   $key                 Shorthand key of the dungeon.
 * @property bool     $heatmap_enabled     True if this dungeon has a heatmap enabled, false if it does not.
 * @property bool     $speedrun_enabled    True if this dungeon has a speedrun enabled, false if it does not.
 * @property int      $views               The number of views this dungeon has had.
 * @property bool     $active              True if this dungeon is active, false if it is not.
 * @property bool     $has_wallpaper       True if this dungeon has a wallpaper to show as a background.
 * @property bool     $mdt_supported       True if MDT is supported for this dungeon, false if it is not.
 * @property int|null $min_suggested_level The lowest character level this dungeon is suggested for, if any.
 * @property int|null $max_suggested_level The highest character level this dungeon is suggested for, if any.
 *
 * @property Expansion $expansion
 *
 * @property EloquentCollection<int, MappingVersion>             $mappingVersions
 * @property EloquentCollection<int, Floor>                      $floors
 * @property EloquentCollection<int, Floor>                      $activeFloors
 * @property EloquentCollection<int, DungeonRoute>               $dungeonRoutes
 * @property EloquentCollection<int, DungeonRoute>               $dungeonRoutesForExport
 * @property EloquentCollection<int, Npc>                        $npcs
 * @property EloquentCollection<int, Enemy>                      $enemies
 * @property EloquentCollection<int, EnemyPack>                  $enemyPacks
 * @property EloquentCollection<int, EnemyPatrol>                $enemyPatrols
 * @property EloquentCollection<int, MapIcon>                    $mapIcons
 * @property EloquentCollection<int, DungeonFloorSwitchMarker>   $dungeonFloorSwitchMarkers
 * @property EloquentCollection<int, MountableArea>              $mountableAreas
 * @property EloquentCollection<int, DungeonSpeedrunRequiredNpc> $dungeonSpeedrunRequiredNpcs
 * @property EloquentCollection<int, DungeonSpeedrunDifficulty>  $dungeonSpeedrunDifficulties
 * @property EloquentCollection<int, Spell>                      $spells
 *
 * @method static Builder<Dungeon> active()
 * @method static Builder<Dungeon> inactive()
 * @method static Builder<Dungeon> factionSelectionRequired()
 *
 * @mixin Eloquent
 */
class Dungeon extends Model implements CombatLogCriterionModelInterface, MappingModelInterface, TracksPageViewInterface
{
    use HasCombatLogCriterion;

    public const PAGE_VIEW_SOURCE_VIEW_DUNGEON               = 1;
    public const PAGE_VIEW_SOURCE_VIEW_DUNGEON_EMBED         = 2;
    public const PAGE_VIEW_SOURCE_VIEW_DUNGEON_HEATMAP_EMBED = 3;

    /** Keys of the dungeons that have no jpg under images/dungeons in the assets repository: its url is a 404. */
    private const array KEYS_WITHOUT_LINK_PREVIEW_IMAGE = [
        'orgrimmarhorrificvision',
        'stormwindcityhorrificvision',
        'auchindoun',
        'bloodmaul_slag_mines',
        'onyxias_lair',
        'theargentcoliseum',
        'theeyeofeternity',
        'theobsidiansanctum',
        'therubysanctum',
        'vaultofarchavon',
        'gruuls_lair',
        'magtheridons_lair',
        'onyxias_lair_classic',
        'ruins_of_ahnqiraj_classic',
        'kalimdor',
        'eastern_kingdoms',
        'the_drowned_city',
        'kroldok_stronghold',
        'alcaz_prison',
        'blackmaw_hold',
        'shapers_terrace',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'floor_count',
        'mdt_supported',
    ];

    protected $fillable = [
        'expansion_id',
        'active',
        'has_wallpaper',
        'raid',
        'heatmap_enabled',
        'speedrun_enabled',
        'zone_id',
        'map_id',
        'instance_id',
        'challenge_mode_id',
        'mdt_id',
        'name',
        'abbreviation',
        'key',
        'slug',
        'views',
        'min_suggested_level',
        'max_suggested_level',
    ];

    public $with = [
        'expansion',
    ];

    public $hidden = [
        'expansion_id',
        'map_id',
        'challenge_mode_id',
        'heatmap_enabled',
        'speedrun_enabled',
        'views',
        'active',
        'mdt_id',
        'zone_id',
        'instance_id',
        'pivot',
    ];

    public $timestamps = false;

    /**
     * https://stackoverflow.com/a/34485411/771270
     */
    #[Override]
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getMdtSupportedAttribute(): bool
    {
        return Conversion::hasMDTDungeonName($this->key);
    }

    /**
     * @return int The amount of floors this dungeon has.
     */
    public function getFloorCountAttribute(): int
    {
        if (array_key_exists('floors_count', $this->attributes)) {
            return (int)$this->attributes['floors_count'];
        }

        return $this->floors->count();
    }

    /**
     * Gets the amount of enemy forces that this dungeon has mapped (non-zero enemy_forces on NPCs)
     *
     * @return array<string, int|array<int, bool>|float>
     */
    public function getEnemyForcesMappedStatusAttribute(): array
    {
        $result = [];
        $npcs   = [];

        $this->npcs->load('npcEnemyForces');

        // Loop through all floors
        foreach ($this->npcs as $npc) {
            /** @var Npc $npc */
            if ($npc->classification_id < NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS]) {
                /** @var NpcEnemyForces|null $npcEnemyForces */
                $npcEnemyForces = $npc->enemyForcesByMappingVersion();

                $npcs[$npc->id] = ($npcEnemyForces?->enemy_forces ?? -1) >= 0; // @phpstan-ignore nullsafe.neverNull
            }
        }

        // Calculate which ones are unmapped
        $unmappedCount = 0;
        foreach ($npcs as $id => $npc) {
            if (!$npc) {
                $unmappedCount++;
            }
        }

        $total              = count($npcs);
        $result['npcs']     = $npcs;
        $result['unmapped'] = $unmappedCount;
        $result['total']    = $total;
        $result['percent']  = $total <= 0 ? 0 : 100 - (($unmappedCount / $total) * 100);

        return $result;
    }

    /** @return BelongsTo<Expansion, $this> */
    public function expansion(): BelongsTo
    {
        return $this->belongsTo(Expansion::class);
    }

    /** @return HasMany<MappingVersion, $this> */
    public function mappingVersions(): HasMany
    {
        return $this->hasMany(MappingVersion::class)->orderByDesc('mapping_versions.version');
    }

    /**
     * The mapping version the game version shows for this dungeon: its own, or else the one of the game version it
     * inherits from. Mapping versions are numbered per game version, so code creating one picks its game version's
     * latest from mappingVersions itself.
     */
    public function getCurrentMappingVersionForGameVersion(GameVersion $gameVersion): ?MappingVersion
    {
        $mappingVersion = $this->getCurrentMappingVersionForGameVersionId($gameVersion->id);
        if ($mappingVersion === null && $gameVersion->parent_game_version_id !== null) {
            $mappingVersion = $this->getCurrentMappingVersionForGameVersionId($gameVersion->parent_game_version_id);
        }

        return $mappingVersion;
    }

    /**
     * Gets the current mapping version for the dungeon for the given game version, or otherwise the default game version.
     * This will aim to return a mapping version for this dungeon as much as possible.
     *
     * @param  GameVersion|null    $gameVersion The game version to look for first; null to start at the user's game version.
     * @param  User|null           $user        The user whose game version is the fallback; null for a guest or a non-HTTP caller.
     * @return MappingVersion|null
     */
    public function getCurrentMappingVersion(?GameVersion $gameVersion, ?User $user): ?MappingVersion
    {
        $result = null;

        // Attempt to load the current mapping version for the given game version
        if ($gameVersion !== null) {
            $result = $this->getCurrentMappingVersionForGameVersion($gameVersion);
        }

        // If we didn't find a mapping version for the given game version, fall back to the user's game version
        if ($result === null) {
            $gameVersionService = app(GameVersionServiceInterface::class);
            $result             = $this->getCurrentMappingVersionForGameVersion($gameVersionService->getGameVersion($user, GuestContext::none()))
                // It could be that the dungeon has no mapping for the user's game version, so we fall back to the default
                ?? $this->getCurrentMappingVersionOrDefault(null);
        }

        return $result;
    }

    /**
     * Gets the current mapping version for the given game version, or otherwise the system default: the default game
     * version's, then the most recent one. Never consults the viewer, so it is what code below the request layer uses.
     *
     * @param  GameVersion|null    $gameVersion The game version to look for first; null to go straight to the default.
     * @return MappingVersion|null
     */
    public function getCurrentMappingVersionOrDefault(?GameVersion $gameVersion): ?MappingVersion
    {
        return ($gameVersion === null ? null : $this->getCurrentMappingVersionForGameVersion($gameVersion))
            ?? $this->getCurrentMappingVersionForGameVersion(
                $gameVersion?->key === GameVersion::DEFAULT_GAME_VERSION ? $gameVersion : GameVersion::getDefaultGameVersion(),
            )
            // Maybe someone is viewing a dungeon for non-default game version A, while using non-default game version B,
            // and the mapping for game version B does not exist yet. So just take what we can get.
            ?? $this->getMostRecentMappingVersion();
    }

    /**
     * @param  GameVersion|null $gameVersion The game version to look for first; null to go straight to the fallback.
     * @param  User|null        $user        The user whose game version is the fallback; null for the system default.
     * @return MappingVersion
     */
    public function getCurrentMappingVersionOrFail(?GameVersion $gameVersion = null, ?User $user = null): MappingVersion
    {
        $mappingVersion = $user === null ?
            $this->getCurrentMappingVersionOrDefault($gameVersion) :
            $this->getCurrentMappingVersion($gameVersion, $user);

        return $mappingVersion ?? throw new UnexpectedValueException(
            sprintf('Dungeon %d has no mapping version', $this->id),
        );
    }

    /**
     * Whether the game version shows this dungeon: through a mapping version of its own, or of the game version it
     * inherits from.
     */
    public function isShownInGameVersion(GameVersion $gameVersion): bool
    {
        return $this->getCurrentMappingVersionForGameVersion($gameVersion) !== null;
    }

    public function hasMappingVersionForGameVersion(GameVersion $gameVersion): bool
    {
        return $this->mappingVersions()->where('game_version_id', $gameVersion->id)->exists();
    }

    /** @return HasMany<Floor, $this> */
    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class)->orderBy('index');
    }

    /** @return BelongsToMany<Spell, $this> */
    public function spells(): BelongsToMany
    {
        return $this->belongsToMany(Spell::class, 'spell_dungeons');
    }

    /** @return HasMany<Floor, $this> */
    public function activeFloors(): HasMany
    {
        return $this->floors()->active();
    }

    /**
     * @param  bool                  $withFacadeNavigation Also return the non-facade floors when the facade floor offers facade navigation
     * @return HasMany<Floor, $this>
     */
    public function floorsForMapFacade(MappingVersion $mappingVersion, ?bool $useFacade = null, bool $withFacadeNavigation = false): HasMany
    {
        $useFacade ??= $mappingVersion->facade_enabled;

        if ($useFacade && $withFacadeNavigation && User::shouldUseFacadeNavigation($mappingVersion, MapFacadeStyle::Facade)) {
            return $this->hasMany(Floor::class)->orderBy('index');
        }

        // If we use facade
        // If we have facade, only return facade floor
        // Otherwise, return all non-facade floors

        return $this->hasMany(Floor::class)
            ->where(static function (Builder $builder) use ($mappingVersion, $useFacade) {
                $builder->when(!$useFacade, static function (Builder $builder) {
                    $builder->where('facade', 0);
                })->when($useFacade, static function (Builder $builder) use ($mappingVersion, $useFacade) {
                    if ($mappingVersion->facade_enabled) {
                        $builder->where('facade', $useFacade);
                    } else {
                        $builder->where('facade', 0);
                    }
                });
            })
            ->orderBy('index');
    }

    /**
     * @return EloquentCollection<int, Floor> Every floor in the order a floor list shows them, from the loaded floors
     */
    public function getDisplayOrderedFloors(): EloquentCollection
    {
        // Explicitly load the relation so this also works on dungeons hydrated in a collection (preventLazyLoading)
        $this->loadMissing('floors');

        return $this->floors->sortBy([['display_order', 'asc'], ['index', 'asc']])->values();
    }

    /**
     * The active floors of floorsForMapFacade() in display order, from the loaded floors instead of a query of its own.
     *
     * @param  bool                           $withFacadeNavigation Also return the non-facade floors when the facade floor offers facade navigation
     * @return EloquentCollection<int, Floor>
     */
    public function getActiveFloorsForMapFacade(MappingVersion $mappingVersion, ?bool $useFacade = null, bool $withFacadeNavigation = false): EloquentCollection
    {
        $useFacade ??= $mappingVersion->facade_enabled;

        $activeFloors = $this->getDisplayOrderedFloors()->filter(static fn(Floor $floor): bool => (bool)$floor->active);

        if ($useFacade && $withFacadeNavigation && User::shouldUseFacadeNavigation($mappingVersion, MapFacadeStyle::Facade)) {
            return $activeFloors->values();
        }

        $facade = $useFacade && $mappingVersion->facade_enabled;

        return $activeFloors->filter(static fn(Floor $floor): bool => (bool)$floor->facade === $facade)->values();
    }

    /** @return HasMany<DungeonRoute, $this> */
    public function dungeonRoutes(): HasMany
    {
        return $this->hasMany(DungeonRoute::class);
    }

    /** @return HasMany<DungeonRoute, $this> */
    public function dungeonRoutesForExport(): HasMany
    {
        return $this->dungeonRoutes()->where('demo', true);
    }

    /**
     * This relationship is a bit backwards but it's useful for finding routes in a current season.
     *
     * @return HasMany<SeasonDungeon, $this>
     */
    public function seasonDungeons(): HasMany
    {
        return $this->hasMany(SeasonDungeon::class);
    }

    /**
     * Only a dungeon that is or was part of a Mythic+ season has key levels and affixes. Raids, and dungeons that are
     * only on the site for completeness, never were.
     */
    public function hasBeenInSeason(): bool
    {
        return $this->seasonDungeons()->exists();
    }

    /** @return BelongsToMany<Npc, $this> */
    public function npcs(): BelongsToMany
    {
        return $this->belongsToMany(Npc::class, 'npc_dungeons', 'dungeon_id', 'npc_id');
    }

    /** @return HasManyThrough<Enemy, Floor, $this> */
    public function enemies(): HasManyThrough
    {
        return $this->hasManyThrough(Enemy::class, Floor::class);
    }

    /** @return HasManyThrough<EnemyPack, Floor, $this> */
    public function enemyPacks(): HasManyThrough
    {
        return $this->hasManyThrough(EnemyPack::class, Floor::class);
    }

    /** @return HasManyThrough<EnemyPatrol, Floor, $this> */
    public function enemyPatrols(): HasManyThrough
    {
        return $this->hasManyThrough(EnemyPatrol::class, Floor::class);
    }

    /** @return HasManyThrough<MapIcon, Floor, $this> */
    public function mapIcons(): HasManyThrough
    {
        return $this->hasManyThrough(MapIcon::class, Floor::class)
            ->where(static fn(Builder $builder) => $builder
                ->whereNull('dungeon_route_id'));
    }

    /** @return HasManyThrough<DungeonFloorSwitchMarker, Floor, $this> */
    public function dungeonFloorSwitchMarkers(): HasManyThrough
    {
        return $this->hasManyThrough(DungeonFloorSwitchMarker::class, Floor::class);
    }

    /** @return HasManyThrough<MountableArea, Floor, $this> */
    public function mountableAreas(): HasManyThrough
    {
        return $this->hasManyThrough(MountableArea::class, Floor::class);
    }

    /** @return HasManyThrough<DungeonSpeedrunRequiredNpc, Floor, $this> */
    public function dungeonSpeedrunRequiredNpcs(): HasManyThrough
    {
        return $this->hasManyThrough(DungeonSpeedrunRequiredNpc::class, Floor::class);
    }

    /** @return HasMany<DungeonSpeedrunDifficulty, $this> */
    public function dungeonSpeedrunDifficulties(): HasMany
    {
        return $this->hasMany(DungeonSpeedrunDifficulty::class);
    }

    /**
     * Scope a query to only the Siege of Boralus dungeon.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function factionSelectionRequired(Builder $query): Builder
    {
        return $query->whereIn('key', [/*DungeonKey::SIEGE_OF_BORALUS->value,*/
            DungeonKey::THE_NEXUS->value,
        ]);
    }

    /**
     * Scope a query to only include active dungeons.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('dungeons.active', 1);
    }

    /**
     * Scope a query to only include inactive dungeons.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function inactive(Builder $query): Builder
    {
        return $query->where('dungeons.active', 0);
    }

    /**
     * Scope a query to only include dungeons that have a mapping version for the game version, or for the game
     * version it inherits from.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function forGameVersion(Builder $query, GameVersion $gameVersion): Builder
    {
        return $query->whereHas('mappingVersions', function (Builder $query) use ($gameVersion) {
            $query->whereIn('game_version_id', $gameVersion->getMappingVersionGameVersionIds());
        });
    }

    public function getFacadeFloor(): ?Floor
    {
        return $this->floors->first(static fn(Floor $floor) => $floor->facade);
    }

    /**
     * @return array<int, int>
     */
    public function getNpcsMinMaxHealth(MappingVersion $mappingVersion): array
    {
        // toBase(): through the relation, get() would add the pivot columns to this aggregate's select
        $result = $this->npcs()
            ->toBase()
            ->selectRaw('MIN(nh.health * (COALESCE(nh.percentage, 100) / 100)) AS min_health,
                     MAX(nh.health * (COALESCE(nh.percentage, 100) / 100)) AS max_health')
            // Ensure that there's at least one enemy by having this join
            ->join('enemies', 'enemies.npc_id', 'npcs.id')
            ->join('npc_healths as nh', function (JoinClause $join) use ($mappingVersion) {
                $join->on('nh.npc_id', '=', 'npcs.id')
                    ->where('nh.game_version_id', '=', $mappingVersion->game_version_id);
            })
            ->where('enemies.mapping_version_id', $mappingVersion->id)
            ->where('classification_id', '<', NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS])
            ->where('npc_type_id', '!=', NpcType::CRITTER)
            ->whereIn('aggressiveness', [
                NpcAggressiveness::Aggressive,
                NpcAggressiveness::Unfriendly,
                NpcAggressiveness::Awakened,
            ])
            // If we don't show em - don't take em into account for health calculations
            ->where(function ($query) {
                $query->whereNull('enemies.seasonal_type')
                    ->orWhere('enemies.seasonal_type', '!=', EnemySeasonalType::MdtPlaceholder);
            })
            ->first();

        return [
            (int)$result?->min_health > 0 ? (int)$result?->min_health : 10000,
            (int)$result?->max_health > 0 ? (int)$result?->max_health : 10000,
        ];
    }

    public function loadMappingVersions(): self
    {
        if ($this->relationLoaded('mappingVersions')) {
            return $this;
        }

        $this->load([
            'mappingVersions' => function (HasMany $query) {
                // Prevent circular reference loading - we also don't need it because WE are the dungeon
                $query->without('dungeon')
                    ->orderByDesc('mapping_versions.version');
            },
        ]);

        return $this;
    }

    /**
     * For write paths that act on the current mapping version (or number the next one after it): an already-loaded
     * relation does not see rows written since it was loaded.
     */
    public function reloadMappingVersions(): self
    {
        return $this->unsetRelation('mappingVersions')->loadMappingVersions();
    }

    public function hasMappingVersionWithSeasons(): bool
    {
        return $this->loadMappingVersions()->mappingVersions->contains(static fn(MappingVersion $mappingVersion) => $mappingVersion->gameVersion->has_seasons);
    }

    /**
     * @return Collection<int, GameVersion>
     */
    public function getMappingVersionGameVersions(): Collection
    {
        return $this->loadMappingVersions()->mappingVersions->map(static fn(MappingVersion $mappingVersion) => $mappingVersion->gameVersion)->unique('id');
    }

    public function getImageLink(): ?string
    {
        return $this->getImageUrl();
    }

    public function getImageUrl(): string
    {
        return ksgAssetImage(sprintf('dungeons/%s/%s.webp', $this->expansion->key, $this->key));
    }

    /**
     * Link preview crawlers do not all render webp, so previews keep the jpg.
     *
     * Finds the expansion's key by its fixed id, so a page that did not load the expansion needs no query for it.
     *
     * @return string|null Null when the dungeon has no such image; the link preview then shows the logo.
     */
    public function getLinkPreviewImageUrl(): ?string
    {
        if (in_array($this->key, self::KEYS_WITHOUT_LINK_PREVIEW_IMAGE, true)) {
            return null;
        }

        $expansionKey = array_search($this->expansion_id, Expansion::ALL, true) ?: $this->expansion->key;

        return ksgAssetImage(sprintf('dungeons/%s/%s.jpg', $expansionKey, $this->key));
    }

    public function getImage32Url(): string
    {
        return ksgAssetImage(sprintf('dungeons/%s/%s_3-2.jpg', $this->expansion->key, $this->key));
    }

    public function getImageTransparentUrl(): string
    {
        return ksgAssetImage(sprintf('dungeons/%s/%s_transparent.png', $this->expansion->key, $this->key));
    }

    public function getImageWallpaperUrl(): string
    {
        return ksgAssetImage(sprintf('dungeons/%s/%s_wallpaper.jpg', $this->expansion->key, $this->key));
    }

    public function hasImageWallpaper(): bool
    {
        return $this->has_wallpaper;
    }

    /**
     * True if this dungeon is a whole open-world continent (one zone per floor) rather than an instance.
     */
    public function isContinent(): bool
    {
        return DungeonKey::tryFrom($this->key)?->isContinent() ?? false;
    }

    /**
     * True if Raider.IO has heatmap data for this dungeon: its data is collected per Mythic+ season, so it needs one.
     */
    public function hasHeatmapData(?Season $season): bool
    {
        return $season !== null;
    }

    public function getSelectorGroup(): DungeonSelectorGroup
    {
        if ($this->isContinent()) {
            return DungeonSelectorGroup::WORLD;
        }

        return $this->raid ? DungeonSelectorGroup::RAID : DungeonSelectorGroup::DUNGEON;
    }

    /**
     * Finds the expansion key (one of the {@see Expansion} EXPANSION_* constants) that a dungeon or raid key belongs to.
     */
    public static function findExpansionByKey(string $key): ?string
    {
        return DungeonKey::tryFrom($key)?->expansionKey() ?? RaidKey::tryFrom($key)?->expansionKey();
    }

    /**
     * All known dungeon and raid keys, grouped by the expansion key they belong to. Raids come after
     * the dungeons of the same expansion.
     *
     * @return array<string, list<string>>
     */
    public static function allKeysByExpansionKey(): array
    {
        $result = [];

        foreach ([DungeonKey::casesByExpansionKey(), RaidKey::casesByExpansionKey()] as $casesByExpansionKey) {
            foreach ($casesByExpansionKey as $expansionKey => $cases) {
                foreach ($cases as $case) {
                    $result[$expansionKey][] = $case->value;
                }
            }
        }

        return $result;
    }

    /**
     * All known dungeon and raid keys.
     *
     * @return list<string>
     */
    public static function allKeys(): array
    {
        return array_merge(...array_values(self::allKeysByExpansionKey()));
    }

    /**
     * Gets the list of speedrun difficulty IDs (see {@see DungeonDifficulty}) that are enabled for this dungeon.
     *
     * @return list<int>
     */
    public function getEnabledSpeedrunDifficulties(): array
    {
        return array_values($this->dungeonSpeedrunDifficulties
            ->map(static fn(DungeonSpeedrunDifficulty $dungeonSpeedrunDifficulty): int => $dungeonSpeedrunDifficulty->difficulty)
            ->all());
    }

    /**
     * Gets the difficulties (raid sizes) that are enabled for this dungeon, in {@see DungeonDifficulty} case order.
     *
     * @return list<DungeonDifficulty>
     */
    public function getEnabledDungeonDifficulties(): array
    {
        $enabledSpeedrunDifficulties = $this->getEnabledSpeedrunDifficulties();

        return array_values(array_filter(
            DungeonDifficulty::cases(),
            static fn(DungeonDifficulty $dungeonDifficulty) => in_array($dungeonDifficulty->value, $enabledSpeedrunDifficulties, true),
        ));
    }

    /**
     * Replaces the dungeon's enabled speedrun difficulties with the given list.
     *
     * @param list<int> $difficulties
     */
    public function syncSpeedrunDifficulties(array $difficulties): void
    {
        $this->dungeonSpeedrunDifficulties()->delete();

        foreach (array_unique($difficulties) as $difficulty) {
            $this->dungeonSpeedrunDifficulties()->create(['difficulty' => $difficulty]);
        }
    }

    public function getDungeonId(): ?int
    {
        return $this->id;
    }

    public function trackPageView(?User $user, string $sessionId, int $source = 0): bool
    {
        // Handle route views counting
        if ($result = PageView::trackPageView($user, $sessionId, $this->id, Dungeon::class, $source)) {
            // Do not update the updated_at time - triggering a refresh of the thumbnails
            $this->timestamps = false;

            $this->update(['views' => ++$this->views]);
        }

        return $result;
    }

    private function getCurrentMappingVersionForGameVersionId(int $gameVersionId): ?MappingVersion
    {
        return $this->asStandaloneMappingVersion(
            $this->loadMappingVersions()->mappingVersions->firstWhere('game_version_id', $gameVersionId),
        );
    }

    /**
     * The mapping version with the highest number, whichever game version it is for.
     */
    private function getMostRecentMappingVersion(): ?MappingVersion
    {
        // Every game version numbers its own mapping versions, so several can share the highest number
        return $this->asStandaloneMappingVersion(
            $this->loadMappingVersions()->mappingVersions->sortBy([['version', 'desc'], ['id', 'desc']])->first(),
        );
    }

    private function asStandaloneMappingVersion(?MappingVersion $mappingVersion): ?MappingVersion
    {
        // Eloquent flags every model of a multi-row relation for lazy-load prevention, but callers use the
        // current version as a standalone model, the same as a single-row query would return it.
        if ($mappingVersion !== null) {
            $mappingVersion->preventsLazyLoading = false;
        }

        return $mappingVersion;
    }

    /**
     * @param User|null $user The user whose dungeon context to resolve; null for the system default. The request
     *                        layer resolves a guest's own choice through RequestViewContext instead.
     *
     * @return Dungeon Gets the user's dungeon context or the default dungeon if none could be found
     */
    public static function getUserOrDefaultDungeon(?User $user): Dungeon
    {
        /** @var DungeonServiceInterface $dungeonService */
        $dungeonService = App::make(DungeonServiceInterface::class);

        return $dungeonService->getDungeonContext($user, GuestContext::none());
    }

    #[Override]
    public static function boot(): void
    {
        parent::boot();

        static::deleting(static fn(Model $model) => false);
    }
}
