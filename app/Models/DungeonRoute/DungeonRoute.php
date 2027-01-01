<?php

namespace App\Models\DungeonRoute;

use App\Logic\Utils\HtmlSanitizer;
use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\AffixGroup\AffixGroupCoupling;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\DungeonStart;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Expansion;
use App\Models\Faction;
use App\Models\File;
use App\Models\Floor\Floor;
use App\Models\GameServerRegion;
use App\Models\Interfaces\TracksPageViewInterface;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use App\Models\MapIcon;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\MDTImport;
use App\Models\PageView;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\PublishedState;
use App\Models\RouteAttribute;
use App\Models\Season;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Traits\GeneratesPublicKey;
use App\Models\Traits\HasMetrics;
use App\Models\Traits\LoadsMissingRelations;
use App\Models\Traits\Reportable;
use App\Models\Traits\SerializesDates;
use App\Models\Traits\Taggable;
use App\Models\User;
use App\Models\UserPinnedDungeonRoute;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use Database\Factories\DungeonRoute\DungeonRouteFactory;
use Eloquent;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;
use UnexpectedValueException;

/**
 * @property int                          $id
 * @property string                       $public_key
 * @property string|null                  $vanity_key
 * @property int                          $author_id
 * @property int                          $dungeon_id
 * @property int|null                     $mapping_version_id
 * @property int|null                     $season_id
 * @property int                          $faction_id
 * @property int|null                     $team_id
 * @property int                          $published_state_id
 * @property int|null                     $dungeon_start_id
 * @property string|null                  $clone_of
 * @property int|null                     $upgrade_of_dungeon_route_id
 * @property DungeonRouteDraftSource|null $draft_source                    Null on a route that is not a draft; see getEffectiveDraftSource()
 * @property string|null                  $ai_client_name                  The name the creating OAuth client registered itself with
 * @property DungeonRouteAiProvider|null  $ai_provider                     The provider of the model that created the route through the MCP server; set once, never removed, inherited by clones
 * @property string|null                  $ai_model                        The model id the creating agent reported
 * @property bool                         $ai_managed                      Whether an AI client created this very route through the MCP server and may still delete it; false on clones and upgrade drafts, and cleared once a user changes the route on the website
 * @property string                       $title
 * @property string                       $description
 * @property int|null                     $level_min
 * @property int|null                     $level_max
 * @property int                          $seasonal_index
 * @property int                          $enemy_forces
 * @property bool                         $teeming
 * @property bool                         $demo
 * @property array<string, mixed>         $setup                           Attribute
 * @property bool                         $is_upgrade_draft                Attribute
 * @property bool                         $has_upgrade_draft               Attribute
 * @property bool                         $has_thumbnail                   Attribute
 * @property int                          $has_enemy_forces                Computed column added by CoverageService::selectRaw()
 * @property int                          $mapping_version_game_version_id Computed column added by AjaxDungeonRouteController::get()'s selectRaw()
 * @property string                       $pull_gradient
 * @property bool                         $pull_gradient_apply_always
 * @property int                          $dungeon_difficulty
 * @property int                          $views
 * @property int                          $views_embed
 * @property int                          $popularity
 * @property float                        $rating
 * @property int                          $rating_count
 * @property Carbon                       $thumbnail_refresh_queued_at
 * @property Carbon                       $thumbnail_updated_at
 * @property Carbon|null                  $last_accessed_at
 * @property Carbon|null                  $last_hero_at
 * @property Carbon                       $updated_at
 * @property Carbon|null                  $content_updated_at
 * @property Carbon|null                  $made_private_at
 * @property Carbon                       $created_at
 * @property Carbon                       $published_at
 * @property Carbon|null                  $expires_at
 *
 * @property MappingVersion|null               $mappingVersion
 * @property Dungeon                           $dungeon
 * @property Path                              $route
 * @property Season|null                       $season
 * @property Faction                           $faction
 * @property User|null                         $author                Can be null in case of temporary route
 * @property MDTImport                         $mdtImport
 * @property Team|null                         $team
 * @property PublishedState                    $publishedState
 * @property DungeonRouteScheduledPublish|null $scheduledPublish
 * @property ChallengeModeRun|null             $challengeModeRun      Is only set if route is created through API
 * @property DungeonRoute|null                 $upgradeOfDungeonRoute
 * @property DungeonRoute|null                 $upgradeDraft
 *
 * @property EloquentCollection<int, CharacterClassSpecialization>     $specializations
 * @property EloquentCollection<int, CharacterClass>                   $classes
 * @property EloquentCollection<int, CharacterRace>                    $races
 * @property EloquentCollection<int, DungeonRoutePlayerSpecialization> $playerSpecializations
 * @property EloquentCollection<int, DungeonRoutePlayerClass>          $playerClasses
 * @property EloquentCollection<int, DungeonRoutePlayerRace>           $playerRaces
 * @property EloquentCollection<int, AffixGroup>                       $affixes
 * @property EloquentCollection<int, DungeonRouteAffixGroup>           $affixGroups
 * @property EloquentCollection<int, DungeonRouteRating>               $ratings
 * @property EloquentCollection<int, DungeonRouteFavorite>             $favorites
 * @property EloquentCollection<int, LiveSession>                      $liveSessions
 * @property EloquentCollection<int, Brushline>                        $brushLines
 * @property EloquentCollection<int, Path>                             $paths
 * @property EloquentCollection<int, Arrow>                            $arrows
 * @property EloquentCollection<int, Polygon>                          $polygons
 * @property EloquentCollection<int, MapText>                          $mapTexts
 * @property EloquentCollection<int, KillZone>                         $killZones
 * @property EloquentCollection<int, LiveSessionOverpulledEnemy>       $overpulledEnemies
 * @property EloquentCollection<int, DungeonRouteEnemyRaidMarker>      $enemyRaidMarkers
 * @property EloquentCollection<int, MapIcon>                          $mapIcons
 * @property EloquentCollection<int, MapIcon>                          $routeMapIcons
 * @property EloquentCollection<int, PageView>                         $pageViews
 * @property EloquentCollection<int, Tag>                              $tags
 * @property EloquentCollection<int, RouteAttribute>                   $routeAttributes
 * @property EloquentCollection<int, DungeonRouteAttribute>            $routeAttributesRaw
 * @property EloquentCollection<int, DungeonRouteThumbnailJob>         $dungeonRouteThumbnailJobs
 * @property EloquentCollection<int, DungeonRouteThumbnail>            $dungeonRouteThumbnails
 * @property EloquentCollection<int, File>                             $thumbnails
 * @property EloquentCollection<int, File>                             $heroThumbnails
 *
 * @method static Builder<self> visible()
 * @method static Builder<self> visibleWithUnlisted()
 *
 * @mixin Eloquent
 */
class DungeonRoute extends Model implements TracksPageViewInterface
{
    use GeneratesPublicKey;

    /** @use HasFactory<DungeonRouteFactory> */
    use HasFactory;
    use HasMetrics;
    use LoadsMissingRelations;
    use Taggable;
    use Reportable;
    use SerializesDates;

    public const int PAGE_VIEW_SOURCE_VIEW_ROUTE    = 1;
    public const int PAGE_VIEW_SOURCE_VIEW_EMBED    = 2;
    public const int PAGE_VIEW_SOURCE_PRESENT_ROUTE = 3;

    public const int TITLE_MAX_LENGTH = 80;

    public const int AI_MODEL_MAX_LENGTH = 100;

    /** Shown on the route's card and saved on their own; saving a change of one drops the cached cards. */
    private const array CARD_ATTRIBUTES = [
        'enemy_forces',
        'published_at',
    ];

    /** The published states in which anyone, not only the author and their team, can open the route. */
    public const array OPEN_TO_ANYONE_PUBLISHED_STATE_IDS = [
        PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        PublishedState::ALL[PublishedState::WORLD],
    ];

    /** The published states in which every member of the route's team can open the route. */
    public const array OPEN_TO_TEAM_PUBLISHED_STATE_IDS = [
        PublishedState::ALL[PublishedState::TEAM],
        ...self::OPEN_TO_ANYONE_PUBLISHED_STATE_IDS,
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'setup',
        'has_thumbnail',
        'has_team',
        'published',
        'is_upgrade_draft',
        'has_upgrade_draft',
    ];

    protected $hidden = [
        'id',
        'author_id',
        'upgrade_of_dungeon_route_id',
        'dungeon_id',
        'faction_id',
        'team_id',
        'unlisted',
        'demo',
        'killZones',
        'faction',
        'pageViews',
        'specializations',
        'races',
        'classes',
        'ratings',
        'created_at',
        'updated_at',
        'content_updated_at',
        'expires_at',
        'thumbnail_refresh_queued_at',
        'thumbnail_updated_at',
        'last_accessed_at',
        'last_hero_at',
        'published_at',
        'published_state_id',
        'published_state',
    ];

