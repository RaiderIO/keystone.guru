<?php

namespace App\Console\Commands\Scheduler\Discover;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Jobs\RefreshDiscoverCache;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;

class Cache extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'discover:cache {--async=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Caches all search results for routes for the route discovery page';

    /**
     * Execute the console command.
     */
    public function handle(
        DiscoverServiceInterface         $discoverService,
        ExpansionServiceInterface        $expansionService,
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
    ): int {
        return $this->trackTime(function () use ($discoverService, $expansionService, $seasonAffixGroupService) {
            $async = (bool)$this->option('async');

            if ($async) {
                $this->info('Caching Discover pages async');
                RefreshDiscoverCache::dispatch();

                return 0;
            }

            set_time_limit(3600);

//            dump('Caching Discover pages');
            $this->info('Caching Discover pages');

            // Disable cache so that we may refresh it
            $discoverService = $discoverService->withCache(false);
            $region          = GameServerRegion::getDefaultRegion();

            $expansions = array_filter([
                $expansionService->getCurrentExpansion($region),
                // Next expansion is usually going to be empty, unless we're actively approaching a new expansion
                $expansionService->getNextExpansion($region),
            ]);

            // Refresh caches for all categories
            foreach ($expansions as $expansion) {
                /** @var Expansion $expansion */
//                dump(sprintf('- %s', $expansion->key));
                $this->info(sprintf('- %s', $expansion->key));

                $expansion->load('dungeonsAndRaids');

                // First we will parse all pages for a certain expansion (just let me see all dungeons for an expansion)
                $discoverService = $discoverService->withExpansion($expansion);
                $discoverService->popular();
                $discoverService->new();
                $discoverService->popularGroupedByDungeon();

                // In theory this can lead to cache misses when we're in the process of switching seasons, but I'll take it
                /** @var Season[] $seasons */
                $seasons = array_filter([
                    $expansionService->getCurrentSeason($expansion, $region),
                    $expansionService->getNextSeason($expansion, $region),
                ]);

                // Now, if this expansion has a current season, re-build all the pages as if they're viewing the
                // :expansion/season/:season page. Remember, an expansion's season can have dungeons from any other expansion into it
                // The cache key changes when you assign a season to the DiscoverService so those pages need to be cached again
                foreach ($seasons as $season) {
//                    dump(sprintf('- %s', $season->name));
                    $this->info(sprintf('- %s', $season->name));

                    // Only cache the current and next affix groups
                    // The other affix groups are not queried as often so they can miss the cache
                    $affixGroups = array_filter([
                        $seasonAffixGroupService->getCurrentAffixGroup($season, $region),
                        $seasonAffixGroupService->getNextAffixGroup($season, $region),
                    ]);

                    foreach ($affixGroups as $affixGroup) {
//                        dump(sprintf('-- AffixGroup %s', $affixGroup->getTextAttribute()));
                        $this->info(sprintf('-- AffixGroup %s', $affixGroup->getTextAttribute()));
                        $discoverService->popularGroupedByDungeonByAffixGroup($affixGroup);
                    }

                    $discoverService->popularBySeason($season);
                    $discoverService->newBySeason($season);

                    $discoverService = $discoverService->withSeason($season);
                    $discoverService->popularGroupedByDungeon();
                    foreach ($season->dungeons()->active()->get() as $dungeon) {
//                        dump(sprintf('-- Dungeon %s', $dungeon->key));
                        $this->info(sprintf('-- Dungeon %s (%s)', __($dungeon->name), $dungeon->key));

                        $discoverService->popularByDungeon($dungeon);
                        $discoverService->newByDungeon($dungeon);

                        foreach ($affixGroups as $affixGroup) {
//                            dump(sprintf('--- AffixGroup %s', $affixGroup->getTextAttribute()));
                            $this->info(sprintf('--- AffixGroup %s', $affixGroup->getTextAttribute()));
                            $discoverService->popularGroupedByDungeonByAffixGroup($affixGroup);
                        }
                    }
                }

                // Reset for the next iteration
                $discoverService = $discoverService->withSeason(null);
            }

            return 0;
        });
    }
}
