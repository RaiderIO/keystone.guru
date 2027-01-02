<?php

namespace App\Service\DungeonRoute;

use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlan;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlanner;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlannerException;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlanOptions;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Tags\TagCategory;
use App\Models\User;
use App\Repositories\Interfaces\DungeonFloorSwitchMarkerRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Repositories\Interfaces\EnemyPackRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonRoute\Dtos\GeneratedTestRoute;
use App\Service\DungeonRoute\Exceptions\TestDungeonRouteGeneratorException;
use App\Service\DungeonRoute\RoutePlanning\DatabaseRoutePlanningWorld;
use App\Service\Season\SeasonServiceInterface;
use App\Service\WalkGraph\PackDistanceServiceInterface;
use App\Service\WalkGraph\PackReachabilityServiceInterface;
use App\Service\WalkGraph\WalkGraphServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

class TestDungeonRouteGeneratorService implements TestDungeonRouteGeneratorServiceInterface
{
    /** APP_ENV is `production` on staging too - APP_TYPE is what tells the deployments apart. */
    private const array ALLOWED_APP_TYPES = [
        'local',
        'staging',
    ];

    private const int TARGET_FORCES_PERCENTAGE_MIN = 100;

    /** Real routes end barely above the required forces. */
    private const int TARGET_FORCES_PERCENTAGE_MAX = 104;

    /** How far below and above the planned key level the route's level range may reach. */
    private const int LEVEL_RANGE_BELOW_MAX = 2;

    private const int LEVEL_RANGE_ABOVE_MAX = 3;

    public function __construct(
        private readonly SeasonServiceInterface                      $seasonService,
        private readonly CoordinatesServiceInterface                 $coordinatesService,
        private readonly PackDistanceServiceInterface                $packDistanceService,
        private readonly PackReachabilityServiceInterface            $packReachabilityService,
        private readonly WalkGraphServiceInterface                   $walkGraphService,
        private readonly DungeonRouteRepositoryInterface             $dungeonRouteRepository,
        private readonly TagRepositoryInterface                      $tagRepository,
        private readonly KillZoneRepositoryInterface                 $killZoneRepository,
        private readonly KillZoneEnemyRepositoryInterface            $killZoneEnemyRepository,
        private readonly EnemyRepositoryInterface                    $enemyRepository,
        private readonly EnemyPackRepositoryInterface                $enemyPackRepository,
        private readonly NpcEnemyForcesRepositoryInterface           $npcEnemyForcesRepository,
        private readonly DungeonStartRepositoryInterface             $dungeonStartRepository,
        private readonly DungeonFloorSwitchMarkerRepositoryInterface $dungeonFloorSwitchMarkerRepository,
    ) {
    }

    public function isAvailable(): bool
    {
        $appType = config('app.type');

        // APP_TYPE falls back to `local` when unset - never let that fallback open this up on a production APP_ENV
        return in_array($appType, self::ALLOWED_APP_TYPES, true)
            && ($appType === 'staging' || config('app.env') !== 'production');
    }

    public function generate(
        Dungeon      $dungeon,
        User         $author,
        int          $count,
        int          $publishedStateId,
        ?GameVersion $gameVersion = null,
        ?int         $keyLevel = null,
        ?int         $seed = null,
    ): Collection {
        $this->ensureAvailable();

        if ($count < 1 || $count > self::MAX_ROUTES_PER_DUNGEON) {
            throw new TestDungeonRouteGeneratorException(
                sprintf('Route count must be between 1 and %d, got %d', self::MAX_ROUTES_PER_DUNGEON, $count),
            );
        }

        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault($gameVersion);
        if ($mappingVersion === null) {
            throw new TestDungeonRouteGeneratorException(sprintf('Dungeon %s has no mapping version', $dungeon->key));
        }

        $world = $this->makeWorld($mappingVersion);
        if ($world->getGroups() === []) {
            throw new TestDungeonRouteGeneratorException(
                sprintf('Dungeon %s has no enemies on mapping version %d', $dungeon->key, $mappingVersion->id),
            );
        }

        $enemiesById = $this->enemyRepository->getByMappingVersion($mappingVersion)->keyBy('id');
        $season      = $this->seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getDefaultRegion());
        $keyLevelMin = $season === null ? (int)config('keystoneguru.keystone.levels.default_min') : $season->key_level_min;
        $keyLevelMax = $season === null ? (int)config('keystoneguru.keystone.levels.default_max') : $season->key_level_max;
        $seed ??= random_int(0, PHP_INT_MAX - self::MAX_ROUTES_PER_DUNGEON);

