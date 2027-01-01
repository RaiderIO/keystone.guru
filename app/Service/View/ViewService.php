<?php

namespace App\Service\View;

use App\Logic\Utils\ApiRequestPath;
use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\Expansion;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\RouteAttribute;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\User;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cache\Traits\RemembersToFile;
use App\Service\Expansion\ExpansionData;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use ArrayObject;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Str;

class ViewService implements ViewServiceInterface
{
    use RemembersToFile;

    /**
     * The handful of API-surface paths that DO render a view back to the user, and therefore need
     * their view variables loaded even though ApiRequestPath classifies them as API requests.
     *
     * @var array<int, string>
     */
    private const array VIEW_VARIABLES_URL_WHITELIST = [
        // search actually renders views back to the user which we need
        '/ajax/search',
        // Renders views through Ajax
        '/ajax/view',
    ];

    private string $release;

    /** @var bool When true, every cached getter bypasses the cache read and recomputes (used when warming). */
    private bool $forceRefresh = false;

    public function __construct(
        private readonly CacheServiceInterface              $cacheService,
        private readonly ExpansionServiceInterface          $expansionService,
        private readonly SeasonServiceInterface             $seasonService,
        private readonly SeasonAffixGroupServiceInterface   $seasonAffixGroupService,
        private readonly AffixGroupEaseTierServiceInterface $easeTierService,
    ) {
        // Load the release version from the file, this is used to cache view variables
        // We want to cache view variables per release so we don't mix up view variables between releases
        $this->release = file_get_contents(base_path('version')) ?: 'unknown';
    }

    public function isLocal(): bool
    {
        return config('app.env') === 'local';
    }

    public function isMapping(): bool
    {
        return config('app.env') === 'mapping';
    }

