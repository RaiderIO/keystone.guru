<?php

namespace App\Service\Dungeon;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\PageViewCountRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cookies\CookieServiceInterface;
use App\Service\Dungeon\Logging\DungeonServiceLoggingInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use UnexpectedValueException;

class DungeonService implements DungeonServiceInterface
{
    private const string DUNGEON_CONTEXT_COOKIE = 'dungeon_context';

    public function __construct(
        private readonly CookieServiceInterface           $cookieService,
        private readonly SeasonServiceInterface           $seasonService,
        private readonly DungeonServiceLoggingInterface   $log,
        private readonly GameVersionServiceInterface      $gameVersionService,
        private readonly DungeonRepositoryInterface       $dungeonRepository,
        private readonly PageViewCountRepositoryInterface $pageViewCountRepository,
        private readonly CacheServiceInterface            $cacheService,
    ) {
    }

    public function importInstanceIdsFromCsv(string $filePath): bool
    {
        try {
            $this->log->importInstanceIdsFromCsvStart($filePath);

            $csvContents = file_get_contents($filePath);

            if ($csvContents === false) {
                $this->log->importInstanceIdsFromCsvUnableToParseFile();

                return false;
            }

            $csv = str_getcsv_assoc($csvContents);

            $headers = array_shift($csv);

            $indexId    = array_search('ID', $headers ?? []);
            $indexMapId = array_search('MapID', $headers ?? []);

            $dungeons = Dungeon::whereNotNull('map_id')->get()->keyBy('map_id');

            foreach ($csv as $index => $row) {
                $instanceId = $row[$indexId];

                if (empty($instanceId) || !is_numeric($instanceId)) {
                    $this->log->importInstanceIdsFromCsvInstanceIdEmpty($index);

                    continue;
                }

                /** @var Dungeon|null $dungeon */
                $dungeon = $dungeons->get($row[$indexMapId]);
                if ($dungeon === null) {
                    // Don't log - there's going to be MANY dungeons we don't know about

                    continue;
                }

                if ($dungeon->instance_id === null && $dungeon->update([
                    'instance_id' => $instanceId,
                ])) {
                    $this->log->importInstanceIdsFromCsvUpdatedZoneId($dungeon->key, (int)$instanceId);
                }
            }
        } finally {
            $this->log->importInstanceIdsFromCsvEnd();
        }

        return true;
    }

    public function setDungeonContext(Dungeon $dungeon, ?User $user): void
    {
        $user?->update(['dungeon_id' => $dungeon->id]);
        $user?->load('dungeon');

        // Unit tests and artisan commands don't like this
        // Nor do we want to keep setting the cookie if it hasn't changed
        if (!app()->runningInConsole() && ($_COOKIE[self::DUNGEON_CONTEXT_COOKIE] ?? null) !== $dungeon->key) {
            // Set the new cookie
            $this->cookieService->setCookie(self::DUNGEON_CONTEXT_COOKIE, $dungeon->key);
        }
    }

    public function getDungeonContext(?User $user): Dungeon
    {
        $dungeon = null;
        if ($user === null) {
            if (isset($_COOKIE[self::DUNGEON_CONTEXT_COOKIE])) {
                $dungeon = Dungeon::firstWhere('key', $_COOKIE[self::DUNGEON_CONTEXT_COOKIE]) ?? null;
            }
        } else {
            $dungeon = $user->dungeon;
        }

        // Use the service so the game_version cookie is respected for guests
        $gameVersion = $this->gameVersionService->getGameVersion($user);
        // The header resolves the context on every page; the season's dungeon list is cached, its mapping versions are not
        $gameVersionDungeons = $this->getDungeonsForGameVersion($gameVersion, GameServerRegion::getUserOrDefaultRegion($user));
        if ($dungeon !== null && (
            ($dungeon->active && $gameVersionDungeons->contains('id', $dungeon->id)) ||
            $this->isUsableInGameVersion($dungeon, $gameVersion)
        )) {
            return $dungeon;
        }

        $fallbackDungeon = $gameVersionDungeons->first(static fn(Dungeon $gameVersionDungeon): bool => $gameVersionDungeon->active)
            ?? $dungeon
            ?? Dungeon::active()->where('expansion_id', $gameVersion->expansion_id)->first()
            ?? throw new UnexpectedValueException(sprintf('Expansion %d has no active dungeons', $gameVersion->expansion_id));

        if ($fallbackDungeon->id !== $dungeon?->id) {
            $this->setDungeonContext($fallbackDungeon, $user);
        }

        return $fallbackDungeon;
    }

