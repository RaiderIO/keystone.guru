<?php

namespace Tests\Browser;

use App\Features\DungeonRouteCompare;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Feature\Feature;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature as PennantFeature;
use RuntimeException;

/**
 * The rows the browser smoke test (sh/e2e/smoke) visits: an admin with a random password, a team and two public
 * routes of one current season dungeon with a pull each. Everything else on the pages is seeded data.
 *
 * @phpstan-type SmokeState array{
 *     userId: int,
 *     teamId: int,
 *     compareFeatureWasActive: bool|null,
 *     login: array{email: string, password: string},
 *     paths: array<string, string>,
 * }
 */
class SmokeFixtures
{
    private const int PULLS_PER_ROUTE = 3;

    public function __construct(private readonly SeasonServiceInterface $seasonService)
    {
    }

    /**
     * @return SmokeState
     */
    public function create(): array
    {
        $this->assertDisposableEnvironment();

        return DB::transaction(function (): array {
            $password = Str::random(32);
            $user     = User::factory()->create([
                'name'         => 'Browser smoke test',
                'password'     => Hash::make($password),
                'legal_agreed' => true,
            ]);
            $user->addRole(Role::ROLE_ADMIN);

            $team = Team::create([
                'public_key'   => Team::generateRandomPublicKey(),
                'name'         => 'Browser smoke test',
                'description'  => null,
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'icon_file_id' => -1,
                'default_role' => TeamUserRole::Member,
            ]);
            $team->addMember($user, TeamUserRole::Admin);

            $dungeon        = $this->findDungeon();
            $mappingVersion = $this->getMappingVersion($dungeon);
            $dungeonRoute   = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
            $otherRoute     = $this->createDungeonRoute($user, $dungeon, $mappingVersion);

            $compareFeatureWasActive = $this->activateCompareFeature();

            return [
                'userId'                  => $user->id,
                'teamId'                  => $team->id,
                'compareFeatureWasActive' => $compareFeatureWasActive,
                'login'                   => ['email' => $user->email, 'password' => $password],
                'paths'                   => $this->getPaths($team, $dungeon, $mappingVersion, $dungeonRoute, $otherRoute),
            ];
        });
    }

    /**
     * @param SmokeState $state What create() returned
     */
    public function delete(array $state): void
    {
        $this->assertDisposableEnvironment();

        Team::query()->find($state['teamId'])?->delete();
        // Takes the user's routes with it
        User::query()->find($state['userId'])?->delete();

        $admin = PennantFeature::for(User::query()->findOrFail(Feature::ADMIN_USER_ID));
        match ($state['compareFeatureWasActive']) {
            true  => $admin->activate(DungeonRouteCompare::class),
            false => $admin->deactivate(DungeonRouteCompare::class),
            null  => $admin->forget(DungeonRouteCompare::class),
        };
    }

    /**
     * Creating an admin is only ever acceptable on a development or CI database, the same line LaratrustSeeder draws.
     */
    private function assertDisposableEnvironment(): void
    {
        if (config('app.type') !== 'local') {
            throw new RuntimeException('The browser smoke test fixtures only run with APP_TYPE=local');
        }
    }

    /**
     * The newest dungeon of the latest season that started. Between an expansion's release and its first season there
     * is no current season, so that one can not be asked for.
     */
    private function findDungeon(): Dungeon
    {
        return Dungeon::query()
            ->with('floors')
            ->active()
            ->where('heatmap_enabled', true)
            ->get()
            ->map(fn(Dungeon $dungeon): array => [
                'dungeon' => $dungeon,
                'season'  => $this->seasonService->getMostRecentSeasonForDungeon($dungeon),
            ])
            ->filter(static fn(array $candidate): bool => $candidate['season'] !== null)
            ->sortByDesc(static fn(array $candidate): array => [
                $candidate['season']->start->getTimestamp(),
                $candidate['dungeon']->id,
            ])
            ->first()['dungeon']
            ?? throw new RuntimeException('No active dungeon with a heatmap has had a season');
    }

    private function getMappingVersion(Dungeon $dungeon): MappingVersion
    {
        return $dungeon->getCurrentMappingVersionOrDefault(null)
            ?? throw new RuntimeException(sprintf('Dungeon %s has no mapping version', $dungeon->key));
    }

