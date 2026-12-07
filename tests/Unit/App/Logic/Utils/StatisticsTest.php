<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\Statistics;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('Statistics')]
final class StatisticsTest extends TestCase
{
    /**
     * @param array<int|float> $values
     */
    #[Test]
    #[DataProvider('median_dataProvider')]
    public function median_givenValues_returnsMiddleValue(array $values, float $expected): void
    {
        // Act
        $result = Statistics::median($values);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{array<int|float>, float}>
     */
    public static function median_dataProvider(): array
    {
        return [
            'single value'                    => [[7], 7.0],
            'odd count, unsorted'             => [[9.5, 1.0, 4.25], 4.25],
            'even count, unsorted'            => [[8.0, 2.0, 6.0, 4.0], 5.0],
            'even count of ints, half result' => [[1, 4, 2, 3], 2.5],
            'non-sequential keys'             => [[5 => 30, 9 => 10, 2 => 20], 20.0],
        ];
    }

    #[Test]
    public function median_givenEmptyList_throwsInvalidArgumentException(): void
    {
        // Assert
        $this->expectException(InvalidArgumentException::class);

        // Act
        Statistics::median([]);
    }
}
