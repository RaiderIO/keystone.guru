<?php

namespace Tests\Unit\App\Logic\Structs;

use App\Logic\Structs\KeyLevelRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCases\PublicTestCase;

#[Group('KeyLevelRange')]
final class KeyLevelRangeTest extends PublicTestCase
{
    #[Test]
    #[TestWith([4, false])]
    #[TestWith([5, true])]
    #[TestWith([10, true])]
    #[TestWith([11, false])]
    public function contains_givenKeyLevel_returnsWhetherItIsInTheRange(int $keyLevel, bool $expected): void
    {
        // Act & Assert
        $this->assertSame($expected, (new KeyLevelRange(5, 10))->contains($keyLevel));
    }

    /**
     * @param list<array{0: int, 1: int}> $expected
     */
    #[Test]
    #[DataProvider('subtractProvider')]
    public function subtract_givenOtherRange_returnsWhatIsLeft(int $min, int $max, array $expected): void
    {
        // Act
        $result = (new KeyLevelRange(5, 10))->subtract(new KeyLevelRange($min, $max));

        // Assert
        $this->assertSame($expected, array_map(static fn(KeyLevelRange $range): array => [$range->min, $range->max], $result));
    }

    /**
     * @return array<string, array{0: int, 1: int, 2: list<array{0: int, 1: int}>}>
     */
    public static function subtractProvider(): array
    {
        return [
            'exact'             => [5, 10, []],
            'around'            => [4, 11, []],
            'inside'            => [7, 8, [[5, 6], [9, 10]]],
            'one level inside'  => [7, 7, [[5, 6], [8, 10]]],
            'left'              => [2, 5, [[6, 10]]],
            'left, same start'  => [5, 6, [[7, 10]]],
            'right'             => [10, 15, [[5, 9]]],
            'right, same end'   => [9, 10, [[5, 8]]],
            'below without gap' => [2, 4, [[5, 10]]],
            'below with a gap'  => [2, 3, [[5, 10]]],
            'above without gap' => [11, 15, [[5, 10]]],
            'above with a gap'  => [13, 15, [[5, 10]]],
        ];
    }

    /**
     * @param array{0: int, 1: int}|null $expected
     */
    #[Test]
    #[TestWith([2, 7, [5, 7]])]
    #[TestWith([8, 15, [8, 10]])]
    #[TestWith([6, 8, [6, 8]])]
    #[TestWith([10, 12, [10, 10]])]
    #[TestWith([11, 12, null])]
    #[TestWith([2, 4, null])]
    public function intersect_givenOtherRange_returnsTheLevelsInBoth(int $min, int $max, ?array $expected): void
    {
        // Act
        $result = new KeyLevelRange(5, 10)->intersect(new KeyLevelRange($min, $max));

        // Assert
        $this->assertSame($expected, $result === null ? null : [$result->min, $result->max]);
    }

    #[Test]
    #[TestWith([5, 10, '+5 – +10'])]
    #[TestWith([7, 7, '+7'])]
    public function getLabel_givenRange_returnsASingleLevelOnce(int $min, int $max, string $expected): void
    {
        // Act & Assert
        $this->assertSame($expected, (new KeyLevelRange($min, $max))->getLabel());
    }
}
