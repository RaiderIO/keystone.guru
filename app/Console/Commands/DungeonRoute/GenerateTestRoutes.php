<?php

namespace App\Console\Commands\DungeonRoute;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Service\DungeonRoute\Dtos\GeneratedTestRoute;
use App\Service\DungeonRoute\Exceptions\TestDungeonRouteGeneratorException;
use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class GenerateTestRoutes extends Command
{
    private const int DELETE_BATCH_SIZE = 25;

    private const int DEFAULT_AUTHOR_ID = 1;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dungeonroute:generatetest
        {--dungeon=* : Dungeon key(s) to generate routes for}
        {--season= : Season id to generate routes for every dungeon of, or "current"}
        {--count=5 : Routes per dungeon (1-20)}
        {--author= : User id that owns the routes, default 1. When deleting, only delete the routes of this user}
        {--published-state=world : unpublished, team, world_with_link or world}
        {--key-level= : Key level to plan pull sizes for; default a random level in the season\'s range per route}
        {--seed= : Integer seed; route i of a dungeon is planned from seed + i - 1, so a batch can be generated again}
        {--delete : Delete generated test routes instead}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Local/staging only: generates throwaway routes that walk from the start past every boss to the final boss, reaching the required enemy forces.';

    public function handle(
        TestDungeonRouteGeneratorServiceInterface $testDungeonRouteGeneratorService,
        SeasonServiceInterface                    $seasonService,
        UserRepositoryInterface                   $userRepository,
        DungeonRepositoryInterface                $dungeonRepository,
        SeasonRepositoryInterface                 $seasonRepository,
    ): int {
        try {
            $authorOption = $this->option('author');
            $authorId     = $authorOption === null ? self::DEFAULT_AUTHOR_ID : filter_var($authorOption, FILTER_VALIDATE_INT);
            $author       = $authorId === false ? null : $userRepository->find($authorId);
            if ($author === null) {
                $this->error(sprintf('No user with id %s.', $authorOption));

                return self::FAILURE;
            }

            if ($this->option('delete')) {
                return $this->deleteGenerated($testDungeonRouteGeneratorService, $authorOption === null ? null : $author);
            }

            $dungeons = $this->resolveDungeons($seasonService, $dungeonRepository, $seasonRepository);
            if ($dungeons->isEmpty()) {
                $this->error('Pass --dungeon=<key> or --season=<id|current>.');

                return self::FAILURE;
            }

            $publishedState = (string)$this->option('published-state');
            if (!isset(PublishedState::ALL[$publishedState])) {
                $this->error(sprintf('Unknown published state %s.', $publishedState));

                return self::FAILURE;
            }

            $keyLevel = $this->getIntOption('key-level');
            $seed     = $this->getIntOption('seed');
            if ($keyLevel === false || $seed === false) {
                return self::FAILURE;
            }

            foreach ($dungeons as $dungeon) {
                $startedAt           = microtime(true);
                $generatedTestRoutes = $testDungeonRouteGeneratorService->generate(
                    $dungeon,
                    $author,
                    (int)$this->option('count'),
                    PublishedState::ALL[$publishedState],
                    null,
                    $keyLevel,
                    $seed,
                );

                $this->info(sprintf(
                    '%s: %d routes in %.1fs',
                    $dungeon->key,
                    $generatedTestRoutes->count(),
                    microtime(true) - $startedAt,
                ));
                $this->printRoutes($generatedTestRoutes);
            }
        } catch (TestDungeonRouteGeneratorException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return int|false|null the option's value; null when not given, false when it is not an integer
     */
    private function getIntOption(string $name): int|false|null
    {
        $value = $this->option($name);
        if ($value === null) {
            return null;
        }

        $intValue = filter_var($value, FILTER_VALIDATE_INT);
        if ($intValue === false) {
            $this->error(sprintf('--%s must be an integer, got %s.', $name, is_string($value) ? $value : gettype($value)));
        }

        return $intValue;
    }

    /**
     * @param Collection<int, GeneratedTestRoute> $generatedTestRoutes
     */
    private function printRoutes(Collection $generatedTestRoutes): void
    {
        $this->table(
            ['Route', 'Pulls', 'Forces', 'Style', 'Seed', 'Key', 'Walked', 'Backbone', 'Ratio', 'Aggro violations', 'Floor switches'],
            $generatedTestRoutes->map(static function (GeneratedTestRoute $generatedTestRoute) {
                $dungeonRoute = $generatedTestRoute->dungeonRoute;
                $statistics   = $generatedTestRoute->plan->statistics;
                $required     = $dungeonRoute->mappingVersion->enemy_forces_required ?? 0;

                return [
                    $dungeonRoute->public_key,
                    count($generatedTestRoute->plan->pulls),
                    $required > 0 ? sprintf('%.1f%%', $dungeonRoute->enemy_forces / $required * 100) : (string)$dungeonRoute->enemy_forces,
                    $generatedTestRoute->plan->style->value,
                    $generatedTestRoute->seed,
                    $generatedTestRoute->keyLevel,
                    sprintf('%dyd', $statistics->walkedDistance),
                    sprintf('%dyd', $statistics->backboneDistance),
                    $statistics->getWalkedToBackboneRatio() === null ? '-' : sprintf('%.2f', $statistics->getWalkedToBackboneRatio()),
                    $statistics->aggroViolations,
                    $statistics->floorSwitches,
                ];
            })->all(),
        );
    }

    /**
     * @throws TestDungeonRouteGeneratorException
     */
    private function deleteGenerated(TestDungeonRouteGeneratorServiceInterface $testDungeonRouteGeneratorService, ?User $author): int
    {
        $deleted = 0;
        do {
            $result = $testDungeonRouteGeneratorService->deleteGenerated(self::DELETE_BATCH_SIZE, $author);
            $deleted += $result['deleted'];
        } while ($result['deleted'] > 0 && $result['remaining'] > 0);

        $this->info(sprintf('Deleted %d generated test routes.', $deleted));

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Dungeon>
     */
    private function resolveDungeons(
        SeasonServiceInterface     $seasonService,
        DungeonRepositoryInterface $dungeonRepository,
        SeasonRepositoryInterface  $seasonRepository,
    ): Collection {
        /** @var array<string> $dungeonKeys */
        $dungeonKeys = $this->option('dungeon');
        $seasonId    = $this->option('season');

        $dungeons = collect();
        if (!empty($dungeonKeys)) {
            $dungeons = $dungeonRepository->getByKeys($dungeonKeys);

            foreach (array_diff($dungeonKeys, $dungeons->pluck('key')->all()) as $unknownKey) {
                $this->warn(sprintf('Unknown dungeon key %s, skipping.', $unknownKey));
            }
        }

        if ($seasonId !== null) {
            $season = $seasonId === 'current' ? $seasonService->getCurrentSeason(GameServerRegion::getDefaultRegion()) : $seasonRepository->find((int)$seasonId);
            if ($season === null) {
                $this->warn(sprintf('Unknown season %s, skipping.', $seasonId));
            } else {
                $dungeons = $dungeons->concat($season->dungeons)->unique('id');
            }
        }

        return $dungeons->values();
    }
}