    /**
     * Columns without a database default that a route is created without on several paths (imports, clones,
     * try routes, combat log routes); a strict-mode insert omitting them is rejected.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'description'                => '',
        'teeming'                    => 0,
        'pull_gradient'              => '',
        'pull_gradient_apply_always' => 0,
    ];

    protected $fillable = [
        'id',
        'public_key',
        'vanity_key',
        'clone_of',
        'upgrade_of_dungeon_route_id',
        'draft_source',
        'ai_client_name',
        'ai_provider',
        'ai_model',
        'author_id',
        'dungeon_id',
        'mapping_version_id',
        'season_id',
        'faction_id',
        'team_id',
        'published_state_id',
        'dungeon_start_id',
        'teeming',
        'title',
        'description',
        'dungeon_difficulty',
        'seasonal_index',
        'level_min',
        'level_max',
        'expires_at',
        'enemy_forces',
        'views',
        'views_embed',
        'popularity',
        'rating',
        'rating_count',
        'thumbnail_refresh_queued_at',
        'thumbnail_updated_at',
        'pull_gradient',
        'pull_gradient_apply_always',
    ];

    protected function casts(): array
    {
        return [
            'ai_provider'                 => DungeonRouteAiProvider::class,
            'ai_managed'                  => 'boolean',
            'thumbnail_refresh_queued_at' => 'datetime',
            'thumbnail_updated_at'        => 'datetime',
            'last_accessed_at'            => 'datetime',
            'last_hero_at'                => 'datetime',
            'published_at'                => 'datetime',
            'expires_at'                  => 'datetime',
            'created_at'                  => 'datetime',
            'updated_at'                  => 'datetime',
            'content_updated_at'          => 'datetime',
            'made_private_at'             => 'datetime',
            'enemy_forces'                => 'integer',
            'demo'                        => 'integer',
            'level_min'                   => 'integer',
            'level_max'                   => 'integer',
            'rating'                      => 'float',
            'draft_source'                => DungeonRouteDraftSource::class,
        ];
    }

    /**
     * https://stackoverflow.com/a/34485411/771270
     */
    #[Override]
    public function getRouteKeyName(): string
    {
        return 'public_key';
    }

    #[Override]
    public function getRouteKey(): string
    {
        return $this->vanity_key ?? $this->public_key;
    }

    #[Override]
    public function resolveRouteBinding($value, $field = null): ?static
    {
        if ($field !== null) {
            /** @var static|null */
            return parent::resolveRouteBinding($value, $field);
        }

        /** @var static|null */
        return $this->where('vanity_key', $value)->first() ?? $this->where('public_key', $value)->first();
    }

    /**
     * @return array<string, mixed> The setup as used in the front-end.
     */
    public function getSetupAttribute(): array
    {
        // Telescope has an issue where somehow it doesn't have these relations loaded and causes crashes.
        // loadMissing keeps that guarantee without re-querying when the relations were already eager loaded.
        $this->loadMissing('faction');
        $partySlots = $this->getPartySlots();

        // Keyed by slot, without the ones that are not set: the front-end looks up a member's class and race by that key
        return [
            'faction'         => $this->faction,
            'specializations' => $partySlots->pluck('specialization')->filter(),
            'classes'         => $partySlots->pluck('class')->filter(),
            'races'           => $partySlots->pluck('race')->filter(),
        ];
    }

    /**
     * The party by member, up to the last one with anything set.
     *
     * @return Collection<int, array{class: CharacterClass|null, specialization: CharacterClassSpecialization|null, race: CharacterRace|null}>
     */
    public function getPartySlots(): Collection
    {
        $this->loadMissing(['classes', 'specializations', 'races']);

        $classes         = $this->keyByPartySlot($this->classes);
        $specializations = $this->keySpecializationsByPartySlot($classes);
        $races           = $this->keyByPartySlot($this->races);

        $slots    = collect();
        $lastSlot = max([-1, ...array_keys($classes + $specializations + $races)]);
        for ($slot = 0; $slot <= $lastSlot; $slot++) {
            $slots->push([
                'class'          => $classes[$slot] ?? null,
                'specialization' => $specializations[$slot] ?? null,
                'race'           => $races[$slot] ?? null,
            ]);
        }

        return $slots;
    }

    /**
     * Specializations without a slot were not saved in the order of the classes, so they go to a member of their own class
     * first. What is left belongs to a class that was saved once for several members, and goes to a member without a class.
     *
     * @param  array<int, CharacterClass>               $classes by slot
     * @return array<int, CharacterClassSpecialization>
     */
    private function keySpecializationsByPartySlot(array $classes): array
    {
        [$withoutSlot, $withSlot] = $this->specializations->partition($this->hasNoPartySlot(...));

        $result    = $this->keyByPartySlot($withSlot);
        $unmatched = [];
        foreach ($withoutSlot as $specialization) {
            $slot = array_find_key(
                $classes,
                static fn(CharacterClass $characterClass, int $slot): bool => !isset($result[$slot]) &&
                    $characterClass->id === $specialization->character_class_id,
            );

            if ($slot === null) {
                $unmatched[] = $specialization;
            } else {
                $result[$slot] = $specialization;
            }
        }

        $slot = 0;
        foreach ($unmatched as $specialization) {
            while (isset($result[$slot]) || isset($classes[$slot])) {
                $slot++;
            }

            $result[$slot] = $specialization;
        }

        return $result;
    }

    private function hasNoPartySlot(Model $model): bool
    {
        return $model->getRelationValue('pivot')->getAttribute('slot') === null;
    }

    /**
     * Rows without a slot take the free ones in the order they were saved, so the n-th row belongs to the n-th member.
     *
     * @template TModel of Model
     *
     * @param  EloquentCollection<int, TModel> $models
     * @return array<int, TModel>
     */
    private function keyByPartySlot(EloquentCollection $models): array
    {
        [$withoutSlot, $withSlot] = $models->partition($this->hasNoPartySlot(...));

        $result = [];
        foreach ($withSlot as $model) {
            $result[(int)$model->getRelationValue('pivot')->getAttribute('slot')] = $model;
        }

        $slot = 0;
        foreach ($withoutSlot as $model) {
            while (isset($result[$slot])) {
                $slot++;
            }

            $result[$slot] = $model;
        }

        return $result;
    }

    public function getTitleSlug(): string
    {
        // IF the title is somehow not set, we return the dungeon title, slugged
        return Str::slug(
            empty($this->title) ? __($this->dungeon->name, [], 'en_US') : $this->title,
            '-',
            null,
        );
    }

    /**
     * The description as HTML that is safe to render as-is. The stored value is not trusted, so it is sanitised
     * on every read; text without a `<` cannot form a tag and skips the parse.
     */
    public function getSanitizedDescription(): string
    {
        $description = $this->description ?? '';

        if (!str_contains($description, '<')) {
            return $description;
        }

        return new HtmlSanitizer()->sanitize($description, false);
    }