    public function getDungeonContextForGameVersion(
        GameVersion $gameVersion,
        ?User       $user,
        ?Closure    $filter = null,
    ): ?Dungeon {
        $contextDungeon = $this->getDungeonContext($user);

        if ($this->isUsableInGameVersion($contextDungeon, $gameVersion) && ($filter === null || $filter($contextDungeon))) {
            return $contextDungeon;
        }

        return $this->getDefaultDungeon($gameVersion, $filter, GameServerRegion::getUserOrDefaultRegion($user));
    }

    public function getDefaultDungeon(GameVersion $gameVersion, ?Closure $filter = null, ?GameServerRegion $region = null): ?Dungeon
    {
        return $this->getDungeonsForGameVersion($gameVersion, $region)->first(
            fn(Dungeon $dungeon): bool => $this->isUsableInGameVersion($dungeon, $gameVersion) && ($filter === null || $filter($dungeon)),
        );
    }

    public function isUsableInGameVersion(Dungeon $dungeon, GameVersion $gameVersion): bool
    {
        return $dungeon->active && $dungeon->getCurrentMappingVersionForGameVersion($gameVersion) !== null;
    }

    public function getDungeonsForGameVersion(GameVersion $gameVersion, ?GameServerRegion $region = null): Collection
    {
        // Only ever the current season - a season is seeded weeks ahead of its start for review and QA
        // (#3739), and until it starts its dungeons are not playable, so they must not push the current
        // season's dungeons out of the selector (#3761). The upcoming season gets its own entry point
        // instead: the "next season" card that HeaderComposer adds to the dungeon context bar.
        $currentSeason = $this->seasonService->getCurrentSeason($gameVersion->expansion, $region);

        return $currentSeason === null ? $this->getGameVersionDungeons($gameVersion) : $this->getSeasonDungeons($currentSeason);
    }

    public function getExclusiveDungeonIds(GameVersion $gameVersion, Collection $dungeons): Collection
    {
        if ($gameVersion->parent_game_version_id === null || $dungeons->isEmpty()) {
            return collect();
        }

        $dungeonIds   = $dungeons->pluck('id');
        $inheritedIds = $this->dungeonRepository->getIdsWithMappingVersionInGameVersions($dungeonIds, [$gameVersion->parent_game_version_id]);

        return $dungeonIds->diff($inheritedIds)->values();
    }

    public function getViewShares(Collection $dungeons): Collection
    {
        // The counts only change when page-views:prune aggregates another day, so every page can share one read.
        /** @var Collection<int, int> $viewsPerDungeon */
        $viewsPerDungeon = $this->cacheService->remember(
            'dungeon_views',
            fn() => $this->pageViewCountRepository->getViewsPerDungeon(
                Carbon::today()->subDays(config('keystoneguru.page_views.dungeon_views_days')),
            ),
            config('keystoneguru.cache.dungeon_views.ttl'),
        );

        $views     = $dungeons->mapWithKeys(static fn(Dungeon $dungeon): array => [$dungeon->id => $viewsPerDungeon->get($dungeon->id, 0)]);
        $mostViews = $views->max();
        if (!$mostViews) {
            return collect();
        }

        return $views->map(static fn(int $dungeonViews): float => $dungeonViews / $mostViews);
    }

    /**
     * Every active dungeon and raid that has a mapping for the game version, ordered by selector group and then
     * by translated name. Names are compared transliterated to ASCII: the app image ships without ext-intl, so
     * there is no Collator, and a byte compare would sort accented initials after Z.
     *
     * @return Collection<int, Dungeon>
     */
    private function getGameVersionDungeons(GameVersion $gameVersion): Collection
    {
        return $this->dungeonRepository->getActiveForGameVersion($gameVersion)
            ->sortBy([
                static fn(Dungeon $a, Dungeon $b) => $a->getSelectorGroup()->sortOrder() <=> $b->getSelectorGroup()->sortOrder(),
                static fn(Dungeon $a, Dungeon $b) => strcasecmp(Str::ascii(__($a->name)), Str::ascii(__($b->name))),
            ])
            ->values();
    }

    /**
     * SeasonService hands out its seasons with `dungeons` eager-loaded, which makes this free on every page
     * the header renders. Never loadMissing() the relation instead: those seasons live in a service-level
     * cache, and a relation memoised onto them outlives the request (a stale dungeon list once had a route
     * created against the wrong dungeon). A season handed over without it is queried, never lazy-loaded.
     *
     * @return Collection<int, Dungeon>
     */
    private function getSeasonDungeons(Season $season): Collection
    {
        return $season->relationLoaded('dungeons') ? $season->dungeons : $season->dungeons()->get();
    }
}
