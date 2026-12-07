<?php

namespace Tests\Unit\App\Logic\WalkGraph;

use App\Logic\WalkGraph\WalkGrid;
use App\Logic\WalkGraph\WalkGridGraph;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('WalkGraph')]
final class WalkGridGraphTest extends PublicTestCase
{
    private const float CELL_SIZE = 3.0;

    #[Test]
    public function getDistancesFrom_givenWallBetweenTwoCells_returnsTheDistanceAroundTheWall(): void
    {
        // Arrange: a U-shaped corridor, (0,0) up to (0,4), across to (2,4) and down to (2,0); the wall is x = 1
        $graph = $this->createGraph([
            [[0, 0], [0, 1], [0, 2], [0, 3], [0, 4], [1, 4], [2, 4], [2, 3], [2, 2], [2, 1], [2, 0]],
        ]);
        $from = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $to   = $this->snapToNode($graph, 7.5, 1.5, 1.0);

        // Act
        $distances = $graph->getDistancesFrom($from, 1000.0);

        // Assert: 10 straight steps of one cell
        Assert::assertEqualsWithDelta(30.0, $distances[$to], 0.001);
    }

    #[Test]
    public function getDistancesFrom_givenDiagonalSteps_weighsThemByTheirLength(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 1], [2, 2]]]);
        $from  = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $to    = $this->snapToNode($graph, 7.5, 7.5, 1.0);

        // Act
        $distances = $graph->getDistancesFrom($from, 1000.0);

        // Assert
        Assert::assertEqualsWithDelta(2 * self::CELL_SIZE * M_SQRT2, $distances[$to], 0.001);
    }

    #[Test]
    public function getDistancesFrom_givenLongerPathReachedFirst_returnsTheShortestDistance(): void
    {
        // Arrange - (1,3) is first reached over two diagonals and a diagonal (12.7 yd), later over four straights (12 yd)
        $graph = $this->createGraph([
            [[0, 0], [1, 1], [2, 2], [1, 3]],
            [[0, 0], [0, 1], [0, 2], [0, 3], [1, 3]],
        ]);
        $from = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $to   = $this->snapToNode($graph, 4.5, 10.5, 1.0);

        // Act
        $distances = $graph->getDistancesFrom($from, 1000.0);

        // Assert
        Assert::assertEqualsWithDelta(12.0, $distances[$to], 0.001);
    }

    #[Test]
    public function getDistancesFrom_givenMaxDistance_omitsNodesFurtherAway(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0], [2, 0], [3, 0]]]);
        $from  = $this->snapToNode($graph, 1.5, 1.5, 1.0);

        // Act
        $distances = $graph->getDistancesFrom($from, 6.0);

        // Assert
        $reachedPositions = array_map(static fn(int $node) => $graph->getNodePosition($node), array_keys($distances));
        Assert::assertEqualsCanonicalizing([[1.5, 1.5], [4.5, 1.5], [7.5, 1.5]], $reachedPositions);
    }

    #[Test]
    public function getNodePath_givenWallBetweenTwoCells_returnsThePathAroundTheWall(): void
    {
        // Arrange: a U-shaped corridor, (0,0) up to (0,2), across to (2,2) and down to (2,0); the wall is x = 1
        $graph = $this->createGraph([
            [[0, 0], [0, 1], [0, 2], [1, 2], [2, 2], [2, 1], [2, 0]],
        ]);
        $from = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $to   = $this->snapToNode($graph, 7.5, 1.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 1000.0);
        $path          = $graph->getNodePath($shortestPaths['previous'], $from, $to);

        // Assert
        Assert::assertSame(
            [[1.5, 1.5], [1.5, 4.5], [1.5, 7.5], [4.5, 7.5], [7.5, 7.5], [7.5, 4.5], [7.5, 1.5]],
            $graph->getNodePositions($path),
        );
        Assert::assertEqualsWithDelta(18.0, $shortestPaths['distances'][$to], 0.001);
    }

    #[Test]
    public function getNodePath_givenShorterPathFoundLater_returnsTheShortestPath(): void
    {
        // Arrange - (1,3) is first reached over two diagonals and a diagonal (12.7 yd), later over four straights (12 yd)
        $graph = $this->createGraph([
            [[0, 0], [1, 1], [2, 2], [1, 3]],
            [[0, 0], [0, 1], [0, 2], [0, 3], [1, 3]],
        ]);
        $from = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $to   = $this->snapToNode($graph, 4.5, 10.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 1000.0);
        $path          = $graph->getNodePath($shortestPaths['previous'], $from, $to);

        // Assert
        Assert::assertSame(
            [[1.5, 1.5], [1.5, 4.5], [1.5, 7.5], [1.5, 10.5], [4.5, 10.5]],
            $graph->getNodePositions($path),
        );
    }

    #[Test]
    public function getShortestPathsFrom_givenTargetNodes_stopsOnceTheyAreSettled(): void
    {
        // Arrange
        $graph  = $this->createGraph([[[0, 0], [1, 0], [2, 0], [3, 0], [4, 0], [5, 0]]]);
        $from   = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $target = $this->snapToNode($graph, 7.5, 1.5, 1.0);
        $far    = $this->snapToNode($graph, 16.5, 1.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 100.0, [$target]);

        // Assert - the target's path is complete, the far end of the corridor was never reached
        Assert::assertEqualsWithDelta(6.0, $shortestPaths['distances'][$target], 0.001);
        Assert::assertCount(3, $graph->getNodePath($shortestPaths['previous'], $from, $target));
        Assert::assertArrayNotHasKey($far, $shortestPaths['distances']);
    }

    #[Test]
    public function getShortestPathsFrom_givenTerminalNode_reachesItButDoesNotWalkThroughIt(): void
    {
        // Arrange - a corridor with a terminal node halfway, and a terminal start node
        $graph    = $this->createGraph([[[0, 0], [1, 0], [2, 0], [3, 0], [4, 0]]]);
        $from     = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $terminal = $this->snapToNode($graph, 7.5, 1.5, 1.0);
        $beyond   = $this->snapToNode($graph, 10.5, 1.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 100.0, [], [$from => true, $terminal => true]);

        // Assert
        Assert::assertEqualsWithDelta(6.0, $shortestPaths['distances'][$terminal], 0.001);
        Assert::assertArrayNotHasKey($beyond, $shortestPaths['distances']);
    }

    #[Test]
    public function getNodesWithinRadius_givenPosition_returnsTheNodesOfEveryComponentWithinTheRadius(): void
    {
        // Arrange - a corridor along y = 1.5, a fragment at (1.5, 7.5) and one at (7.5, 4.5): 6.7 yd away, in the cell square
        $graph = $this->createGraph([
            [[0, 0], [1, 0], [2, 0], [3, 0], [4, 0], [5, 0]],
            [[0, 2], [0, 3]],
            [[2, 1], [3, 1]],
        ]);

        // Act
        $nodes = $graph->getNodesWithinRadius(1.5, 1.5, 6.0);

        // Assert
        $positions = $graph->getNodePositions($nodes);
        sort($positions);
        Assert::assertSame([[1.5, 1.5], [1.5, 7.5], [4.5, 1.5], [7.5, 1.5]], $positions);
    }

    #[Test]
    public function getNodePath_givenNodeBeyondTheMaxDistance_returnsEmptyPath(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0], [2, 0], [3, 0]]]);
        $from  = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        $near  = $this->snapToNode($graph, 7.5, 1.5, 1.0);
        $far   = $this->snapToNode($graph, 10.5, 1.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 6.0);

        // Assert - the node within the maximum is the positive control
        Assert::assertSame([], $graph->getNodePath($shortestPaths['previous'], $from, $far));
        Assert::assertCount(3, $graph->getNodePath($shortestPaths['previous'], $from, $near));
    }

    #[Test]
    public function getNodePath_givenNodeInAnotherComponent_returnsEmptyPath(): void
    {
        // Arrange
        $graph = $this->createGraph([
            [[0, 0], [1, 0], [2, 0]],
            [[10, 10], [11, 10]],
        ]);
        $from = $this->snapToNode($graph, 1.5, 1.5, 1.0);
        // snap() never lands on the fragment, so take its node directly
        $fragmentNode = $this->findNodeAt($graph, 31.5, 31.5);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 1000.0);

        // Assert
        Assert::assertSame([], $graph->getNodePath($shortestPaths['previous'], $from, $fragmentNode));
    }

    #[Test]
    public function getNodePath_givenTheStartNode_returnsOnlyTheStartNode(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0]]]);
        $from  = $this->snapToNode($graph, 1.5, 1.5, 1.0);

        // Act
        $shortestPaths = $graph->getShortestPathsFrom($from, 1000.0);

        // Assert
        Assert::assertSame([$from], $graph->getNodePath($shortestPaths['previous'], $from, $from));
    }

    #[Test]
    public function snap_givenFragmentNearerThanTheLargestComponent_snapsToTheLargestComponent(): void
    {
        // Arrange: a long corridor along y = 0 and a two-cell fragment at y = 2
        $graph = $this->createGraph([
            [[0, 0], [1, 0], [2, 0], [3, 0], [4, 0]],
            [[2, 2], [3, 2]],
        ]);

        // Act: (7.5, 7.5) is the centre of fragment cell (2, 2)
        $node = $graph->snap(7.5, 7.5, 10.0);

        // Assert
        Assert::assertNotNull($node);
        Assert::assertSame([7.5, 1.5], $graph->getNodePosition($node));
    }

    #[Test]
    public function snap_givenNoNodeWithinTheRadius_returnsNull(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0]]]);

        // Act - the nearest cell centre is 16.4 yd away, inside the searched square but outside the radius
        $node = $graph->snap(14.5, 14.5, 15.0);

        // Assert
        Assert::assertNull($node);
    }

    #[Test]
    public function snapWithDistance_givenPositionOffTheCellCentre_returnsTheNodeAndTheDistanceToIt(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0]]]);

        // Act - (4.5, 5.5) is 4 yd above the centre of cell (1, 0)
        $snapped = $graph->snapWithDistance(4.5, 5.5, 15.0);

        // Assert
        Assert::assertNotNull($snapped);
        Assert::assertSame([4.5, 1.5], $graph->getNodePosition($snapped['node']));
        Assert::assertEqualsWithDelta(4.0, $snapped['snapDistance'], 0.0001);
    }

    #[Test]
    public function snapWithDistance_givenNoNodeWithinTheRadius_returnsNull(): void
    {
        // Arrange
        $graph = $this->createGraph([[[0, 0], [1, 0]]]);

        // Act
        $snapped = $graph->snapWithDistance(14.5, 14.5, 15.0);

        // Assert
        Assert::assertNull($snapped);
    }

    #[Test]
    public function getWalkDistance_givenSnapOffsets_walksThemOnTopOfTheGraphDistance(): void
    {
        // Arrange & Act
        $walkDistance = WalkGridGraph::getWalkDistance(10.0, 2.0, 30.0, 3.0);

        // Assert
        Assert::assertSame(35.0, $walkDistance);
    }

    #[Test]
    public function getWalkDistance_givenWalkShorterThanTheStraightLine_returnsTheStraightLine(): void
    {
        // Arrange & Act
        $walkDistance = WalkGridGraph::getWalkDistance(40.0, 2.0, 30.0, 3.0);

        // Assert
        Assert::assertSame(40.0, $walkDistance);
    }

    #[Test]
    public function construct_givenEdges_countsNodesEdgesAndTheLargestComponent(): void
    {
        // Arrange & Act
        $graph = $this->createGraph([
            [[0, 0], [1, 0], [2, 0], [3, 0]],
            [[10, 10], [11, 10]],
        ]);

        // Assert
        Assert::assertSame(6, $graph->getNodeCount());
        Assert::assertSame(4, $graph->getEdgeCount());
        Assert::assertSame(4, $graph->getLargestComponentNodeCount());
    }

    private function snapToNode(WalkGridGraph $graph, float $x, float $y, float $radius): int
    {
        $node = $graph->snap($x, $y, $radius);
        Assert::assertNotNull($node);

        return $node;
    }

    private function findNodeAt(WalkGridGraph $graph, float $x, float $y): int
    {
        for ($node = 0; $node < $graph->getNodeCount(); $node++) {
            if ($graph->getNodePosition($node) === [$x, $y]) {
                return $node;
            }
        }

        Assert::fail(sprintf('No node at %s, %s', $x, $y));
    }

    /**
     * @param array<int, array<int, array{int, int}>> $paths walked paths of neighbouring cells
     */
    private function createGraph(array $paths): WalkGridGraph
    {
        $edgeCounts = [];
        foreach ($paths as $path) {
            for ($i = 1; $i < count($path); $i++) {
                $edgeKey = WalkGrid::edgeKey($path[$i - 1][0], $path[$i - 1][1], $path[$i][0], $path[$i][1]);
                Assert::assertNotNull($edgeKey);
                $edgeCounts[$edgeKey] = 1;
            }
        }

        return new WalkGridGraph(self::CELL_SIZE, $edgeCounts);
    }
}