    public function isProduction(): bool
    {
        return config('app.env') === 'production';
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function getDemoRoutes(): Collection
    {
        return $this->cachedGlobal('demo_routes', static fn() => DungeonRoute::where('demo', true)
            ->join('mapping_versions', 'mapping_versions.id', '=', 'dungeon_routes.mapping_version_id')
            ->where('mapping_versions.game_version_id', GameVersion::getDefaultGameVersion()->id)
            ->where('published_state_id', PublishedState::ALL[PublishedState::WORLD_WITH_LINK])
            ->orderBy('dungeon_routes.dungeon_id')
            ->get());
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getDemoRouteDungeons(): Collection
    {
        return $this->cachedGlobal('demo_route_dungeons', fn() => Dungeon::whereIn('id', $this->getDemoRoutes()->pluck(['dungeon_id']))->get());
    }

    /**
     * @return Collection<int, string|null>
     */
    public function getDemoRouteMapping(): Collection
    {
        return $this->cachedGlobal('demo_route_mapping', fn() => $this->getDemoRouteDungeons()
            ->mapWithKeys(fn(Dungeon $dungeon) => [$dungeon->id => $this->getDemoRoutes()->where('dungeon_id', $dungeon->id)->first()?->public_key]));
    }

    /**
     * @return array{version: string, revision: string, nameAndVersion: string}
     */
    public function getAppVersionInfo(): array
    {
        return $this->cachedGlobal('app_version_info', function (): array {
            $appRevision = trim(File::get(base_path('version')));
            // Deployed images bake the release tag into the version file (#3320); dev/CI have a commit hash there
            $version = str_starts_with($appRevision, 'v') ? $appRevision : substr($appRevision, 0, 6);

            return [
                'version'        => $version,
                'revision'       => $appRevision,
                'nameAndVersion' => $this->formatAppNameAndVersion($version, $appRevision),
            ];
        });
    }

    /**
     * The version file contains a release tag in deployed images (#3320) but a commit hash in dev/CI.
     * Tags are shown in full (omitted entirely when they duplicate the release version); hashes are shortened.
     */
    public function formatAppNameAndVersion(string $version, string $appRevision): string
    {
        $revisionDisplay = str_starts_with($appRevision, 'v') ? $appRevision : substr($appRevision, 0, 6);

        return sprintf(
            '%s® © 2018-%d %s - %s%s, MDT %s',
            config('app.name'),
            date('Y'),
            'RaiderIO, Inc.',
            $version,
            $revisionDisplay === $version ? '' : sprintf(' (%s)', $revisionDisplay),
            config('keystoneguru.mdt.version'),
        );
    }

    public function getUserCount(): int
    {
        return $this->cachedGlobal('user_count', static fn() => (int)(User::count() / 1000) * 1000);
    }

    /**
     * @return Collection<int, GameServerRegion>
     */
    public function getAllRegions(): Collection
    {
        return $this->cachedGlobal('all_regions', static fn() => GameServerRegion::all());
    }

    /**
     * @return Collection<int, Faction>
     */
    public function getAllFactions(): Collection
    {
        return $this->cachedGlobal('all_factions', static fn() => Faction::all());
    }

    /**
     * @return Collection<int, CharacterClassSpecialization>
     */
    public function getCharacterClassSpecializations(): Collection
    {
        return $this->cachedGlobal('character_class_specializations', static fn() => CharacterClassSpecialization::with('class')->orderBy('name')->get());
    }

    /**
     * @return Collection<int, CharacterClass>
     */
    public function getCharacterClasses(): Collection
    {
        return $this->cachedGlobal('character_classes', static fn() => CharacterClass::with('specializations')->orderBy('name')->get());
    }

    /**
     * @return Collection<int, CharacterRace>
     */
    public function getCharacterRacesClasses(): Collection
    {
        return $this->cachedGlobal('character_races_classes', static fn() => CharacterRace::with(['classes:character_classes.id'])->orderBy('faction_id')->get());
    }

    /**
     * @return Collection<int, Affix>
     */
    public function getAllAffixes(): Collection
    {
        return $this->cachedGlobal('all_affixes', static fn() => Affix::all());
    }

    /**
     * @return Collection<int, RouteAttribute>
     */
    public function getAllRouteAttributes(): Collection
    {
        return $this->cachedGlobal('all_route_attributes', static fn() => RouteAttribute::all());
    }

    /**
     * @return Collection<int, PublishedState>
     */
    public function getAllPublishedStates(): Collection
    {
        return $this->cachedGlobal('all_published_states', static fn() => PublishedState::all());
    }

    /**
     * @return Collection<string, EloquentCollection<int, Spell>>
     */
    public function getSelectableSpellsByCategory(): Collection
    {
        return $this->cachedGlobal('selectable_spells_by_category', static fn() => Spell::where('selectable', true)
            ->orderByRaw('CASE WHEN category = ? THEN 0 ELSE 1 END', [SpellCategory::General->translationKey()])
            ->orderBy('category')
            ->orderBy('name')
            ->get()
            ->groupBy('category')
            // Do NOT localize the keys, they are used in the frontend which can have a different locale
            ->mapWithKeys(static fn(Collection $spells, string $key) => [$key => $spells]));
    }

    /**
     * @return Collection<int, GameVersion>
     */
    public function getAllGameVersions(): Collection
    {
        return $this->cachedGlobal('all_game_versions', static fn() => GameVersion::active()->orderBy('display_order')->orderBy('id')->get());
    }

    /**
     * @return Collection<int, Expansion>
     */
    public function getActiveExpansions(): Collection
    {
        return $this->cachedGlobal('active_expansions', static fn() => Expansion::active()->with([
            'dungeons',
            'raids',
        ])->orderBy('released_at', 'desc')->get());
    }

    /**
     * @return Collection<int, Expansion>
     */
    public function getAllExpansions(): Collection
    {
        return $this->cachedGlobal('all_expansions', static fn() => Expansion::with([
            'dungeons',
            'raids',
        ])->orderBy('released_at', 'desc')->get());
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getDungeonsByExpansionIdDesc(): Collection
    {
        return $this->cachedGlobal('dungeons_by_expansion_id_desc', fn() => $this->dungeonsByExpansionQuery()
            ->where('dungeons.raid', false)
            ->get());
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getRaidsByExpansionIdDesc(): Collection
    {
        return $this->cachedGlobal('raids_by_expansion_id_desc', fn() => $this->dungeonsByExpansionQuery()
            ->where('dungeons.raid', true)
            ->get());
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveDungeonsByExpansionIdDesc(): Collection
    {
        return $this->cachedGlobal('active_dungeons_by_expansion_id_desc', fn() => $this->dungeonsByExpansionQuery()
            ->where('dungeons.raid', false)
            ->where('expansions.active', true)
            ->where('dungeons.active', true)
            ->get());
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveRaidsByExpansionIdDesc(): Collection
    {
        return $this->cachedGlobal('active_raids_by_expansion_id_desc', fn() => $this->dungeonsByExpansionQuery()
            ->where('dungeons.raid', true)
            ->where('expansions.active', true)
            ->where('dungeons.active', true)
            ->get());
    }

    public function getSiegeOfBoralus(): ?Dungeon
    {
        return $this->cachedGlobal('siege_of_boralus', static fn() => Dungeon::where('key', DungeonKey::SIEGE_OF_BORALUS->value)->first());
    }

    /**
     * @return Collection<int, Collection<int, mixed>>
     */
    public function getAffixGroupEaseTiersByAffixGroup(): Collection
    {
        return $this->cachedGlobal('affix_group_ease_tiers_by_affix_group', fn() => $this->easeTierService->getTiers()->groupBy([
            'affix_group_id',
            'dungeon_id',
        ]));
    }

    /**
     * @return Collection<int, string|null>
     */
    public function getDungeonExpansions(): Collection
    {
        return $this->cachedGlobal('dungeon_expansions', fn() => $this->getDungeonsByExpansionIdDesc()
            ->pluck('expansion_id', 'id')->mapWithKeys(fn(
                int $expansionId,
                int $dungeonId,
            ) => [$dungeonId => $this->getAllExpansions()->where('id', $expansionId)->first()?->key]));
    }

    /**
     * @return Collection<int, Dungeon>
     */
    public function getAllSpeedrunDungeons(): Collection
    {
        return $this->cachedGlobal('all_speedrun_dungeons', static fn() => Dungeon::where('speedrun_enabled', true)
            ->with('dungeonSpeedrunDifficulties')
            ->get());
    }

    /**
     * Dungeons that have more than one dungeon start in their current mapping version, so the
     * route create/settings forms can offer a dropdown to choose which start the route uses.
     *
     * @return Collection<int, Collection<int, array{id: int, text: string}>>
     */
    public function getDungeonStartsByDungeonId(): Collection
    {
        return $this->cachedGlobal('dungeon_starts_by_dungeon_id', static function (): Collection {
            $defaultGameVersion                 = GameVersion::getDefaultGameVersion();
            $currentMappingVersionIdByDungeonId = Dungeon::query()
                ->with(['mappingVersions' => static fn(HasMany $query) => $query->without('dungeon')])
                ->get()
                ->mapWithKeys(static fn(Dungeon $dungeon) => [$dungeon->id => $dungeon->getCurrentMappingVersionOrDefault($defaultGameVersion)?->id])
                ->filter();

            $dungeonStartsByCurrentMappingVersionId = DungeonStart::query()
                ->whereIn('mapping_version_id', $currentMappingVersionIdByDungeonId->values())
                ->orderBy('id')
                ->get(['id', 'mapping_version_id', 'comment'])
                ->groupBy('mapping_version_id');

            return $currentMappingVersionIdByDungeonId
                ->mapWithKeys(static fn(int $mappingVersionId, int $dungeonId) => [$dungeonId => $dungeonStartsByCurrentMappingVersionId->get($mappingVersionId) ?? collect()])
                ->filter(static fn(Collection $dungeonStarts) => $dungeonStarts->count() > 1)
                ->map(static fn(Collection $dungeonStarts) => $dungeonStarts->values()->map(static fn(DungeonStart $dungeonStart, int $index) => [
                    'id'   => $dungeonStart->id,
                    'text' => $dungeonStart->getDisplayText($index),
                ]));
        });
    }

    /**
     * {@inheritDoc}
     */
    public function getGameVersionIdsByDungeonId(): Collection
    {
        /** @var Collection<int, array<int, int>> $gameVersionIdsByDungeonId */
        $gameVersionIdsByDungeonId = $this->cachedGlobal('game_version_ids_by_dungeon_id', static fn() => MappingVersion::query()
            ->toBase()
            ->distinct()
            ->get(['dungeon_id', 'game_version_id'])
            ->groupBy('dungeon_id')
            ->map(static fn(Collection $rows) => $rows->pluck('game_version_id')->all()), 3600);

        return $gameVersionIdsByDungeonId;
    }

    /**
     * {@inheritDoc}
     */
    public function getDungeonIdsBySeasonId(): Collection
    {
        /** @var Collection<int, array<int, int>> $dungeonIdsBySeasonId */
        $dungeonIdsBySeasonId = $this->cachedGlobal('dungeon_ids_by_season_id', static fn() => SeasonDungeon::query()
            ->toBase()
            ->orderBy('id')
            ->get(['season_id', 'dungeon_id'])
            ->groupBy('season_id')
            ->map(static fn(Collection $rows) => $rows->pluck('dungeon_id')->all()), 3600);

        return $dungeonIdsBySeasonId;
    }

    /**
     * Recomputes every cached global getter without reading it from Redis, and writes it there. A value that is still
     * in this machine's own file cache is not recomputed and not written, so most runs do nothing for most values.
     */
    public function warmGlobalCaches(): void
    {
        $this->forceRefresh = true;

        $this->getDemoRoutes();
        $this->getDemoRouteDungeons();
        $this->getDemoRouteMapping();
        $this->getAppVersionInfo();
        $this->getUserCount();
        $this->getAllRegions();
        $this->getAllFactions();
        $this->getCharacterClassSpecializations();
        $this->getCharacterClasses();
        $this->getCharacterRacesClasses();
        $this->getAllAffixes();
        $this->getAllRouteAttributes();
        $this->getAllPublishedStates();
        $this->getSelectableSpellsByCategory();
        $this->getAllGameVersions();
        $this->getActiveExpansions();
        $this->getAllExpansions();
        $this->getDungeonsByExpansionIdDesc();
        $this->getRaidsByExpansionIdDesc();
        $this->getActiveDungeonsByExpansionIdDesc();
        $this->getActiveRaidsByExpansionIdDesc();
        $this->getSiegeOfBoralus();
        $this->getAffixGroupEaseTiersByAffixGroup();
        $this->getDungeonExpansions();
        $this->getAllSpeedrunDungeons();
        $this->getDungeonStartsByDungeonId();
        $this->getGameVersionIdsByDungeonId();
        $this->getDungeonIdsBySeasonId();

        $this->forceRefresh = false;
    }

    public function getCurrentExpansionForRegion(GameServerRegion $gameServerRegion): Expansion
    {
        return $this->cachedGlobal(
            sprintf('current_expansion:%s', $gameServerRegion->key),
            fn() => $this->expansionService->getCurrentExpansion($gameServerRegion),
            3600,
        );
    }

    public function getCurrentSeasonForRegion(GameServerRegion $gameServerRegion): ?Season
    {
        // Cached together with what the header's affix group lookup reads from it, so that lookup never
        // lazy-loads them back on every page. The season service shares its instances with every other caller and
        // loads their dungeons, which would only make the cached value bigger - hence a copy with just these relations.
        return $this->cachedGlobal(
            sprintf('current_season:%s', $gameServerRegion->key),
            fn() => $this->seasonService
                ->getCurrentSeason($gameServerRegion)
                ?->fresh(['expansion', 'affixGroups.affixes']),
            3600,
        );
    }

    /**
     * The next season, but only once an admin has marked it ready to reveal (`Season::active`). A season is
     * seeded weeks - sometimes months - before it starts so its mapping can be reviewed, and until then it
     * must not surface in any view - every consumer of this method wants that gated value (#3761, #3868).
     */
    public function getNextSeasonForRegion(GameServerRegion $gameServerRegion): ?Season
    {
        return $this->cachedGlobal(
            sprintf('next_season:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                // Fall back to the current expansion if the next expansion is not known yet, then the next season
                // is still part of the current expansion
                $nextExpansion = $this->expansionService->getNextExpansion($gameServerRegion) ?? $this->getCurrentExpansionForRegion($gameServerRegion);

                $nextSeason = $this->expansionService->getNextSeason($nextExpansion, $gameServerRegion);

                return $nextSeason?->active ? $nextSeason : null;
            },
            3600,
        );
    }

    /**
     * @return Collection<string, ExpansionData>
     */
    public function getExpansionsData(GameServerRegion $gameServerRegion): Collection
    {
        return $this->cachedGlobal(
            sprintf('expansions_data:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                $allExpansions = Expansion::with(['dungeonsAndRaids'])->orderBy('released_at', 'desc')->get();

                /** @var Collection<string, ExpansionData> $expansionsData */
                $expansionsData = collect();
                foreach ($allExpansions as $expansion) {
                    $expansionsData->put($expansion->key, $this->expansionService->getData($this->seasonAffixGroupService, $expansion, $gameServerRegion));
                }

                return $expansionsData;
            },
            3600,
        );
    }

    /**
     * All valid affix groups we may select across all seasons (used by the create-route affix selector).
     *
     * @return Collection<int, AffixGroup>
     */
    public function getAllAffixGroupsForRegion(GameServerRegion $gameServerRegion): Collection
    {
        return $this->cachedGlobal(
            sprintf('all_affix_groups:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                $allAffixGroups = collect();
                foreach ($this->getExpansionsData($gameServerRegion) as $expansionData) {
                    $allAffixGroups = $allAffixGroups->merge($expansionData->getExpansionSeason()->getAffixGroups()->getAllAffixGroups());
                }

                return $allAffixGroups;
            },
            3600,
        );
    }

    /**
     * The current affix group per expansion key (used by the create-route affix selector).
     *
     * @return Collection<string, AffixGroup|null>
     */
    public function getAllCurrentAffixesForRegion(GameServerRegion $gameServerRegion): Collection
    {
        return $this->cachedGlobal(
            sprintf('all_current_affixes:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                $allCurrentAffixes = collect();
                foreach ($this->getExpansionsData($gameServerRegion) as $expansionData) {
                    $allCurrentAffixes->put($expansionData->getExpansion()->key, $expansionData->getExpansionSeason()->getAffixGroups()->getCurrentAffixGroup());
                }

                return $allCurrentAffixes;
            },
            3600,
        );
    }

    /**
     * All affix groups grouped by active expansion key (used by the discover/heatmap search filters).
     *
     * @return Collection<string, Collection<int, AffixGroup>>
     */
    public function getAllAffixGroupsByActiveExpansion(GameServerRegion $gameServerRegion): Collection
    {
        return $this->cachedGlobal(
            sprintf('all_affix_groups_by_active_expansion:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                $expansionsData                  = $this->getExpansionsData($gameServerRegion);
                $allAffixGroupsByActiveExpansion = collect();
                foreach ($this->getActiveExpansions() as $activeExpansion) {
                    /** @var ExpansionData $expansionData */
                    $expansionData = $expansionsData->get($activeExpansion->key);
                    $allAffixGroupsByActiveExpansion->put($expansionData->getExpansion()->key, $expansionData->getExpansionSeason()->getAffixGroups()->getAllAffixGroups());
                }

                return $allAffixGroupsByActiveExpansion;
            },
            3600,
        );
    }

    /**
     * The featured affixes grouped by active expansion key (used by the discover/heatmap search filters).
     *
     * @return Collection<string, Collection<int, Affix>>
     */
    public function getFeaturedAffixesByActiveExpansion(GameServerRegion $gameServerRegion): Collection
    {
        return $this->cachedGlobal(
            sprintf('featured_affixes_by_active_expansion:%s', $gameServerRegion->key),
            function () use ($gameServerRegion) {
                $expansionsData                   = $this->getExpansionsData($gameServerRegion);
                $featuredAffixesByActiveExpansion = collect();
                foreach ($this->getActiveExpansions() as $activeExpansion) {
                    /** @var ExpansionData $expansionData */
                    $expansionData = $expansionsData->get($activeExpansion->key);
                    $featuredAffixesByActiveExpansion->put($expansionData->getExpansion()->key, $expansionData->getExpansionSeason()->getAffixGroups()->getFeaturedAffixes());
                }

                return $featuredAffixesByActiveExpansion;
            },
            3600,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getGameServerRegionViewVariables(GameServerRegion $gameServerRegion, bool $useCache = true): array
    {
        $previousForceRefresh = $this->forceRefresh;
        $this->forceRefresh   = $this->forceRefresh || !$useCache;

        try {
            return [
                // Expansions/season data
                'expansionsData' => $this->getExpansionsData($gameServerRegion),

                'currentSeason'    => $this->getCurrentSeasonForRegion($gameServerRegion),
                'nextSeason'       => $this->getNextSeasonForRegion($gameServerRegion),
                'currentExpansion' => $this->getCurrentExpansionForRegion($gameServerRegion),

                // Search
                'allAffixGroupsByActiveExpansion'  => $this->getAllAffixGroupsByActiveExpansion($gameServerRegion),
                'featuredAffixesByActiveExpansion' => $this->getFeaturedAffixesByActiveExpansion($gameServerRegion),

                // Create route
                'allAffixGroups'    => $this->getAllAffixGroupsForRegion($gameServerRegion),
                'allCurrentAffixes' => $this->getAllCurrentAffixesForRegion($gameServerRegion),
            ];
        } finally {
            $this->forceRefresh = $previousForceRefresh;
        }
    }

    /**
     * An API request produces JSON and never renders a view, so it needs no view variables - unless
     * it's one of the few whitelisted paths that deliberately render a view anyway. Whether a
     * request is an API request is not this service's call to make; ApiRequestPath owns it.
     */
    public function shouldLoadViewVariables(string $pathInfo): bool
    {
        if (Str::startsWith($pathInfo, self::VIEW_VARIABLES_URL_WHITELIST)) {
            return true;
        }

        return !ApiRequestPath::matches($pathInfo);
    }

    /**
     * Base query shared by the dungeon/raid getters, ordered by most recent expansion then dungeon name.
     *
     * @return Builder<Dungeon>
     */
    private function dungeonsByExpansionQuery(): Builder
    {
        /** @noinspection PhpIncompatibleReturnTypeInspection */
        return Dungeon::select('dungeons.*')
            ->join('expansions', 'dungeons.expansion_id', '=', 'expansions.id')
            ->orderByRaw('expansions.released_at DESC, dungeons.name');
    }

    /**
     * Memoizes (per request) and caches (per release) the result of $compute under its own cache key.
     *
     * Region/season-sensitive data should pass a shorter $localTtl (e.g. 3600) since the current/next
     * expansion and season can change every hour.
     *
     * @template T
     *
     * @param  Closure(): T $compute
     * @return T
     */
    private function cachedGlobal(string $name, Closure $compute, int $localTtl = 86400): mixed
    {
        $key = sprintf('view_data:%s:%s', $this->release, $name);

        $memo    = $this->getMemo();
        $memoKey = sprintf('%s:%d', $key, $this->forceRefresh);

        // Boxed, because a cache store treats a null value as a miss - an unboxed null (no next season
        // revealed, most of the year) would be recomputed on every request.
        /** @var array{value: T} $boxed */
        $boxed = $memo[$memoKey] ??= $this->rememberLocal(
            sprintf('%s:boxed', $key),
            $localTtl,
            fn(): array => [
                'value' => $this->cacheService->setCacheEnabled(!$this->forceRefresh)
                    ->remember($key, $compute, config('keystoneguru.cache.global_view_variables.ttl')),
            ],
        );

        return $boxed['value'];
    }

    /**
     * The values this instance has already read. Held through once(), because Octane flushes that between requests.
     *
     * A once() around a cached getter itself never hits: it compares the closures it captures by identity, and every
     * call passes a new one.
     *
     * @return ArrayObject<string, array{value: mixed}>
     */
    private function getMemo(): ArrayObject
    {
        return once(static fn() => new ArrayObject());
    }
}
