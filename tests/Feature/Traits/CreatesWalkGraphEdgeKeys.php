<?php

namespace Tests\Feature\Traits;

use App\Logic\WalkGraph\WalkGrid;

trait CreatesWalkGraphEdgeKeys
{
    /**
     * The edge key between two 8-connected neighbouring cells, failing the test when they are not neighbours.
     */
    private function edgeKey(int $cellX, int $cellY, int $otherCellX, int $otherCellY): int
    {
        $edgeKey = WalkGrid::edgeKey($cellX, $cellY, $otherCellX, $otherCellY);
        $this->assertNotNull($edgeKey);

        return $edgeKey;
    }
}
