<?php

namespace Tests\Unit\App\Logic\DungeonRoute\WalkedRoute;

use App\Logic\DungeonRoute\WalkedRoute\PullGroup;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlan;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlanner;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlannerException;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRoutePlanOptions;
use App\Logic\DungeonRoute\WalkedRoute\WalkedRouteStyle;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tests\TestCase;
use Tests\Unit\App\Logic\DungeonRoute\WalkedRoute\Fakes\FakeRoutePlanningWorld;

#[Group('DungeonRoute')]
#[Group('WalkedRoutePlanner')]
final class WalkedRoutePlannerTest extends TestCase
{
    private const int FLOOR = 1;

    private const int OTHER_FLOOR = 2;

    #[Test]
    public function plan_givenBossesAndANearerFinalBoss_returnsBossesNearestFirstAndTheFinalBossLast(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $finalBoss = $world->addGroup(self::FLOOR, 60, 60, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $farBoss   = $world->addGroup(self::FLOOR, 300, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $nearBoss  = $world->addGroup(self::FLOOR, 150, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);

        // Act
        $plan = $this->plan($world, targetForces: 0);

        // Assert
        $this->assertSame(
            [$nearBoss->getEnemyIds(), $farBoss->getEnemyIds(), $finalBoss->getEnemyIds()],
            $plan->pulls,
            'Bosses are visited nearest first, the final boss last even though it stands nearest to the start',
        );
    }

    #[Test]
    public function plan_givenABossOnAnotherFloorNearerThanTheNextOneOnThisFloor_returnsTheBossesOfThisFloorFirst(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $firstBoss = $world->addGroup(self::FLOOR, 100, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $world->addFloorSwitch(self::FLOOR, 150, 0, self::OTHER_FLOOR, 150, 0);
        $sameFloorBoss  = $world->addGroup(self::FLOOR, 300, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $otherFloorBoss = $world->addGroup(self::OTHER_FLOOR, 200, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $finalBoss      = $world->addGroup(self::OTHER_FLOOR, 300, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);

        // Act
        $plan = $this->plan($world, targetForces: 0);

        // Assert
        $this->assertSame(
            [$firstBoss->getEnemyIds(), $sameFloorBoss->getEnemyIds(), $otherFloorBoss->getEnemyIds(), $finalBoss->getEnemyIds()],
            $plan->pulls,
            'The other floor\'s boss is a shorter walk away, but going there and back costs two floor switches',
        );
        $this->assertSame(1, $plan->statistics->floorSwitches);
    }

    #[Test]
    public function plan_givenANearBossBehindAOneWayFloorSwitch_returnsThatBossFirst(): void
    {
        // Arrange
        $world     = $this->makeOneWayFloors();
        $nearBoss  = $world->addGroup(self::OTHER_FLOOR, 100, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $farBoss   = $world->addGroup(self::FLOOR, 300, 0, enemyCount: 1, forcesPerEnemy: 0, boss: true);
        $finalBoss = $world->addGroup(self::FLOOR, 600, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);

        // Act
        $plan = $this->plan($world, targetForces: 0);

        // Assert
        $this->assertSame(
            [$nearBoss->getEnemyIds(), $farBoss->getEnemyIds(), $finalBoss->getEnemyIds()],
            $plan->pulls,
            'The boss behind the one-way switch is 100 yd away; only the walk back from it is long',
        );
    }

    #[Test]
    public function plan_givenNothingReachableAndANearPackBehindAOneWayFloorSwitch_returnsThatPackPulledFirst(): void
    {
        // Arrange
        $world    = $this->makeOneWayFloors();
        $nearPack = $world->addGroup(self::OTHER_FLOOR, 100, 0);
        $world->addGroup(self::FLOOR, 300, 0);
        $world->addGroup(self::FLOOR, 600, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $world->nothingReachable = true;

        // Act
        $plan = $this->plan($world, targetForces: 6);

        // Assert
        $this->assertSame($nearPack->getEnemyIds(), $plan->pulls[0], 'With nothing in reach, the pack the shortest walk away is pulled first');
    }

    #[Test]
    public function plan_givenAPackStandingBetweenTheStartAndTheFinalBoss_returnsThatPackPulledFirst(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $blocker   = $world->addGroup(self::FLOOR, 100, 0, forcesPerEnemy: 0);
        $finalBoss = $world->addGroup(self::FLOOR, 200, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);

        // Act
        $plan = $this->plan($world, targetForces: 0);

        // Assert
        $this->assertSame([$blocker->getEnemyIds(), $finalBoss->getEnemyIds()], $plan->pulls);
        $this->assertSame(0, $plan->statistics->aggroViolations);
    }

    #[Test]
    public function plan_givenPacksInAlcovesAlongTheWay_returnsTheTargetForcesBeforeTheFinalBossWithoutOvershootingByMoreThanAPack(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        for ($x = 50; $x <= 350; $x += 60) {
            $world->addGroup(self::FLOOR, $x, 80, forcesPerEnemy: 2);
        }

        $finalBoss  = $world->addGroup(self::FLOOR, 400, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $packForces = 6;

        // Act
        $plan = $this->plan($world, targetForces: 20, keyLevel: 2, style: WalkedRouteStyle::Aggressive);

        // Assert
        foreach ($plan->pulls as $index => $pull) {
            $this->assertNotEmpty($pull, sprintf('Pull %d is empty', $index + 1));
        }

        $pulledEnemyIds = array_merge(...$plan->pulls);
        $this->assertSame(array_values(array_unique($pulledEnemyIds)), $pulledEnemyIds, 'No enemy is pulled twice');
        $this->assertSame($finalBoss->getEnemyIds(), $plan->pulls[count($plan->pulls) - 1], 'The final boss is the last pull');
        $this->assertGreaterThanOrEqual(20, $plan->forces, 'The target is reached before the final boss, which gives none');
        $this->assertLessThanOrEqual(20 + $packForces, $plan->forces);
    }

    #[Test]
    public function plan_givenASideRoomFarOffTheWayAndEnoughForcesAlongIt_returnsRoutesThatNeverEnterTheSideRoom(): void
    {
        // Arrange
        [$world, $sideRoom] = $this->makeCorridorWithSideRoom();

        foreach (range(1, 20) as $seed) {
            // Act
            $plan = $this->plan($world, targetForces: 20, seed: $seed, style: WalkedRouteStyle::Standard);

            // Assert
            $this->assertNotContains($sideRoom->enemies[0]->id, array_merge(...$plan->pulls), sprintf('Seed %d entered the side room', $seed));
        }
    }

    #[Test]
    public function plan_givenASideRoomAndATargetTheWayCannotReach_returnsRoutesThatEnterTheSideRoom(): void
    {
        // Arrange
        [$world, $sideRoom] = $this->makeCorridorWithSideRoom();

        foreach (range(1, 5) as $seed) {
            // Act
            $plan = $this->plan($world, targetForces: 34, seed: $seed, style: WalkedRouteStyle::Standard);

            // Assert
            $this->assertContains($sideRoom->enemies[0]->id, array_merge(...$plan->pulls), sprintf('Seed %d skipped the side room', $seed));
        }
    }

    #[Test]
    public function plan_givenAHigherKeyLevel_returnsSmallerPulls(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        for ($x = 50; $x <= 325; $x += 25) {
            $world->addGroup(self::FLOOR, $x, 30);
        }

        $world->addGroup(self::FLOOR, 400, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);

        // Act
        $lowKeyPlan  = $this->plan($world, targetForces: 36, keyLevel: 2, style: WalkedRouteStyle::Standard);
        $highKeyPlan = $this->plan($world, targetForces: 36, keyLevel: 20, style: WalkedRouteStyle::Standard);

        // Assert
        $this->assertGreaterThan(
            $this->getLargestTrashPull($highKeyPlan),
            $this->getLargestTrashPull($lowKeyPlan),
            'A +2 pulls more packs at once than a +20',
        );
        $this->assertLessThanOrEqual(6, $this->getLargestTrashPull($highKeyPlan), 'A +20 pulls at most two packs of three at once');
    }

    #[Test]
    public function plan_givenACalmRouteAtAHighKeyLevel_returnsAPackPulledTogetherWithASmallerOneNextToIt(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        foreach ([50, 150, 250] as $x) {
            $world->addGroup(self::FLOOR, $x, 60);
            $world->addGroup(self::FLOOR, $x + 25, 60, enemyCount: 2);
        }

        $world->addGroup(self::FLOOR, 400, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        // Far off the way and worth nothing, they only make the pack of three the median pack
        foreach ([0, 100, 200, 300] as $x) {
            $world->addGroup(self::FLOOR, $x, 600, forcesPerEnemy: 0);
        }

        // Act
        $largestPulls = [];
        foreach (range(1, 10) as $seed) {
            $largestPulls[] = $this->getLargestTrashPull($this->plan($world, targetForces: 15, seed: $seed, keyLevel: 20, style: WalkedRouteStyle::Calm));
        }

        // Assert
        $this->assertContains(5, $largestPulls, 'A pack of three and its neighbour of two fit in a calm +20 pull now and then');
    }

    #[Test]
    public function plan_givenTheSameSeedTwice_returnsTheSameRoute(): void
    {
        // Arrange
        [$world] = $this->makeCorridorWithSideRoom();

        // Act
        $plan      = $this->plan($world, targetForces: 25, seed: 42);
        $planAgain = $this->plan($world, targetForces: 25, seed: 42);

        // Assert
        $this->assertSame($plan->pulls, $planAgain->pulls);
        $this->assertSame($plan->style, $planAgain->style);
    }

    #[Test]
    public function plan_givenDifferentSeeds_returnsDifferentRoutes(): void
    {
        // Arrange
        [$world] = $this->makeCorridorWithSideRoom();

        // Act
        $routes = [];
        foreach (range(1, 10) as $seed) {
            $routes[] = json_encode($this->plan($world, targetForces: 25, seed: $seed)->pulls, JSON_THROW_ON_ERROR);
        }

        // Assert
        $this->assertGreaterThanOrEqual(3, count(array_unique($routes)), 'Ten seeds plan at least three different routes');
    }

    #[Test]
    public function plan_givenAFinalBossOnAnotherFloor_returnsPullsOnTheFirstFloorThenOneSwitchThenTheOtherFloor(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $world->addGroup(self::FLOOR, 100, 40, forcesPerEnemy: 2);
        $world->addGroup(self::FLOOR, 200, 40, forcesPerEnemy: 2);
        $world->addFloorSwitch(self::FLOOR, 300, 0, self::OTHER_FLOOR, 0, 0);
        $world->addGroup(self::OTHER_FLOOR, 100, 40, forcesPerEnemy: 2);
        $world->addGroup(self::OTHER_FLOOR, 200, 40, forcesPerEnemy: 2);
        $finalBoss = $world->addGroup(self::OTHER_FLOOR, 300, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $groups    = $world->getGroups();

        // Act
        $plan = $this->plan($world, targetForces: 24, keyLevel: 20, style: WalkedRouteStyle::Calm);

        // Assert
        $floorIds = array_map(
            static fn(array $pull) => self::findGroup($groups, $pull[0])->position->floorId,
            $plan->pulls,
        );
        $this->assertSame([self::FLOOR, self::FLOOR, self::OTHER_FLOOR, self::OTHER_FLOOR, self::OTHER_FLOOR], $floorIds);
        $this->assertSame($finalBoss->getEnemyIds(), $plan->pulls[4]);
        $this->assertSame(1, $plan->statistics->floorSwitches);
        $this->assertSame(0, $plan->statistics->aggroViolations);
    }

    #[Test]
    public function plan_givenAPackWhoseCentreStandsInTheAggroRadiusOfTwoOthers_returnsARouteThatWalksOnFromWhereItCame(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $first = $world->addGroup(self::FLOOR, 100, 0, forcesPerEnemy: 2);
        $world->addGroup(self::FLOOR, 115, 10, forcesPerEnemy: 2);
        $world->addGroup(self::FLOOR, 115, -10, forcesPerEnemy: 2);
        $world->addGroup(self::FLOOR, 200, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);

        // Act
        $plan = $this->plan($world, targetForces: 18, keyLevel: 20, style: WalkedRouteStyle::Calm);

        // Assert
        $this->assertCount(4, $plan->pulls);
        $this->assertSame($first->getEnemyIds(), $plan->pulls[0], 'Only the first pack can be walked to from the start');
        $this->assertSame(0, $plan->statistics->aggroViolations, 'Standing on the first pack, both others are in the way; from the start, one of them is not');
    }

    #[Test]
    public function plan_givenNothingReachable_returnsEveryPullCountedAsAnAggroViolation(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $world->addGroup(self::FLOOR, 100, 40);
        $world->addGroup(self::FLOOR, 200, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $world->nothingReachable = true;

        // Act
        $plan = $this->plan($world, targetForces: 3);

        // Assert
        $this->assertCount(2, $plan->pulls);
        $this->assertSame(2, $plan->statistics->aggroViolations);
    }

    #[Test]
    public function plan_givenAFloorSwitchThatNeverLeavesTheFloor_throwsInsteadOfWalkingForever(): void
    {
        // Arrange
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $world->addFloorSwitch(self::FLOOR, 100, 0, self::OTHER_FLOOR, 0, 0);
        $world->addGroup(self::OTHER_FLOOR, 100, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        // Mends itself long after any sane walk would have given up, so a walk without a limit still ends
        $world->floorSwitchesBrokenForWalks = 2000;
        $exception                          = null;

        // Act
        try {
            $this->plan($world, targetForces: 0);
        } catch (WalkedRoutePlannerException $caught) {
            $exception = $caught;
        }

        // Assert
        $this->assertNotNull($exception, 'A walk that keeps switching floors without getting anywhere must give up');
        $this->assertStringStartsWith('The route walk did not reach the final boss within', $exception->getMessage());
    }

    /**
     * A start at the origin of the first floor, a one-way switch 50 yd from it down to the other floor, and a one-way
     * switch 500 yd along the other floor back up: going down is short, coming back is long.
     */
    private function makeOneWayFloors(): FakeRoutePlanningWorld
    {
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        $world->addFloorSwitch(self::FLOOR, 50, 0, self::OTHER_FLOOR, 50, 0, oneWay: true);
        $world->addFloorSwitch(self::OTHER_FLOOR, 500, 0, self::FLOOR, 500, 0, oneWay: true);

        return $world;
    }

    /**
     * A corridor from the start to the final boss with five packs of 6 forces in alcoves along it, and a side room far
     * off it with another pack of 6 forces.
     *
     * @return array{FakeRoutePlanningWorld, PullGroup} the world, and the pack in the side room
     */
    private function makeCorridorWithSideRoom(): array
    {
        $world = new FakeRoutePlanningWorld();
        $world->addStart(self::FLOOR, 0, 0);
        for ($x = 50; $x <= 350; $x += 75) {
            $world->addGroup(self::FLOOR, $x, 30, forcesPerEnemy: 2);
        }

        $world->addGroup(self::FLOOR, 400, 0, enemyCount: 1, forcesPerEnemy: 0, finalBoss: true);
        $sideRoom = $world->addGroup(self::FLOOR, 200, 500, forcesPerEnemy: 2);

        return [$world, $sideRoom];
    }

    private function plan(
        FakeRoutePlanningWorld $world,
        int                    $targetForces,
        int                    $seed = 1,
        int                    $keyLevel = 10,
        ?WalkedRouteStyle      $style = null,
    ): WalkedRoutePlan {
        return new WalkedRoutePlanner($world)->plan(new WalkedRoutePlanOptions(
            $keyLevel,
            $targetForces,
            new Randomizer(new Xoshiro256StarStar($seed)),
            $style,
        ));
    }

    private function getLargestTrashPull(WalkedRoutePlan $plan): int
    {
        return max([0, ...array_map('count', array_slice($plan->pulls, 0, -1))]);
    }

    /**
     * @param array<int, PullGroup> $groups
     */
    private static function findGroup(array $groups, int $enemyId): PullGroup
    {
        foreach ($groups as $group) {
            if (in_array($enemyId, $group->getEnemyIds(), true)) {
                return $group;
            }
        }

        self::fail(sprintf('No group holds enemy %d', $enemyId));
    }
}
