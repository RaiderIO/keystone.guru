<?php

namespace Tests\Unit\App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Database\DungeonRoute\Dtos\KillZoneEnemyForces;
use App\Service\DungeonRoute\DungeonRouteEnemyForcesPageResolver;
use App\Service\DungeonRoute\DungeonRouteKillZoneServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
#[Group('DungeonRouteEnemyForcesPageResolver')]
final class DungeonRouteEnemyForcesPageResolverTest extends PublicTestCase
{
    #[Test]
    public function forRoute_givenSeveralRoutesOfThePage_returnsEachRoutesForcesFromOneLookup(): void
    {
        // Arrange
        $firstRoute  = new DungeonRoute()->forceFill(['id' => 1]);
        $secondRoute = new DungeonRoute()->forceFill(['id' => 2]);
        $pageRoutes  = collect([$firstRoute, $secondRoute]);

        $firstForces  = collect([new KillZoneEnemyForces(10, false)]);
        $secondForces = collect([new KillZoneEnemyForces(20, true)]);

        $killZoneService = $this->createMockPublic(DungeonRouteKillZoneServiceInterface::class);
        $killZoneService->expects($this->once())
            ->method('getEnemyForcesPerKillZoneForRoutes')
            ->with($pageRoutes)
            ->willReturn(collect([1 => $firstForces, 2 => $secondForces]));

        $resolver = new DungeonRouteEnemyForcesPageResolver($killZoneService, $pageRoutes);

        // Act
        $firstResult  = $resolver->forRoute($firstRoute);
        $secondResult = $resolver->forRoute($secondRoute);

        // Assert
        $this->assertSame($firstForces, $firstResult);
        $this->assertSame($secondForces, $secondResult);
    }

    #[Test]
    public function forRoute_givenRouteWithoutKillZones_returnsEmptyCollection(): void
    {
        // Arrange
        $routeWithKillZones    = new DungeonRoute()->forceFill(['id' => 1]);
        $routeWithoutKillZones = new DungeonRoute()->forceFill(['id' => 2]);

        $killZoneService = $this->createStubPublic(DungeonRouteKillZoneServiceInterface::class);
        $killZoneService->method('getEnemyForcesPerKillZoneForRoutes')
            ->willReturn(collect([1 => collect([new KillZoneEnemyForces(10, false)])]));

        $resolver = new DungeonRouteEnemyForcesPageResolver($killZoneService, collect([$routeWithKillZones, $routeWithoutKillZones]));

        // Act
        $result = $resolver->forRoute($routeWithoutKillZones);

        // Assert
        $this->assertCount(0, $result);
        $this->assertCount(1, $resolver->forRoute($routeWithKillZones));
    }
}
