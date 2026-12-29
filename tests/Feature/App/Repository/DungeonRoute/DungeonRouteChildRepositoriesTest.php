<?php

namespace Tests\Feature\App\Repository\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAttributeRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerClassRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerRaceRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRoutePlayerSpecializationRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteChildRepositoriesTest extends PublicTestCase
{
    /**
     * @param class-string        $repositoryInterface
     * @param class-string<Model> $model
     */
    #[Test]
    #[DataProvider('deleteByDungeonRouteId_givenTwoRoutes_provider')]
    public function deleteByDungeonRouteId_givenTwoRoutesWithRows_deletesOnlyTheRowsOfTheGivenRoute(
        string $repositoryInterface,
        string $model,
        string $foreignKey,
    ): void {
        // Arrange
        $dungeonRoute = null;
        $otherRoute   = null;

        try {
            $dungeonRoute = DungeonRoute::factory()->create();
            $otherRoute   = DungeonRoute::factory()->create();
            $model::query()->insert([
                ['dungeon_route_id' => $dungeonRoute->id, $foreignKey => 1],
                ['dungeon_route_id' => $dungeonRoute->id, $foreignKey => 2],
                ['dungeon_route_id' => $otherRoute->id, $foreignKey => 1],
            ]);

            // Act
            $deletedCount = app($repositoryInterface)->deleteByDungeonRouteId($dungeonRoute->id);

            // Assert
            $this->assertSame(2, $deletedCount);
            $this->assertSame(0, $model::query()->where('dungeon_route_id', $dungeonRoute->id)->count());
            $this->assertSame(1, $model::query()->where('dungeon_route_id', $otherRoute->id)->count());
        } finally {
            $model::query()->whereIn('dungeon_route_id', array_filter([$dungeonRoute?->id, $otherRoute?->id]))->delete();
            $dungeonRoute?->delete();
            $otherRoute?->delete();
        }
    }

    /**
     * @return array<string, array{class-string, class-string<Model>, string}>
     */
    public static function deleteByDungeonRouteId_givenTwoRoutes_provider(): array
    {
        return [
            'affix groups'    => [DungeonRouteAffixGroupRepositoryInterface::class, DungeonRouteAffixGroup::class, 'affix_group_id'],
            'attributes'      => [DungeonRouteAttributeRepositoryInterface::class, DungeonRouteAttribute::class, 'route_attribute_id'],
            'classes'         => [DungeonRoutePlayerClassRepositoryInterface::class, DungeonRoutePlayerClass::class, 'character_class_id'],
            'races'           => [DungeonRoutePlayerRaceRepositoryInterface::class, DungeonRoutePlayerRace::class, 'character_race_id'],
            'specializations' => [DungeonRoutePlayerSpecializationRepositoryInterface::class, DungeonRoutePlayerSpecialization::class, 'character_class_specialization_id'],
        ];
    }
}
