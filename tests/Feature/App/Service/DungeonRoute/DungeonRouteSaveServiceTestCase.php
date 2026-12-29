<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\CharacterClassRepositoryInterface;
use App\Repositories\Interfaces\CharacterClassSpecializationRepositoryInterface;
use App\Repositories\Interfaces\CharacterRaceRepositoryInterface;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAttributeRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerClassRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerRaceRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerSpecializationRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Repositories\Interfaces\RouteAttributeRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteSaveService;
use App\Service\DungeonRoute\Logging\DungeonRouteSaveServiceLoggingInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

abstract class DungeonRouteSaveServiceTestCase extends PublicTestCase
{
    use ProvidesDungeon;

    protected function buildService(
        ?SeasonServiceInterface                  $seasonService = null,
        ?ThumbnailServiceInterface               $thumbnailService = null,
        ?DungeonRouteSaveServiceLoggingInterface $log = null,
        ?DungeonStartRepositoryInterface         $dungeonStartRepository = null,
    ): DungeonRouteSaveService {
        return new DungeonRouteSaveService(
            $seasonService ?? $this->createStubPublic(SeasonServiceInterface::class),
            $thumbnailService ?? $this->createStubPublic(ThumbnailServiceInterface::class),
            $log ?? $this->createStubPublic(DungeonRouteSaveServiceLoggingInterface::class),
            $dungeonStartRepository ?? app(DungeonStartRepositoryInterface::class),
            app(DungeonRouteRepositoryInterface::class),
            app(DungeonRepositoryInterface::class),
            app(TeamRepositoryInterface::class),
            app(RouteAttributeRepositoryInterface::class),
            app(CharacterClassRepositoryInterface::class),
            app(CharacterClassSpecializationRepositoryInterface::class),
            app(CharacterRaceRepositoryInterface::class),
            app(DungeonRouteAffixGroupRepositoryInterface::class),
            app(DungeonRouteAttributeRepositoryInterface::class),
            app(DungeonRoutePlayerClassRepositoryInterface::class),
            app(DungeonRoutePlayerSpecializationRepositoryInterface::class),
            app(DungeonRoutePlayerRaceRepositoryInterface::class),
        );
    }

    /**
     * A thumbnail service that accepts (and reports success for) thumbnail refresh queueing,
     * for tests that don't care about the thumbnail interaction itself.
     *
     * @return Stub&ThumbnailServiceInterface
     */
    protected function thumbnailServiceAllowingRefresh(): Stub
    {
        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('queueThumbnailRefresh')->willReturn(true);

        return $thumbnailService;
    }

    protected function getNonSpeedrunDungeon(): Dungeon
    {
        return $this->getDungeonWithNonFacadeFloor(fn(Builder $query) => $query->where('speedrun_enabled', false));
    }

    protected function getRetailDungeon(): Dungeon
    {
        return $this->getDungeonWithNonFacadeFloor(fn(Builder $query) => $query->whereNotNull('challenge_mode_id')->has('seasonDungeons'));
    }

    protected function cleanupRoute(DungeonRoute $route): void
    {
        $route->delete();
    }

    /**
     * Creates a newer, isolated mapping version for the dungeon so its seeded mapping version becomes
     * "non-current" (getCurrentMappingVersion(null, null) resolves to the newer one).
     */
    protected function createNewerMappingVersion(Dungeon $dungeon, MappingVersion $existing): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'                 => $existing->game_version_id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $existing->version + 1000,
            'enemy_forces_required'           => $existing->enemy_forces_required,
            'enemy_forces_required_teeming'   => $existing->enemy_forces_required_teeming,
            'enemy_forces_shrouded'           => $existing->enemy_forces_shrouded,
            'enemy_forces_shrouded_zul_gamux' => $existing->enemy_forces_shrouded_zul_gamux,
            'timer_max_seconds'               => $existing->timer_max_seconds,
            'facade_enabled'                  => false,
        ]);
    }

    protected function createDungeonStart(int $mappingVersionId, int $floorId, ?string $comment = 'mapping.start.east'): DungeonStart
    {
        return DungeonStart::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'lat'                => -100.0,
            'lng'                => 100.0,
            'comment'            => $comment,
        ]);
    }
}