    /**
     * Serialised routes (ajax listings, save responses) carry the sanitised description.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        if (array_key_exists('description', $attributes)) {
            $attributes['description'] = $this->getSanitizedDescription();
        }

        return $attributes;
    }

    /** @return BelongsTo<MappingVersion, $this> */
    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class);
    }

    /**
     * The mapping version shares the route's dungeon once that is loaded: it is the same dungeon, and whatever is read
     * through either - its floors, most of all - is then read once.
     */
    public function getMappingVersionOrFail(): MappingVersion
    {
        $mappingVersion = $this->mappingVersion ?? throw new UnexpectedValueException(
            sprintf('Dungeon route %d has no mapping version', $this->id),
        );

        if (
            $mappingVersion->dungeon_id === $this->dungeon_id &&
            $this->relationLoaded('dungeon') &&
            !$mappingVersion->relationLoaded('dungeon')
        ) {
            $mappingVersion->setRelation('dungeon', $this->dungeon);
        }

        return $mappingVersion;
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /** @return HasMany<Brushline, $this> */
    public function brushLines(): HasMany
    {
        return $this->hasMany(Brushline::class)->orderBy('id');
    }

    /** @return HasMany<Path, $this> */
    public function paths(): HasMany
    {
        return $this->hasMany(Path::class)->orderBy('id');
    }

    /** @return HasMany<Arrow, $this> */
    public function arrows(): HasMany
    {
        return $this->hasMany(Arrow::class)->orderBy('id');
    }

    /** @return HasMany<Polygon, $this> */
    public function polygons(): HasMany
    {
        return $this->hasMany(Polygon::class)->orderBy('id');
    }

    /** @return HasMany<MapText, $this> */
    public function mapTexts(): HasMany
    {
        return $this->hasMany(MapText::class)->orderBy('id');
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<Faction, $this> */
    public function faction(): BelongsTo
    {
        return $this->belongsTo(Faction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<CharacterClassSpecialization, $this> */
    public function specializations(): BelongsToMany
    {
        return $this->belongsToMany(CharacterClassSpecialization::class, 'dungeon_route_player_specializations')
            ->withPivot('slot')
            ->orderBy('dungeon_route_player_specializations.id');
    }

    /** @return HasMany<DungeonRoutePlayerSpecialization, $this> */
    public function playerSpecializations(): HasMany
    {
        return $this->hasMany(DungeonRoutePlayerSpecialization::class);
    }

    /** @return HasMany<DungeonRouteAttribute, $this> */
    public function routeAttributesRaw(): HasMany
    {
        return $this->hasMany(DungeonRouteAttribute::class);
    }

    /** @return BelongsToMany<CharacterClass, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(CharacterClass::class, 'dungeon_route_player_classes')
            ->withPivot('slot')
            ->orderBy('dungeon_route_player_classes.id');
    }

    /** @return HasMany<DungeonRoutePlayerClass, $this> */
    public function playerClasses(): HasMany
    {
        return $this->hasMany(DungeonRoutePlayerClass::class);
    }

    /** @return BelongsToMany<CharacterRace, $this> */
    public function races(): BelongsToMany
    {
        return $this->belongsToMany(CharacterRace::class, 'dungeon_route_player_races')
            ->withPivot('slot')
            ->orderBy('dungeon_route_player_races.id');
    }

    /** @return HasMany<DungeonRoutePlayerRace, $this> */
    public function playerRaces(): HasMany
    {
        return $this->hasMany(DungeonRoutePlayerRace::class);
    }

    /** @return HasMany<DungeonRouteAffixGroup, $this> */
    public function affixGroups(): HasMany
    {
        return $this->hasMany(DungeonRouteAffixGroup::class);
    }

    /** @return BelongsToMany<AffixGroup, $this> */
    public function affixes(): BelongsToMany
    {
        return $this->belongsToMany(AffixGroup::class, 'dungeon_route_affix_groups');
    }

    /**
     * In the order of KillZone::isBefore().
     *
     * @return HasMany<KillZone, $this>
     */
    public function killZones(): HasMany
    {
        return $this->hasMany(KillZone::class)->orderBy('index')->orderBy('id');
    }

    /** @return BelongsTo<PublishedState, $this> */
    public function publishedState(): BelongsTo
    {
        return $this->belongsTo(PublishedState::class);
    }

    /** @return HasOne<ChallengeModeRun, $this> */
    public function challengeModeRun(): HasOne
    {
        return $this->hasOne(ChallengeModeRun::class);
    }

    /** @return HasMany<DungeonRouteRating, $this> */
    public function ratings(): HasMany
    {
        return $this->hasMany(DungeonRouteRating::class);
    }

    /** @return HasMany<DungeonRouteFavorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(DungeonRouteFavorite::class);
    }

    /** @return HasMany<UserPinnedDungeonRoute, $this> */
    public function pinnedByUsers(): HasMany
    {
        return $this->hasMany(UserPinnedDungeonRoute::class);
    }

    /** @return HasMany<LiveSession, $this> */
    public function liveSessions(): HasMany
    {
        return $this->hasMany(LiveSession::class);
    }

    /** @return HasMany<DungeonRouteEnemyRaidMarker, $this> */
    public function enemyRaidMarkers(): HasMany
    {
        return $this->hasMany(DungeonRouteEnemyRaidMarker::class);
    }

    /** @return HasMany<DungeonRouteThumbnailJob, $this> */
    public function dungeonRouteThumbnailJobs(): HasMany
    {
        return $this->hasMany(DungeonRouteThumbnailJob::class);
    }

    /** @return HasMany<DungeonRouteThumbnail, $this> */
    public function dungeonRouteThumbnails(): HasMany
    {
        return $this->hasMany(DungeonRouteThumbnail::class);
    }

    /** @return BelongsToMany<File, $this> */
    public function thumbnails(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'dungeon_route_thumbnails')
            ->where('dungeon_route_thumbnails.variant', DungeonRouteThumbnailVariant::Standard);
    }

    /** @return BelongsToMany<File, $this> */
    public function heroThumbnails(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'dungeon_route_thumbnails')
            ->where('dungeon_route_thumbnails.variant', DungeonRouteThumbnailVariant::Hero);
    }

    /** @return HasMany<MapIcon, $this> */
    public function mapIcons(): HasMany
    {
        /** @var HasMany<MapIcon, $this> $query */
        $query = $this->hasMany(MapIcon::class)
            ->when($this->team_id !== null, function ($query) {
                $query->orWhere(function ($query) {
                    $query->where('map_icons.team_id', $this->team_id)
                        ->whereIn('map_icons.floor_id', $this->dungeon->floors->pluck('id'));
                });
            });

        return $query;
    }

    /**
     * The map icons that this route actually owns. Deliberately NOT mapIcons(), which widens itself to
     * team wide icons that do not belong to this route - that relation must never be used as a copy or
     * as a delete source.
     *
     * @return HasMany<MapIcon, $this>
     */
    public function routeMapIcons(): HasMany
    {
        return $this->hasMany(MapIcon::class);
    }

    /**
     * Resolves the dungeon start for this route. When a specific start was chosen (dungeon_start_id) it is
     * returned directly; otherwise falls back to the first dungeon start of the route's mapping version. Only its
     * floor is eager loaded - callers need its location.
     */
    public function getDungeonStart(): ?DungeonStart
    {
        $query = DungeonStart::query();

        $dungeonStart = $this->dungeon_start_id !== null ?
            $query->find($this->dungeon_start_id) :
            $query->where('mapping_version_id', $this->mapping_version_id)
                ->orderBy('id')
                ->first();

        if ($dungeonStart !== null) {
            Floor::fillRelation(new EloquentCollection([$dungeonStart]), $this->getLoadedDungeonFloors());
        }

        return $dungeonStart;
    }

    /**
     * @return EloquentCollection<int, Floor>|null The floors of the route's dungeon when they are already loaded
     */
    private function getLoadedDungeonFloors(): ?EloquentCollection
    {
        return $this->relationLoaded('dungeon') && $this->dungeon->relationLoaded('floors') ? $this->dungeon->floors : null;
    }

    /** @return BelongsToMany<RouteAttribute, $this> */
    public function routeAttributes(): BelongsToMany
    {
        return $this->belongsToMany(RouteAttribute::class, 'dungeon_route_attributes');
    }

    /** @return HasMany<DungeonRouteCollectionRoute, $this> */
    public function dungeonRouteCollectionRoutes(): HasMany
    {
        return $this->hasMany(DungeonRouteCollectionRoute::class);
    }

    /** @return HasMany<PageView, $this> */
    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class, 'model_id')->where('model_class', static::class);
    }

    /** @return HasMany<MDTImport, $this> */
    public function mdtImport(): HasMany
    {
        // Only set if the route was imported through an MDT string
        return $this->hasMany(MDTImport::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasOne<DungeonRouteScheduledPublish, $this> */
    public function scheduledPublish(): HasOne
    {
        return $this->hasOne(DungeonRouteScheduledPublish::class);
    }

    /**
     * The route that this route is an upgrade draft of, if any.
     *
     * @return BelongsTo<DungeonRoute, $this>
     */
    public function upgradeOfDungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class, 'upgrade_of_dungeon_route_id');
    }

    /**
     * The upgrade draft that was created for this route, if any. There can only ever be one - the
     * dungeon_routes_upgrade_of_unique index enforces that.
     *
     * @return HasOne<DungeonRoute, $this>
     */
    public function upgradeDraft(): HasOne
    {
        return $this->hasOne(DungeonRoute::class, 'upgrade_of_dungeon_route_id');
    }

    /** @return HasMany<Tag, $this> */
    public function tagsTeam(): HasMany
    {
        return $this->tags(TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM]);
    }

    /** @return HasMany<Tag, $this> */
    public function tagsPersonal(): HasMany
    {
        return $this->tags(TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL]);
    }

    /** @return Collection<int, KillZone> */
    public function mapContextKillZones(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var Collection<int, KillZone> $killZones */
        $killZones = $this->loadMissing(['killZones.enemies.floor', 'killZones.enemies.npc', 'killZones.floor'])->killZones;

        if ($this->getMappingVersionOrFail()->facade_enabled && $useFacade) {
            // The facade conversion rewrites each kill zone's location - leave the route's own kill zones untouched
            $killZones = $killZones->map(static fn(KillZone $killZone): KillZone => clone $killZone);

            foreach ($killZones as $killZone) {
                // If no kill zone was set, skip the conversion step
                if (!$killZone->hasValidLatLng()) {
                    continue;
                }

                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this->getMappingVersionOrFail(),
                    $killZone->getLatLng(),
                );

                $killZone->setLatLng($convertedLatLng);
            }
        }

        return $killZones;
    }

    /** @return Collection<int, MapIcon> */
    public function mapContextMapIcons(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var EloquentCollection<int, MapIcon> $mapIcons */
        $mapIcons = $this->mapIcons()->get();
        Floor::fillRelation($mapIcons, $this->getLoadedDungeonFloors());

        if ($this->getMappingVersionOrFail()->facade_enabled && $useFacade) {
            foreach ($mapIcons as $mapIcon) {
                $convertedLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                    $this->getMappingVersionOrFail(),
                    $mapIcon->getLatLng(),
                );

                $mapIcon->setLatLng($convertedLatLng);
            }
        }

        return $mapIcons;
    }

    /** @return Collection<int, Brushline> */
    public function mapContextBrushlines(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var EloquentCollection<int, Brushline> $brushlines */
        $brushlines = $this->brushLines()->get();
        Floor::fillRelation($brushlines, $this->getLoadedDungeonFloors());

        if ($useFacade) {
            $brushlines = $brushlines
                // #2177 Sometimes brushlines don't have a polyline
                ->filter(static fn(Brushline $brushline) => $brushline->polyline !== null)->map(function (
                    Brushline $brushline,
                ) use ($coordinatesService) {
                    /** @var Polyline $polyline Models without a polyline are filtered out above */
                    $polyline = $brushline->polyline;
                    $newFloor = $coordinatesService->convertVerticesForFacade($this->getMappingVersionOrFail(), $polyline, $brushline->floor);
                    $brushline->setRelation('floor', $newFloor);
                    $brushline->floor_id = $newFloor->id;

                    return $brushline;
                })
                ->values();
        }

        return $brushlines;
    }

    /** @return Collection<int, Path> */
    public function mapContextPaths(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var EloquentCollection<int, Path> $paths */
        $paths = $this->paths()->get();
        Floor::fillRelation($paths, $this->getLoadedDungeonFloors());

        if ($useFacade) {
            $paths = $paths
                // #2177 Sometimes paths don't have a polyline
                ->filter(static fn(Path $path) => $path->polyline !== null)
                ->map(function (Path $path) use ($coordinatesService) {
                    /** @var Polyline $polyline Models without a polyline are filtered out above */
                    $polyline = $path->polyline;
                    $newFloor = $coordinatesService->convertVerticesForFacade($this->getMappingVersionOrFail(), $polyline, $path->floor);
                    $path->setRelation('floor', $newFloor);
                    $path->floor_id = $newFloor->id;

                    return $path;
                })
                ->values();
        }

        return $paths;
    }

    /** @return Collection<int, Arrow> */
    public function mapContextArrows(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var EloquentCollection<int, Arrow> $arrows */
        $arrows = $this->arrows()->get();
        Floor::fillRelation($arrows, $this->getLoadedDungeonFloors());

        if ($useFacade) {
            $arrows = $arrows
                ->filter(static fn(Arrow $arrow) => $arrow->polyline !== null)->map(function (
                    Arrow $arrow,
                ) use ($coordinatesService) {
                    /** @var Polyline $polyline Models without a polyline are filtered out above */
                    $polyline = $arrow->polyline;
                    $newFloor = $coordinatesService->convertVerticesForFacade($this->getMappingVersionOrFail(), $polyline, $arrow->floor);
                    $arrow->setRelation('floor', $newFloor);
                    $arrow->floor_id = $newFloor->id;

                    return $arrow;
                })
                ->values();
        }

        return $arrows;
    }

    /** @return Collection<int, Polygon> */
    public function mapContextPolygons(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var Collection<int, Polygon> $polygons */
        $polygons = $this->polygons()->with(['floor'])->get();

        if ($useFacade) {
            $polygons = $polygons
                ->filter(static fn(Polygon $polygon) => $polygon->polyline !== null)->map(function (
                    Polygon $polygon,
                ) use ($coordinatesService) {
                    /** @var Polyline $polyline Models without a polyline are filtered out above */
                    $polyline = $polygon->polyline;
                    $newFloor = $coordinatesService->convertVerticesForFacade($this->getMappingVersionOrFail(), $polyline, $polygon->floor);
                    $polygon->setRelation('floor', $newFloor);
                    $polygon->floor_id = $newFloor->id;

                    return $polygon;
                })
                ->values();
        }

        return $polygons;
    }

    /** @return Collection<int, MapText> */
    public function mapContextMapTexts(CoordinatesServiceInterface $coordinatesService, bool $useFacade): Collection
    {
        /** @var Collection<int, MapText> $mapTexts */
        $mapTexts       = $this->mapTexts()->with(['floor'])->get();
        $mappingVersion = $this->getMappingVersionOrFail();

        foreach ($mapTexts as $mapText) {
            if ($mappingVersion->facade_enabled && $useFacade) {
                $facadeLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $mapText->getLatLng());

                $mapText->setLatLng($facadeLatLng);
                $mapText->setRelation('floor', $facadeLatLng->getFloor());
            }

            $mapText->addFontScale($coordinatesService, $mappingVersion);
        }

        return $mapTexts;
    }

    public function getChallengeModeRun(): ?ChallengeModeRun
    {
        return ChallengeModeRun::where('dungeon_route_id', $this->id)->first();
    }

    /**
     * Scope a query to only include dungeon routes that are set in sandbox mode.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    public function scopeIsSandbox(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at');
    }

    /**
     * Scope a query to only include active dungeons and non-demo routes.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function visible(Builder $query): Builder
    {
        return $query->where('demo', false)
            ->whereHas('dungeon', static function ($dungeon) {
                $dungeon->where('dungeons.active', 1);
            });
    }

    /**
     * Eager load everything the shared route cards and mayUserView() read.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function withCardRelations(Builder $query): Builder
    {
        return $query->with([
            'author.iconFile',
            'affixes',
            'ratings',
            'mappingVersion',
            'thumbnails',
            'dungeon',
            'season.expansion',
            'team',
        ]);
    }

    public function getPublishedAttribute(): string
    {
        $publishedState = array_search($this->published_state_id, PublishedState::ALL, true);

        return $publishedState === false ? '' : $publishedState;
    }

    public function getHasTeamAttribute(): bool
    {
        return $this->team_id !== null;
    }

    /**
     * Deliberately an attribute rather than an isUpgradeDraft() method: Larastan resolves an $appends
     * entry by camel-casing it, and a public method of that name shadows the accessor. Same shape as
     * has_team / has_thumbnail.
     */
    public function getIsUpgradeDraftAttribute(): bool
    {
        return $this->upgrade_of_dungeon_route_id !== null;
    }

    /**
     * What produced this draft, or null when this route is not a draft. A draft whose draft_source is null
     * predates the column, and every draft back then was a mapping version upgrade.
     */
    public function getEffectiveDraftSource(): ?DungeonRouteDraftSource
    {
        if (!$this->is_upgrade_draft) {
            return null;
        }

        return $this->draft_source ?? DungeonRouteDraftSource::MappingUpgrade;
    }

    public function getHasUpgradeDraftAttribute(): bool
    {
        // Explicitly load the relation so this appended attribute also works on routes hydrated in a
        // collection (preventLazyLoading). Callers listing many routes should eager load upgradeDraft.
        $this->loadMissing('upgradeDraft');

        return $this->getRelation('upgradeDraft') !== null;
    }

    public function updateRating(): float
    {
        $avg   = round((float)($this->ratings()->avg('rating') ?? 0), 2);
        $count = $this->ratings()->count();

        // A rating is not an edit of the route, so it moves neither updated_at nor content_updated_at
        $usesTimestamps   = $this->timestamps;
        $this->timestamps = false;

        try {
            $this->update([
                'rating'       => $avg,
                'rating_count' => $count,
            ]);
        } finally {
            $this->timestamps = $usesTimestamps;
        }

        return $avg;
    }

    /**
     * content_updated_at follows every timestamped save and touch(), so a write that is not an edit of the route
     * runs without timestamps. Query-builder writes do not pass through here and set it themselves.
     */
    #[Override]
    public function updateTimestamps(): static
    {
        parent::updateTimestamps();

        $updatedAtColumn = $this->getUpdatedAtColumn();
        if ($updatedAtColumn !== null) {
            $this->content_updated_at = $this->getAttribute($updatedAtColumn);
        }

        return $this;
    }

    public function getHasThumbnailAttribute(): bool
    {
        // Explicitly load the relation so this appended attribute also works on routes hydrated
        // in a collection (preventLazyLoading)
        $this->loadMissingUnlessAutoloaded('thumbnails');

        return $this->thumbnails->isNotEmpty();
    }

    /**
     * Returns the URL of the larger hero-band thumbnail variant, falling back to the standard thumbnail
     * URL when no hero variant has been generated yet (backwards compatible with pre-existing routes).
     */
    public function getHeroThumbnailUrl(): ?string
    {
        // Explicitly load the relations so this also works on routes hydrated in a collection (preventLazyLoading)
        $this->loadMissingUnlessAutoloaded(['heroThumbnails', 'thumbnails']);

        $heroThumbnail = $this->heroThumbnails->first();
        if ($heroThumbnail !== null) {
            return $heroThumbnail->getURL();
        }

        return $this->thumbnails->first()?->getURL();
    }

    /**
     * Returns the thinner-lined front page thumbnails (one per active floor), falling back to the
     * standard thumbnail *per floor* when the front-page variant has not been generated yet for that
     * floor specifically (backwards compatible with pre-existing routes, and correct mid-generation:
     * a route whose front-page render is still queued/failed for one floor out of several must not
     * drop that floor from the carousel entirely - see getHeroThumbnailUrl(), which does not need this
     * per-floor merge since it only ever shows a single thumbnail).
     *
     * @return Collection<int, File>
     */
    public function getFrontPageThumbnails(): Collection
    {
        // Explicitly load the relation so this also works on routes hydrated in a collection (preventLazyLoading)
        $this->loadMissingUnlessAutoloaded('dungeonRouteThumbnails');

        return $this->dungeonRouteThumbnails
            ->whereIn('variant', [DungeonRouteThumbnailVariant::FrontPage, DungeonRouteThumbnailVariant::Standard])
            ->groupBy('floor_id')
            ->map(static fn(Collection $thumbnailsForFloor) => $thumbnailsForFloor
                ->firstWhere('variant', DungeonRouteThumbnailVariant::FrontPage)
                ?? $thumbnailsForFloor->first())
            ->pluck('file')
            ->filter()
            ->values();
    }

    /**
     * Gets the current amount of enemy forces that have been targeted for killing in this dungeon route.
     *
     * @noinspection UnknownColumnInspection
     */
    public function getEnemyForces(): int
    {
        $result = 0;

        // May not exist in case of MDT import
        if ($this->exists) {
            $isShrouded = $this->getSeasonalAffix()?->key === Affix::AFFIX_SHROUDED;

            // Ignore the shrouded query if we're not shrouded (make it fail)
            $ifIsShroudedEnemyForcesQuery = $isShrouded ? '
                IF(
                    enemies.seasonal_type = "shrouded",
                    mapping_versions.enemy_forces_shrouded,
                    IF(
                        enemies.seasonal_type = "shrouded_zul_gamux",
                        mapping_versions.enemy_forces_shrouded_zul_gamux,
                        npc_enemy_forces.enemy_forces
                    )
                )
            ' : 'npc_enemy_forces.enemy_forces';

            $ifIsShroudedJoins = $isShrouded ? '
                left join `mapping_versions` on `mapping_versions`.`id` = `dungeon_routes`.`mapping_version_id`
            ' : '';

            // This produces a list of enemies with their enemy forces. This also does not count duplicate enemies across
            // the same or multiple pulls twice. This may have been introduced with migration to mapping versions but idk
            $queryResult = DB::select("
                select dungeon_routes.id,
               CAST(
                   CAST(IFNULL(
                           IF(dungeon_routes.teeming = 1,
                              SUM(
                                      IF(
                                              enemies.enemy_forces_override_teeming IS NOT NULL,
                                              enemies.enemy_forces_override_teeming,
                                              IF(
                                                  npc_enemy_forces.enemy_forces_teeming IS NOT NULL,
                                                  npc_enemy_forces.enemy_forces_teeming,
                                                  {$ifIsShroudedEnemyForcesQuery}
                                              )
                                          )
                                  ),
                              SUM(
                                      IF(
                                              enemies.enemy_forces_override IS NOT NULL,
                                              enemies.enemy_forces_override,
                                              {$ifIsShroudedEnemyForcesQuery}
                                          )
                                  )
                               ), 0
                       ) AS SIGNED)  / COUNT(concat(`kill_zone_enemies`.`npc_id`, `kill_zone_enemies`.`mdt_id`)) AS SIGNED) as enemy_forces
            from `dungeon_routes`
                     left join `dungeons` on `dungeons`.`id` = `dungeon_routes`.`dungeon_id`
                     left join `kill_zones` on `kill_zones`.`dungeon_route_id` = `dungeon_routes`.`id`
                     left join `kill_zone_enemies` on `kill_zone_enemies`.`kill_zone_id` = `kill_zones`.`id`
                     left join `enemies` on coalesce(`enemies`.`mdt_npc_id`, `enemies`.`npc_id`) = `kill_zone_enemies`.`npc_id`
                        AND `enemies`.`mdt_id` = `kill_zone_enemies`.`mdt_id`
                        AND `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
                     left join `npcs` on `npcs`.`id` = `kill_zone_enemies`.`npc_id`
                     left join `npc_enemy_forces` on `npcs`.`id` = `npc_enemy_forces`.`npc_id` AND `dungeon_routes`.`mapping_version_id` = `npc_enemy_forces`.`mapping_version_id`
                     {$ifIsShroudedJoins}
                where `dungeon_routes`.id = :id
                    AND `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
            group by `dungeon_routes`.id, concat(`kill_zone_enemies`.`npc_id`, `kill_zone_enemies`.`mdt_id`)
            ", ['id' => $this->id]);

            // Could be if no enemies were assigned yet
            if (!empty($queryResult)) {
                foreach ($queryResult as $row) {
                    $result += $row->enemy_forces;
                }
            }
        }

        return $result;
    }

    public function getEnemyForcesPercentage(): int
    {
        if ($this->getMappingVersionOrFail()->enemy_forces_required > 0) {
            return (int)(($this->enemy_forces / $this->getMappingVersionOrFail()->enemy_forces_required) * 100);
        } else {
            return 0;
        }
    }

    public function getEnemyForcesTooMuch(): int
    {
        return max(
            0,
            $this->enemy_forces - ($this->teeming ? $this->getMappingVersionOrFail()->enemy_forces_required_teeming : $this->getMappingVersionOrFail()->enemy_forces_required),
        );
    }

    /**
     * @param list<int>|null $userTeamIds The teams the user is in. Null looks it up, with a query for this route.
     */
    public function mayUserView(?User $user, ?array $userTeamIds = null): bool
    {
        return match ($this->published_state_id) {
            PublishedState::ALL[PublishedState::WORLD_WITH_LINK], PublishedState::ALL[PublishedState::WORLD] => true,
            // The author and site admins may always view it: a TEAM published route that lost its team (both removing
            // the last member and deleting the team null team_id in bulk) can be opened by nobody else. Whoever else
            // may edit it is in the team
            PublishedState::ALL[PublishedState::TEAM] => $this->isSandbox() ||
                ($user !== null && ($this->isOwnedByUser($user) || $user->hasRole(Role::ROLE_ADMIN))) ||
                ($this->team !== null && ($userTeamIds === null ? $this->team->isUserMember($user) : in_array($this->team_id, $userTeamIds, true))),
            // Whoever may edit a route may always view it - a route its own author cannot open is a state the
            // application offers no way out of
            default => $this->mayUserEdit($user),
        };
    }

    /**
     * Queried rather than read off the relation: cloning a route turns its loaded pulls into those of the clone.
     */
    public function getKilledEnemyCount(): int
    {
        return KillZoneEnemy::query()
            ->whereIn('kill_zone_id', $this->killZones()->select('id'))
            ->whereNotNull('enemy_id')
            ->distinct()
            ->count('enemy_id');
    }

    public function getEditUrl(): string
    {
        return route('dungeonroute.edit', [
            'dungeon'      => $this->dungeon,
            'dungeonroute' => $this,
            'title'        => $this->getTitleSlug(),
        ]);
    }

    /**
     * Whether the season of the route started earlier than this one. False for a route without a season.
     */
    public function isFromBefore(Season $season): bool
    {
        return $this->season !== null && $this->season->start->lessThan($season->start);
    }

    public function mayUserEdit(?User $user): bool
    {
        if ($user === null) {
            return $this->isSandbox();
        } else {
            return $this->isOwnedByUser($user) || $this->isSandbox() || $user->hasRole(Role::ROLE_ADMIN) ||
                // Route is part of a team, user is a collaborator, and route is not unpublished
                (
                    $this->team !== null &&
                    $this->published_state_id !== PublishedState::ALL[PublishedState::UNPUBLISHED] &&
                    $this->team->isUserCollaborator($user)
                ) ||
                // A draft is always unpublished, so a team collaborator may edit it whenever they may edit its original
                (
                    $this->is_upgrade_draft &&
                    $this->team !== null &&
                    $this->team->isUserCollaborator($user) &&
                    ($this->upgradeOfDungeonRoute()->first()?->mayUserEdit($user) ?? false)
                );
        }
    }

    /**
     * If this dungeon is in sandbox mode, have a specific user claim this route as theirs.
     */
    public function claim(int $userId): bool
    {
        if ($result = $this->isSandbox()) {
            $this->update([
                'author_id'  => $userId,
                'expires_at' => null,
            ]);
        }

        return $result;
    }

    /**
     * @return bool True if this route is in sandbox mode, false if it is not.
     */
    public function isSandbox(): bool
    {
        return $this->expires_at !== null;
    }

    /**
     * Whether an AI client created this very route through the MCP server - the only routes the MCP server may delete.
     * A clone or upgrade draft of such a route, and the route itself once a user changes it on the website, keeps its AI
     * provenance but is managed by its user.
     */
    public function isManagedByAi(): bool
    {
        return $this->ai_managed === true;
    }

    /**
     * @return bool True if an AI agent created this route (or the route it was cloned from) through the MCP server.
     */
    public function isAgentCreated(): bool
    {
        return $this->ai_provider !== null;
    }

    /**
     * Clone relations of this dungeon route into another dungeon route.
     *
     * @param DungeonRoute $dungeonRoute The RECEIVER of the target $relations
     * @param array        $relations    The relations that you want to clone.
     */
    /**
     * @param array<int, mixed> $relations Collection of relations
     */
    public function cloneRelationsInto(DungeonRoute $dungeonRoute, array $relations): void
    {
        // Link all relations to their new dungeon route
        foreach ($relations as $relation) {
            foreach ($relation as $model) {
                // We have to load the enemies before we re-assign the ID - this is no longer done lazily for us
                if ($model instanceof KillZone) {
                    $model->load([
                        'killZoneEnemies',
                        'killZoneSpells',
                    ]);
                }

                $model->setAttribute($model->getKeyName(), 0);
                $model->exists = false;
                $model->setAttribute('dungeon_route_id', $dungeonRoute->id);
                $model->save();

                if ($model instanceof MapIcon || $model instanceof Path) {
                    foreach ($model->linkedAwakenedObelisks as $linkedAwakenedObelisk) {
                        $linkedAwakenedObelisk->id                   = 0;
                        $linkedAwakenedObelisk->exists               = false;
                        $linkedAwakenedObelisk->source_map_object_id = $model->id;
                        $linkedAwakenedObelisk->save();
                    }
                }

                // KillZone, save the enemies that were attached to them
                if ($model instanceof KillZone) {
                    foreach ($model->killZoneEnemies as $killZoneEnemy) {
                        $killZoneEnemy->id           = 0;
                        $killZoneEnemy->exists       = false;
                        $killZoneEnemy->kill_zone_id = $model->id;
                        $killZoneEnemy->save();
                    }

                    foreach ($model->killZoneSpells as $killZoneSpell) {
                        $killZoneSpell->id           = 0;
                        $killZoneSpell->exists       = false;
                        $killZoneSpell->kill_zone_id = $model->id;
                        $killZoneSpell->save();
                    }
                } // MapIcon, save the map icons WITHOUT A TEAM, otherwise you duplicate icons in other people's teams
                elseif ($model instanceof MapIcon) {
                    $model->update(['team_id' => null]);
                } // Make sure all polylines are copied over
                elseif (isset($model->polyline_id)) {
                    // It's not technically a brushline, but all other polyline using structs have the same auto complete
                    // Save a new polyline
                    /** @var Brushline $model */
                    $polyline = $model->polyline;
                    if ($polyline !== null) {
                        $polyline->id       = 0;
                        $polyline->exists   = false;
                        $polyline->model_id = $model->id;
                        $polyline->save();

                        // Write the polyline back to the model
                        $model->polyline_id = $polyline->id;
                        $model->save();
                    }
                }
            }
        }
    }

    public function migrateToSeasonalType(
        ExpansionServiceInterface $expansionService,
        GameServerRegion          $gameServerRegion,
        string                    $seasonalType,
    ): bool {
        // Remove all seasonal type enemies that were assigned to pulls before
        foreach ($this->killZones as $killZone) {
            // We have to load the enemies before we re-assign the ID - this is no longer done lazily for us
            $killZone->load(['killZoneEnemies']);

            foreach ($killZone->killZoneEnemies as $kzEnemy) {
                if ($kzEnemy->enemy === null || in_array($kzEnemy->enemy->seasonal_type, [
                    EnemySeasonalType::Tormented,
                    EnemySeasonalType::Encrypted,
                    // Do not include these as they are not new enemies but are a seasonal type on existing enemies
                    // EnemySeasonalType::Shrouded,
                    // EnemySeasonalType::ShroudedZulGamux,
                ])) {
                    $kzEnemy->delete();
                }
            }
        }

        // Remove all affixes of the route
        $this->affixgroups()->delete();

        $seasonOfSeasonalType = null;
        $currentAffixGroup    = null;
        // Only if the seasonal type was valid and we could find the corresponding affix
        $seasonalTypeAffix = Affix::getAffixBySeasonalType($seasonalType);
        if ($seasonalTypeAffix !== null) {
            /** @var Season|null $seasonOfSeasonalType */
            $seasonOfSeasonalType = Season::where('seasonal_affix_id', Affix::ALL[$seasonalTypeAffix])->first();

            if ($seasonOfSeasonalType !== null) {
                try {
                    $currentAffixGroup = resolve(SeasonAffixGroupServiceInterface::class)->getCurrentAffixGroupInRegion($seasonOfSeasonalType, $gameServerRegion);
                } catch (Exception) {
                    // It's okay - we can recover in the next IF
                    logger()->error('Unable to find current affixgroup for seasonal type', [
                        'season'       => $seasonOfSeasonalType->id,
                        'seasonalType' => $seasonalType,
                    ]);
                }
            }
        }

        if ($currentAffixGroup === null) {
            // Backup - grab the current affix group of the expansion
            $currentAffixGroup = $expansionService->getCurrentAffixGroup($this->dungeon->expansion, $gameServerRegion)
                // Last ditch attempt
                ?? $expansionService->getCurrentAffixGroup($expansionService->getCurrentExpansion($gameServerRegion), $gameServerRegion);
        }

        if ($currentAffixGroup !== null) {
            // Add the current affix to the route (user will need to change this anyways)
            DungeonRouteAffixGroup::create([
                'dungeon_route_id' => $this->id,
                'affix_group_id'   => $currentAffixGroup->id,
            ]);
        }

        // If we kill a pack that contains enemies with the new seasonal type, we must assign these enemies to the pulls as well
        $checkedEnemyPacks = collect();
        foreach ($this->killZones as $killZone) {
            foreach ($killZone->getEnemies() as $enemy) {
                // Just in case the mapping was changed since then
                if ($enemy === null) { // @phpstan-ignore identical.alwaysFalse
                    continue;
                }

                $enemy->load('enemyPack');

                $enemyPackId = $enemy->enemy_pack_id;

                if ($enemyPackId !== null && !$checkedEnemyPacks->contains($enemyPackId) && $enemy->enemyPack !== null) {
                    // Get any new enemies in this pack that have the seasonal type we're migrating to
                    foreach ($enemy->enemyPack->getEnemiesWithSeasonalType($seasonalType) as $seasonalTypeEnemy) {
                        // But only create new enemies if these enemies are new to the pack
                        if ($killZone->getEnemies()->filter(static fn(
                            Enemy $enemy,
                        ) => $enemy->id === $seasonalTypeEnemy->id)->isEmpty()) {
                            KillZoneEnemy::create([
                                'npc_id'       => $seasonalTypeEnemy->mdt_npc_id ?? $seasonalTypeEnemy->npc_id,
                                'mdt_id'       => $seasonalTypeEnemy->mdt_id,
                                'kill_zone_id' => $killZone->id,
                                'enemy_id'     => $seasonalTypeEnemy->id,
                            ]);
                        }
                    }

                    $checkedEnemyPacks->push($enemyPackId);
                }
            }
        }

        // Reset the affixes so that the enemy forces calculation goes right
        $this->load('affixes');

        $this->update(['enemy_forces' => $this->getEnemyForces()]);

        self::dropCaches($this->id);

        return true;
    }

    /**
     * @return float|null The rating the user has given this dungeon route, or null for a guest or no rating.
     */
    public function getRatingByUser(?User $user): ?float
    {
        $result = null;
        if ($user !== null) {
            $result = DungeonRouteRating::where('dungeon_route_id', $this->id)
                ->where('user_id', $user->id)
                ->first()?->rating;
        }

        return $result;
    }

    public function isFavoritedByUser(?User $user): bool
    {
        return $user !== null && $this->favorites()->where('user_id', $user->id)->exists();
    }

    public function isOwnedByUser(?User $user): bool
    {
        return $user !== null && $this->author_id === $user->id;
    }

    /**
     * Checks if this dungeon route kills a specific enemy or not.
     */
    public function isEnemyKilled(int $enemyId): bool
    {
        return isset($this->getKilledEnemyIds()[$enemyId]);
    }

    /**
     * Checks if this route has killed all enemies that are marked as required in the route's mapping version.
     *
     * Enemies are only considered when they are visible for this route's teeming setting - an enemy that only spawns
     * on teeming keys cannot be required on a non-teeming route and vice versa.
     */
    public function hasKilledAllRequiredEnemies(): bool
    {
        $this->loadMissing('mappingVersion.enemies');

        // Sandbox routes always have a mapping version, but this schema carries no foreign keys, so a route can
        // point at a mapping version that has since been deleted. Nothing can be required against a missing
        // mapping version, and a hard failure here would 500 the publish endpoint and abort the whole
        // scheduled-publish cron run.
        if ($this->mappingVersion === null) {
            return true;
        }

        $requiredEnemies = $this->mappingVersion->enemies
            ->filter(fn(Enemy $enemy) => $enemy->required && $this->isEnemyVisibleForTeeming($enemy));

        if ($requiredEnemies->isEmpty()) {
            return true;
        }

        $killedEnemyIds = $this->getKilledEnemyIds();

        return $requiredEnemies->every(static fn(Enemy $enemy) => isset($killedEnemyIds[$enemy->id]));
    }

    public function hasUniqueAffix(string $affix): bool
    {
        return $this->affixes->filter(static fn(AffixGroup $affixGroup) => $affixGroup->hasAffix($affix))->isNotEmpty();
    }

    /**
     * Based on the assigned affixes, determine the season that this route was most likely created in
     *
     * @return Season|null
     */
    public function getSeasonFromAffixes(): ?Season
    {
        /** @var AffixGroup|null $affixGroup */
        $affixGroup = $this->affixes->first();

        return $affixGroup?->load('season')?->season;
    }

    public function getDominantAffix(): ?string
    {
        $fortifiedCount = $tyrannicalCount = 0;

        // Whether a rotation carries both Fortified and Tyrannical in the same affix group (e.g. TWW/Midnight)
        // or only ever one of the two (older seasons) is detected from the affix group's own data rather than
        // a hardcoded season list - a season list is a maintenance point that's easy to forget to update (as
        // happened with Midnight Season 1 here) and this way there's nothing to remember at all.
        foreach ($this->affixes as $affixGroup) {
            $hasFortified  = $affixGroup->hasAffix(Affix::AFFIX_FORTIFIED);
            $hasTyrannical = $affixGroup->hasAffix(Affix::AFFIX_TYRANNICAL);

            if ($hasFortified && $hasTyrannical) {
                // Look at the 2nd affix - this is what people are going to be focused on mostly!
                // This affix group has both fortified and tyrannical, so just look at the one that comes first
                /** @var Affix $affix */
                $affix = $affixGroup->affixes->get(1);
                if ($affix->key === Affix::AFFIX_FORTIFIED) {
                    $fortifiedCount++;
                } elseif ($affix->key === Affix::AFFIX_TYRANNICAL) {
                    $tyrannicalCount++;
                }
            } elseif ($hasFortified) {
                $fortifiedCount++;
            } elseif ($hasTyrannical) {
                $tyrannicalCount++;
            }
        }

        if ($fortifiedCount > $tyrannicalCount) {
            return Affix::AFFIX_FORTIFIED;
        } elseif ($tyrannicalCount > $fortifiedCount) {
            return Affix::AFFIX_TYRANNICAL;
        } else {
            // No real dominant affix found!
            return null;
        }
    }

    /**
     * The season whose affix groups and key levels this route takes: its own, unless all affix groups it has are of other
     * seasons. Then it is the season most of them are of, the newest of those with as many. Null when the route has no
     * affix groups either, or its season has none, in which case its dungeon decides.
     */
    public function getSeasonWithAffixGroups(): ?Season
    {
        $affixGroupCounts = $this->affixes->countBy('season_id')->sortKeysDesc()->sortDesc();

        if ($affixGroupCounts->isNotEmpty() && !$affixGroupCounts->has((int)$this->season_id)) {
            return Season::with(['affixGroups', 'expansion'])->find($affixGroupCounts->keys()->first());
        }

        return $this->season?->affixGroups->isNotEmpty() ? $this->season : null;
    }

    /**
     * The affix groups of the season that this route may have: those that match its teeming, or all when none does. The
     * ones it has already are always part of it, so a save that leaves them alone keeps them.
     *
     * @return Collection<int, AffixGroup>
     */
    public function getSelectableAffixGroups(Season $season): Collection
    {
        $matching = $season->getSelectableAffixGroups((bool)$this->teeming);

        return ($matching->isEmpty() ? $season->affixGroups : $matching)
            ->toBase()
            ->merge($this->affixes)
            ->unique('id')
            ->sortBy('id')
            ->values();
    }

    public function getSeasonalAffix(): ?Affix
    {
        /** @var Affix|null $foundSeasonalAffix */
        $foundSeasonalAffix = null;

        // Say that we found the seasonal affix, we're attached to a season and that season is TWW
        // Then we want to display Xal'Atath's Guile when the min level is PAST the min for that affix
        if ($this->affixes->isNotEmpty() && $this->season !== null && $this->season->expansion->key === Expansion::EXPANSION_TWW) {
            /** @var AffixGroup $affixGroup */
            $affixGroup = $this->affixes->first();

            /** @var Affix|null $xalAtathsGuile */
            $xalAtathsGuile = $affixGroup->affixes->first(fn(
                Affix $affix,
            ) => $affix->key === Affix::AFFIX_XALATATHS_GUILE);

            if ($xalAtathsGuile !== null) {
                $affixGroup->load(['affixGroupCouplings']);
                $affixCoupling = $affixGroup->affixGroupCouplings->first(fn(
                    AffixGroupCoupling $affix,
                ) => $affix->affix_id === $xalAtathsGuile->id);

                if ($affixCoupling !== null && $this->level_min >= $affixCoupling->key_level) {
                    $foundSeasonalAffix = $xalAtathsGuile;
                }
            }
        } // If the above didn't find anything, we don't care for the result. The seasonal affixes of TWW dungeons are
        // not relevant to the routes anymore - we only want to display Guile really.
        else {
            $this->affixes->each(static function (AffixGroup $affixGroup) use (&$foundSeasonalAffix) {
                foreach (Affix::SEASONAL_AFFIXES as $seasonalAffix) {
                    $foundSeasonalAffix ??= $affixGroup->affixes->first(fn(Affix $affix) => $affix->key === $seasonalAffix);
                }

                return true;
            });
        }

        return $foundSeasonalAffix;
    }

    /**
     * Returns a single affix group from the list of affix groups attached to this dungeon route and returns the most relevant
     * one based on what the current affix is in the given region. By default, will return
     * the first affix group.
     *
     * @throws Exception
     */
    public function getMostRelevantAffixGroup(GameServerRegion $region): ?AffixGroup
    {
        /** @var AffixGroup|null $result */
        $result = null;

        if ($this->dungeon->hasMappingVersionWithSeasons() && $this->affixes->isNotEmpty()) {
            $result = $this->affixes->first();

            /** @var SeasonService $seasonService */
            $seasonService     = App::make(SeasonServiceInterface::class);
            $currentSeason     = $seasonService->getCurrentSeason($region);
            $currentAffixGroup = $currentSeason !== null ? resolve(SeasonAffixGroupServiceInterface::class)->getCurrentAffixGroup($currentSeason, $region) : null;

            if ($currentAffixGroup !== null) {
                foreach ($this->affixes as $affixGroup) {
                    if ($affixGroup->id === $currentAffixGroup->id) {
                        $result = $affixGroup;
                        break;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * Bit of an ugly way of making a generic function for the subtext, I don't have time to figure out a better solution now
     */
    public function getSubHeaderHtml(): string
    {
        // Only add the 'clone of' when the user cloned it from someone else as a form of credit
        if ($this->clone_of !== null && DungeonRoute::where('public_key', $this->clone_of)->where('author_id', $this->author_id)->count() === 0) {
            $subTitle = __('models.dungeonroute.subtitle_clone_of', [
                // Can't use %s for the href since PhpStorm then complains >.>
                'routeLink' => sprintf(
                    ' <a href="' .
                    route('dungeonroute.view', [
                        'dungeonroute' => $this->clone_of,
                        'dungeon'      => $this->dungeon,
                        'title'        => $this->title,
                    ]) .
                    '">%s</a>',
                    $this->clone_of,
                ),
            ]);
        } elseif ($this->demo) {
            if ($this->dungeon->expansion->key === Expansion::EXPANSION_BFA) {
                $subTitle = __('models.dungeonroute.permission_dratnos');
            } elseif ($this->dungeon->expansion->key === Expansion::EXPANSION_SHADOWLANDS) {
                $subTitle = __('models.dungeonroute.permission_petko');
            } else {
                // You made this? I made this.jpg
                $subTitle = '';
            }
        } elseif ($this->isSandbox()) {
            $subTitle = __('models.dungeonroute.subtitle_temporary_route');
        } else {
            $subTitle = sprintf(__('models.dungeonroute.subtitle_author'), $this->author?->name);
        }

        return $subTitle;
    }

    public function trackPageView(?User $user, string $sessionId, int $source): bool
    {
        // Handle route views counting
        if ($result = PageView::trackPageView($user, $sessionId, $this->id, DungeonRoute::class, $source)) {
            // Do not update the updated_at time - triggering a refresh of the thumbnails
            $this->timestamps = false;
            if ($source === self::PAGE_VIEW_SOURCE_VIEW_ROUTE) {
                $this->views++;
            }

            if ($source === self::PAGE_VIEW_SOURCE_VIEW_EMBED) {
                $this->views_embed++;
            }

            $this->save();
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    /** @param array<int, string>|string|null $attribute */
    public function touch($attribute = null): bool
    {
        DungeonRoute::dropCaches($this->id);

        return parent::touch($attribute);
    }

    /**
     * Ensure we have an affix group at all times
     *
     *
     *
     * @throws Exception
     */
    public function ensureAffixGroup(
        Season           $activeSeason,
        GameServerRegion $region,
    ): void {
        if ($this->affixgroups()->count() === 0) {
            $affixGroup = resolve(SeasonAffixGroupServiceInterface::class)->getDefaultAffixGroup($activeSeason, $region);
            if ($affixGroup === null) {
                return;
            }

            // Make sure this route is at least assigned to an affix so that in the case of claiming we already have an affix which is required
            DungeonRouteAffixGroup::create([
                'affix_group_id'   => $affixGroup->id,
                'dungeon_route_id' => $this->id,
            ]);

            // Make sure the relation should be reloaded
            $this->unsetRelation('affixGroups');
        }
    }

    /**
     * All enemy ids killed by any of this route's kill zones, keyed by enemy id for O(1) lookups.
     *
     * @return array<int, true>
     */
    private function getKilledEnemyIds(): array
    {
        $this->loadMissing('killZones.enemies');

        $result = [];

        foreach ($this->killZones as $killZone) {
            foreach ($killZone->getEnemies() as $enemy) {
                $result[$enemy->id] = true;
            }
        }

        return $result;
    }

    /**
     * Whether the enemy spawns at all given this route's teeming setting. Enemies that are not teeming-specific
     * (teeming === null) always spawn.
     */
    public function isEnemyVisibleForTeeming(Enemy $enemy): bool
    {
        return match ($enemy->teeming) {
            MapObjectTeeming::Visible => (bool)$this->teeming,
            MapObjectTeeming::Hidden  => !$this->teeming,
            default                   => true,
        };
    }

    /**
     * Drops any caches associated with this dungeon route.
     *
     * All card variants of a route live as fields in a single Redis hash, so every variant is dropped in one
     * bounded operation regardless of how many orientation/locale/flag combinations exist.
     *
     * Every write that changes what a card shows must call this, unless it saves the model with one of
     * CARD_ATTRIBUTES changed.
     */
    public static function dropCaches(int $dungeonRouteId): void
    {
        // afterCommit: a page that renders the card before the commit would cache the old one again
        DB::afterCommit(static fn() => resolve(CacheServiceInterface::class)->dropHashCache(self::getCardCacheKey($dungeonRouteId)));
    }

    /**
     * The Redis hash key holding every cached card variant of a route.
     */
    public static function getCardCacheKey(int $dungeonRouteId): string
    {
        return sprintf('dungeonroute_card:%d', $dungeonRouteId);
    }

    /**
     * The field within the card cache hash identifying a single card variant.
     *
     * @param string|null $authorVariant Everything the card shows of the author's character, null when it shows nothing.
     */
    public static function getCardCacheField(
        string  $orientation,
        string  $locale,
        int     $showAffixes,
        int     $showDungeonImage,
        int     $isAdmin,
        int     $useFrontPageThumbnail = 0,
        ?string $authorVariant = null,
    ): string {
        return sprintf(
            '%s:%s_%d_%d_%d_%d_%s',
            $orientation,
            $locale,
            $showAffixes,
            $showDungeonImage,
            $isAdmin,
            $useFrontPageThumbnail,
            $authorVariant === null ? '0' : md5($authorVariant),
        );
    }

    /**
     * Deletes every mapping/content relation that this route owns. Called from the deleting hook and from
     * DungeonRouteUpgradeDraftService::apply(), so that the delete path and the apply path cannot drift
     * apart. The per model loops are deliberate - a mass delete on the relation skips the model events
     * that clean up polylines, kill zone children and awakened obelisk links.
     */
    public function deleteContentRelations(): void
    {
        $this->load([
            'brushLines',
            'paths',
            'arrows',
            'polygons',
            'mapTexts',
            'killZones',
        ]);

        // Mapping related items
        $this->enemyRaidMarkers()->delete();
        foreach ($this->brushLines as $brushline) {
            $brushline->delete();
        }

        foreach ($this->paths as $path) {
            $path->delete();
        }

        foreach ($this->arrows as $arrow) {
            $arrow->delete();
        }

        foreach ($this->polygons as $polygon) {
            $polygon->delete();
        }

        foreach ($this->mapTexts as $mapText) {
            $mapText->delete();
        }

        foreach ($this->killZones as $killZone) {
            $killZone->delete();
        }

        // A mass delete on the relation skips MapIcon::deleting (via HasLinkedAwakenedObelisk),
        // which is what cleans up map_object_to_awakened_obelisk_links
        foreach ($this->routeMapIcons()->get() as $mapIcon) {
            $mapIcon->delete();
        }

        // Dungeonroute settings
        $this->affixgroups()->delete();
        $this->routeAttributesRaw()->delete();
        $this->playerClasses()->delete();
        $this->playerRaces()->delete();
        $this->playerSpecializations()->delete();
    }

    /**
     * Deletes the Auto Route Creator enemy failures recorded for this route. Rows imported from another deployment
     * (`source` set) keep that deployment's route id, which can collide with a local one, so they are left alone.
     */
    public function deleteCombatLogRouteEnemyFailures(): void
    {
        CombatLogRouteEnemyFailure::query()
            ->where('dungeon_route_id', $this->id)
            ->whereNull('source')
            ->delete();
    }

    public function deleteCombatLogRouteEnemyResolutions(): void
    {
        CombatLogRouteEnemyResolution::query()
            ->where('dungeon_route_id', $this->id)
            ->whereNull('source')
            ->delete();
    }

    /**
     * Deletes the key levels this route was assigned to while it was on another team or for another dungeon. A write to
     * either column that skips the model events has to call this itself.
     */
    public function deleteMismatchedTeamAssignedRoutes(): void
    {
        TeamAssignedRoute::query()
            ->where('dungeon_route_id', $this->id)
            ->when($this->team_id !== null, fn(Builder $query): Builder => $query
                ->where(fn(Builder $query): Builder => $query
                    ->where('team_id', '!=', $this->team_id)
                    ->orWhere('dungeon_id', '!=', $this->dungeon_id)))
            ->delete();
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        // An upgrade draft can never be published on its own - publishing only ever happens through
        // DungeonRouteUpgradeDraftService::apply(), onto the original. This is the silent backstop that
        // covers DungeonRouteSaveService::persist()'s forceFill() (which bypasses $fillable but not model
        // events), admin form edits, and any future write path.
        static::saving(static function (DungeonRoute $dungeonRoute): void {
            if ($dungeonRoute->upgrade_of_dungeon_route_id !== null) {
                $dungeonRoute->published_state_id = PublishedState::ALL[PublishedState::UNPUBLISHED];
            }

            if ($dungeonRoute->exists && $dungeonRoute->isDirty('published_state_id')
                && in_array((int)$dungeonRoute->getOriginal('published_state_id'), self::OPEN_TO_ANYONE_PUBLISHED_STATE_IDS, true)
                && !in_array((int)$dungeonRoute->published_state_id, self::OPEN_TO_ANYONE_PUBLISHED_STATE_IDS, true)) {
                $dungeonRoute->made_private_at = now();
            }

            // Once a route is marked as AI-created it stays marked, whatever a later save sends
            if ($dungeonRoute->exists && $dungeonRoute->getRawOriginal('ai_provider') !== null) {
                $dungeonRoute->ai_client_name = $dungeonRoute->getRawOriginal('ai_client_name');
                $dungeonRoute->ai_provider    = DungeonRouteAiProvider::tryFrom($dungeonRoute->getRawOriginal('ai_provider') ?? '');
                $dungeonRoute->ai_model       = $dungeonRoute->getRawOriginal('ai_model');
            }
        });

        // A team assigns a route of its own, for the route's dungeon
        static::updated(static function (DungeonRoute $dungeonRoute): void {
            if ($dungeonRoute->wasChanged(['team_id', 'dungeon_id'])) {
                $dungeonRoute->deleteMismatchedTeamAssignedRoutes();
            }

            if ($dungeonRoute->wasChanged(self::CARD_ATTRIBUTES)) {
                self::dropCaches($dungeonRoute->id);
            }
        });

        // Once the row is gone rather than in deleting(): a moderator assigning this route holds its row lock, so
        // what they wrote is there to be deleted by now
        static::deleted(static function (DungeonRoute $dungeonRoute): void {
            TeamAssignedRoute::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
        });

        // Delete route properly if it gets deleted
        static::deleting(static function (DungeonRoute $dungeonRoute) {
            $dungeonRoute->load([
                'dungeonRouteThumbnails',
                'dungeonRouteThumbnailJobs.file',
                'liveSessions',
            ]);

            // An original's draft must not be left orphaned. This terminates: a draft never has a draft
            // of its own, findOrCreateDraft() rejects a draft-of-a-draft.
            // Queried rather than read off the relation: a route hydrated as part of a collection (a
            // team's dungeonRoutes, an admin bulk delete) has preventLazyLoading armed, and reading
            // $dungeonRoute->upgradeDraft there throws LazyLoadingViolationException.
            $dungeonRoute->upgradeDraft()->first()?->delete();

            // A mass delete on the relation skips ChallengeModeRun::deleting, which is what cleans up
            // challenge_mode_run_data - fetch and delete the single row instead so the hook fires
            $dungeonRoute->challengeModeRun()->first()?->delete();

            $dungeonRoute->deleteCombatLogRouteEnemyFailures();
            $dungeonRoute->deleteCombatLogRouteEnemyResolutions();

            // Delete thumbnails
            foreach ($dungeonRoute->dungeonRouteThumbnails as $dungeonRouteThumbnail) {
                // This deletes the file from the database, and then from disk as well - except a
                // local environment never physically deletes off a real remote (S3) disk, see
                // File::isRemoteDiskProtectedFromLocalMutation()
                $dungeonRouteThumbnail->delete();
            }

            // Delete all API thumbnail jobs and the thumbnails generated for them
            foreach ($dungeonRoute->dungeonRouteThumbnailJobs as $dungeonRouteThumbnailJob) {
                $dungeonRouteThumbnailJob->file?->delete();
                $dungeonRouteThumbnailJob->delete();
            }

            // Dungeonroute settings + mapping related items. Tags are deliberately NOT part of this -
            // apply() reuses deleteContentRelations() and must not wipe the original's tags.
            $dungeonRoute->deleteContentRelations();
            $dungeonRoute->tags()->delete();

            // External
            $dungeonRoute->ratings()->delete();
            $dungeonRoute->favorites()->delete();
            $dungeonRoute->pinnedByUsers()->delete();
            $dungeonRoute->dungeonRouteCollectionRoutes()->delete();
            foreach ($dungeonRoute->liveSessions as $liveSession) {
                $liveSession->delete();
            }
            $dungeonRoute->mdtImport()->delete();
            $dungeonRoute->scheduledPublish()->delete();
            $dungeonRoute->metrics()->delete();
            $dungeonRoute->metricAggregations()->delete();
        });
    }
}