        $result = collect();
        for ($i = 1; $i <= $count; $i++) {
            $routeSeed     = $seed + $i - 1;
            $randomizer    = new Randomizer(new Xoshiro256StarStar($routeSeed));
            $routeKeyLevel = $keyLevel ?? $randomizer->getInt($keyLevelMin, $keyLevelMax);
            $targetForces  = (int)ceil(
                $mappingVersion->enemy_forces_required * $randomizer->getInt(self::TARGET_FORCES_PERCENTAGE_MIN, self::TARGET_FORCES_PERCENTAGE_MAX) / 100,
            );

            try {
                $plan = new WalkedRoutePlanner($world)->plan(new WalkedRoutePlanOptions($routeKeyLevel, $targetForces, $randomizer));
            } catch (WalkedRoutePlannerException $exception) {
                throw new TestDungeonRouteGeneratorException(
                    sprintf('Could not plan route %d of %s (seed %d): %s', $i, $dungeon->key, $routeSeed, $exception->getMessage()),
                    previous: $exception,
                );
            }

            $levelMin = $routeKeyLevel < $keyLevelMin ? $routeKeyLevel :
                max($keyLevelMin, $routeKeyLevel - $randomizer->getInt(0, self::LEVEL_RANGE_BELOW_MAX));
            $levelMax = $routeKeyLevel > $keyLevelMax ? $routeKeyLevel :
                min($keyLevelMax, $routeKeyLevel + $randomizer->getInt(0, self::LEVEL_RANGE_ABOVE_MAX));

            $dungeonRoute = DB::transaction(fn() => $this->generateRoute(
                $dungeon,
                $mappingVersion,
                $author,
                $publishedStateId,
                sprintf('Test route %d - %s (%s)', $i, __($dungeon->name, [], 'en_US'), $plan->style->value),
                $levelMin,
                $levelMax,
                $season?->id,
                $world->findDungeonStartId($plan->start),
                $plan,
                $enemiesById,
            ));

            $result->push(new GeneratedTestRoute($dungeonRoute, $plan, $routeSeed, $routeKeyLevel));
        }

        return $result;
    }

    public function deleteGenerated(int $limit, ?User $author = null): array
    {
        $this->ensureAvailable();

        $dungeonRoutes = $this->dungeonRouteRepository->getTaggedByAuthor(self::TAG_NAME, $author, $limit);
        foreach ($dungeonRoutes as $dungeonRoute) {
            $dungeonRoute->delete();
        }

        return [
            'deleted'   => $dungeonRoutes->count(),
            'remaining' => $this->countGenerated($author),
        ];
    }

    public function countGenerated(?User $author = null): int
    {
        return $this->dungeonRouteRepository->countTaggedByAuthor(self::TAG_NAME, $author);
    }

    protected function makeWorld(MappingVersion $mappingVersion): DatabaseRoutePlanningWorld
    {
        return new DatabaseRoutePlanningWorld(
            $this->coordinatesService,
            $this->packDistanceService,
            $this->packReachabilityService,
            $this->walkGraphService,
            $this->enemyRepository,
            $this->enemyPackRepository,
            $this->npcEnemyForcesRepository,
            $this->dungeonStartRepository,
            $this->dungeonFloorSwitchMarkerRepository,
            $mappingVersion,
        );
    }

    /**
     * @param Collection<int, Enemy> $enemiesById
     */
    private function generateRoute(
        Dungeon         $dungeon,
        MappingVersion  $mappingVersion,
        User            $author,
        int             $publishedStateId,
        string          $title,
        int             $levelMin,
        int             $levelMax,
        ?int            $seasonId,
        ?int            $dungeonStartId,
        WalkedRoutePlan $plan,
        Collection      $enemiesById,
    ): DungeonRoute {
        $dungeonRoute = $this->dungeonRouteRepository->create([
            'public_key'         => DungeonRoute::generateRandomPublicKey(),
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'dungeon_start_id'   => $dungeonStartId,
            'season_id'          => $seasonId,
            'faction_id'         => Faction::ALL[Faction::FACTION_UNSPECIFIED],
            'published_state_id' => $publishedStateId,
            'title'              => $title,
            'description'        => '',
            'level_min'          => $levelMin,
            'level_max'          => $levelMax,
            'expires_at'         => null,
        ]);

        $this->tagRepository->create([
            'context_id'      => $author->id,
            'context_class'   => User::class,
            'tag_category_id' => TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL],
            'model_id'        => $dungeonRoute->id,
            'model_class'     => DungeonRoute::class,
            'name'            => self::TAG_NAME,
            'color'           => null,
        ]);

        foreach ($plan->pulls as $index => $enemyIds) {
            $this->createPull($dungeonRoute, $enemiesById->only($enemyIds)->values(), $index + 1);
        }

        // published_at is guarded, so create() would drop it
        $dungeonRoute->forceFill([
            'enemy_forces' => $dungeonRoute->getEnemyForces(),
            'published_at' => Carbon::now(),
        ])->save();

        return $dungeonRoute;
    }

    /**
     * @param Collection<int, Enemy> $enemies
     */
    private function createPull(DungeonRoute $dungeonRoute, Collection $enemies, int $index): void
    {
        $killZone = $this->killZoneRepository->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $enemies->firstOrFail()->floor_id,
            'color'            => sprintf('#%06X', random_int(0, 0xFFFFFF)),
            'description'      => '',
            'index'            => $index,
            'lat'              => $enemies->avg('lat'),
            'lng'              => $enemies->avg('lng'),
        ]);

        $this->killZoneEnemyRepository->insert($enemies->map(static fn(Enemy $enemy) => [
            'kill_zone_id' => $killZone->id,
            'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
            'mdt_id'       => $enemy->mdt_id,
            'enemy_id'     => $enemy->id,
        ])->values()->all());
    }

    /**
     * @throws TestDungeonRouteGeneratorException
     */
    private function ensureAvailable(): void
    {
        if (!$this->isAvailable()) {
            throw new TestDungeonRouteGeneratorException(
                sprintf('Generating test routes is not available on app type %s', config('app.type')),
            );
        }
    }
}
