<?php

namespace Tests\Unit\App\Models\KillZone;

use App\Models\KillZone\KillZone;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The same rule as KillZone.getChainedPreviousKillZone() on the map.
 */
#[Group('Models')]
#[Group('KillZone')]
final class KillZoneEffectivelyChainedTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('isEffectivelyChained_givenPullsOfARoute_returnsWhetherThePullHasOneToChainInto_dataProvider')]
    public function isEffectivelyChained_givenPullsOfARoute_returnsWhetherThePullHasOneToChainInto(bool $chained, int $index, bool $expected): void
    {
        // Arrange
        $killZone  = new KillZone(['index' => $index, 'chained' => $chained]);
        $killZones = new Collection([new KillZone(['index' => 2, 'chained' => false]), $killZone, new KillZone(['index' => 5, 'chained' => false])]);

        // Act
        $result = $killZone->isEffectivelyChained($killZones);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{bool, int, bool}>
     */
    public static function isEffectivelyChained_givenPullsOfARoute_returnsWhetherThePullHasOneToChainInto_dataProvider(): array
    {
        return [
            'chained with a pull before it'    => [true, 3, true],
            'not chained'                      => [false, 3, false],
            'chained but the first pull'       => [true, 1, false],
            'chained after a gap in the order' => [true, 4, true],
        ];
    }

    #[Test]
    #[DataProvider('isEffectivelyChained_givenTwoPullsWithTheSameIndex_returnsTrueForTheLaterIdOnly_dataProvider')]
    public function isEffectivelyChained_givenTwoPullsWithTheSameIndex_returnsTrueForTheLaterIdOnly(?int $id, ?int $otherId, bool $expected): void
    {
        // Arrange
        $killZone  = new KillZone(['id' => $id, 'index' => 1, 'chained' => true]);
        $killZones = new Collection([$killZone, new KillZone(['id' => $otherId, 'index' => 1, 'chained' => false])]);

        // Act
        $result = $killZone->isEffectivelyChained($killZones);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{int|null, int|null, bool}>
     */
    public static function isEffectivelyChained_givenTwoPullsWithTheSameIndex_returnsTrueForTheLaterIdOnly_dataProvider(): array
    {
        return [
            'the other pull is older'           => [20, 10, true],
            'the other pull is newer'           => [10, 20, false],
            'this pull is not saved yet'        => [null, 20, true],
            'the other pull is not saved yet'   => [10, null, false],
            'neither of the pulls is saved yet' => [null, null, false],
        ];
    }
}