    private function createDungeonRoute(User $user, Dungeon $dungeon, MappingVersion $mappingVersion): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $user->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => $this->seasonService->getActiveSeasonForDungeon($dungeon, GameServerRegion::getDefaultRegion())?->id,
            'title'              => 'Browser smoke test',
            // An expiring route is a sandbox route, which can not be embedded
            'expires_at' => null,
        ]);

        $packs = Enemy::query()
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNotNull(['enemy_pack_id', 'floor_id', 'npc_id'])
            ->get()
            ->groupBy('enemy_pack_id')
            ->take(self::PULLS_PER_ROUTE);

        foreach ($packs->values() as $index => $enemies) {
            KillZone::factory()
                ->withEnemies(...$enemies->all())
                ->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'floor_id'         => $enemies->firstOrFail()->floor_id,
                    'index'            => $index + 1,
                    'description'      => '',
                    'lat'              => $enemies->avg('lat'),
                    'lng'              => $enemies->avg('lng'),
                ]);
        }

        return $dungeonRoute;
    }

    /**
     * @return bool|null What was stored before, null when nothing was
     */
    private function activateCompareFeature(): ?bool
    {
        $storedValue = Feature::query()
            ->where('name', DungeonRouteCompare::class)
            ->where('scope', sprintf('%s|%d', User::class, Feature::ADMIN_USER_ID))
            ->value('value');

        PennantFeature::for(User::query()->findOrFail(Feature::ADMIN_USER_ID))->activate(DungeonRouteCompare::class);

        return $storedValue === null ? null : $storedValue === 'true';
    }

    /**
     * @return array<string, string>
     */
    private function getPaths(
        Team           $team,
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        DungeonRoute   $dungeonRoute,
        DungeonRoute   $otherRoute,
    ): array {
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $floor       = $dungeon->floors->firstWhere('default', true) ?? $dungeon->floors->firstOrFail();

        $dungeonParameters = ['gameVersion' => $gameVersion, 'dungeon' => $dungeon];
        $routeParameters   = ['dungeon' => $dungeon, 'dungeonroute' => $dungeonRoute, 'title' => $dungeonRoute->getTitleSlug()];

        return array_map(static fn(array $route): string => route($route[0], $route[1] ?? [], false), [
            'home'            => ['home'],
            'newRoute'        => ['dungeonroute.new'],
            'discoverDungeon' => ['dungeonroutes.discoverdungeon', $dungeonParameters],
            'search'          => ['dungeon.dungeonroute.search.gameversion.dungeon', $dungeonParameters],
            'explore'         => ['dungeon.explore.gameversion.view', $dungeonParameters],
            'heatmap'         => ['dungeon.heatmap.gameversion.view', $dungeonParameters],
            'npc'             => ['npc.compendium.show', ['gameVersion' => $gameVersion, 'npc' => $this->findNpc($mappingVersion)]],
            'spell'           => ['spell.compendium.show', ['gameVersion' => $gameVersion, 'spell' => $this->findSpell($gameVersion)]],
            'routeView'       => ['dungeonroute.view', $routeParameters],
            'routeEmbed'      => ['dungeonroute.embed', $routeParameters],
            'routeEdit'       => ['dungeonroute.edit', $routeParameters],
            'compare'         => ['dungeonroute.compare', [
                'dungeon'   => $dungeon,
                'routeKeys' => implode(',', [$dungeonRoute->public_key, $otherRoute->public_key]),
            ]],
            'team'    => ['team.edit', ['team' => $team]],
            'profile' => ['profile.edit'],
            'mapping' => ['admin.floor.edit.mapping', [
                'dungeon'         => $dungeon,
                'floor'           => $floor,
                'mapping_version' => $mappingVersion->id,
            ]],
        ]);
    }

    private function findNpc(MappingVersion $mappingVersion): Npc
    {
        $enemy = Enemy::query()
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNotNull('npc_id')
            ->orderBy('id')
            ->firstOrFail();

        return Npc::query()->findOrFail($enemy->npc_id);
    }

    private function findSpell(GameVersion $gameVersion): Spell
    {
        return Spell::query()
            ->where('game_version_id', $gameVersion->id)
            ->where('hidden_on_map', false)
            ->whereNotIn('id', KnownSpell::combatLogBlockedSpellIds())
            ->orderBy('id')
            ->firstOrFail();
    }
}
