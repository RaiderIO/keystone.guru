<?php

namespace Tests\Unit\App\Logic\Structs;

use App\Logic\Structs\MapBounds;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MapBounds')]
final class MapBoundsTest extends PublicTestCase
{
    #[Test]
    public function construct_givenNoArguments_returnsZeroBounds(): void
    {
        // Act
        $mapBounds = new MapBounds();

        // Assert
        $this->assertSame(0.0, $mapBounds->getMinIngameX());
        $this->assertSame(0.0, $mapBounds->getMinIngameY());
        $this->assertSame(0.0, $mapBounds->getMaxIngameX());
        $this->assertSame(0.0, $mapBounds->getMaxIngameY());
    }

    #[Test]
    public function getters_givenDistinctBounds_returnEachBound(): void
    {
        // Arrange
        $mapBounds = new MapBounds(-2500.5, -1200.25, 300.75, 800.0);

        // Act
        $result = [
            $mapBounds->getMinIngameX(),
            $mapBounds->getMinIngameY(),
            $mapBounds->getMaxIngameX(),
            $mapBounds->getMaxIngameY(),
        ];

        // Assert
        $this->assertSame([-2500.5, -1200.25, 300.75, 800.0], $result);
    }

    #[Test]
    public function toArray_givenDistinctBounds_returnsEachBoundUnderItsKey(): void
    {
        // Arrange
        $mapBounds = new MapBounds(-2500.5, -1200.25, 300.75, 800.0);

        // Act
        $result = $mapBounds->toArray();

        // Assert
        $this->assertSame([
            'minIngameX' => -2500.5,
            'minIngameY' => -1200.25,
            'maxIngameX' => 300.75,
            'maxIngameY' => 800.0,
        ], $result);
    }
}
