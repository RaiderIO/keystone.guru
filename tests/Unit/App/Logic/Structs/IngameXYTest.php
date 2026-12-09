<?php

namespace Tests\Unit\App\Logic\Structs;

use App\Logic\Structs\IngameXY;
use App\Models\Floor\Floor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('IngameXY')]
final class IngameXYTest extends PublicTestCase
{
    /**
     * @param array<string, float> $ingameXY
     */
    #[Test]
    #[DataProvider('fromArray_givenXYArray_returnsIngameXY_DataProvider')]
    public function fromArray_givenXYArray_returnsIngameXY(array $ingameXY, float $expectedX, float $expectedY): void
    {
        // Arrange
        $floor = new Floor()->forceFill(['id' => 7]);

        // Act
        $result = IngameXY::fromArray($ingameXY, $floor);

        // Assert
        $this->assertSame($expectedX, $result->getX());
        $this->assertSame($expectedY, $result->getY());
        $this->assertSame($floor, $result->getFloor());
    }

    /**
     * @return array<string, array{array<string, float>, float, float}>
     */
    public static function fromArray_givenXYArray_returnsIngameXY_DataProvider(): array
    {
        return [
            'positive'   => [['x' => 1234.5, 'y' => 678.25], 1234.5, 678.25],
            'negative'   => [['x' => -2512.75, 'y' => -105.5], -2512.75, -105.5],
            'origin'     => [['x' => 0.0, 'y' => 0.0], 0.0, 0.0],
            'extra keys' => [['y' => 2.0, 'x' => 1.0, 'floor_id' => 3.0], 1.0, 2.0],
        ];
    }

    #[Test]
    public function fromArray_givenNullFloor_returnsIngameXYWithoutFloor(): void
    {
        // Act
        $result = IngameXY::fromArray(['x' => 1.0, 'y' => 2.0], null);

        // Assert
        $this->assertNull($result->getFloor());
        $this->assertSame(['x' => 1.0, 'y' => 2.0], $result->toArray());
    }

    #[Test]
    public function fromArray_givenMissingY_throwsError(): void
    {
        // Assert
        $this->expectException(\ErrorException::class);
        $this->expectExceptionMessage('Undefined array key "y"');

        // Act
        $result = IngameXY::fromArray(['x' => 1.0], null);
    }

    #[Test]
    public function toArray_givenUnroundedCoordinates_returnsThemUnrounded(): void
    {
        // Arrange
        $ingameXY = new IngameXY(1.23456789, -9.87654321, new Floor()->forceFill(['id' => 7]));

        // Act
        $result = $ingameXY->toArray();

        // Assert
        $this->assertSame(['x' => 1.23456789, 'y' => -9.87654321], $result);
    }

    #[Test]
    public function toArray_givenDefaults_returnsOrigin(): void
    {
        // Act
        $result = new IngameXY()->toArray();

        // Assert
        $this->assertSame(['x' => 0.0, 'y' => 0.0], $result);
    }

    #[Test]
    public function setX_givenValue_returnsSameInstanceWithOnlyXChanged(): void
    {
        // Arrange
        $ingameXY = new IngameXY(1.0, 2.0);

        // Act
        $result = $ingameXY->setX(-50.5);

        // Assert
        $this->assertSame($ingameXY, $result);
        $this->assertSame(-50.5, $ingameXY->getX());
        $this->assertSame(2.0, $ingameXY->getY());
    }

    #[Test]
    public function setY_givenValue_returnsSameInstanceWithOnlyYChanged(): void
    {
        // Arrange
        $ingameXY = new IngameXY(1.0, 2.0);

        // Act
        $result = $ingameXY->setY(-50.5);

        // Assert
        $this->assertSame($ingameXY, $result);
        $this->assertSame(1.0, $ingameXY->getX());
        $this->assertSame(-50.5, $ingameXY->getY());
    }

    #[Test]
    public function clone_givenIngameXY_returnsIndependentCopyOnSameFloor(): void
    {
        // Arrange
        $floor    = new Floor()->forceFill(['id' => 7]);
        $ingameXY = new IngameXY(10.5, 20.5, $floor);

        // Act
        $clone = clone $ingameXY;
        $clone->setX(1.0)->setY(2.0);

        // Assert
        $this->assertSame(['x' => 10.5, 'y' => 20.5], $ingameXY->toArray());
        $this->assertSame(['x' => 1.0, 'y' => 2.0], $clone->toArray());
        $this->assertSame($floor, $clone->getFloor());
    }

    #[Test]
    public function clone_givenUnmodifiedClone_returnsSameCoordinates(): void
    {
        // Arrange
        $ingameXY = new IngameXY(10.5, 20.5);

        // Act
        $clone = clone $ingameXY;

        // Assert
        $this->assertNotSame($ingameXY, $clone);
        $this->assertSame(['x' => 10.5, 'y' => 20.5], $clone->toArray());
    }
}
