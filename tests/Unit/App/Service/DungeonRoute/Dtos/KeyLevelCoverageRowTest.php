<?php

namespace Tests\Unit\App\Service\DungeonRoute\Dtos;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageRow;
use App\Service\DungeonRoute\Dtos\KeyLevelCoverageSegment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('KeyLevelCoverage')]
final class KeyLevelCoverageRowTest extends PublicTestCase
{
    /**
     * @param list<array{0: int, 1: int}> $covered
     * @param list<string>                $expected
     */
    #[Test]
    #[DataProvider('fromCoveredProvider')]
    public function fromCovered_givenRoutes_returnsEveryLevelOnceWithTheGaps(array $covered, array $expected): void
    {
        // Arrange
        $segments = collect($covered)->map(static fn(array $levels): KeyLevelCoverageSegment => new KeyLevelCoverageSegment(
            new KeyLevelRange(...$levels),
            new DungeonRoute(),
        ));

        // Act
        $row = KeyLevelCoverageRow::fromCovered(new Dungeon(), new KeyLevelRange(2, 20), $segments, 3, collect());

        // Assert
        $this->assertSame($expected, $row->segments->map(static fn(KeyLevelCoverageSegment $segment): string => sprintf(
            '%s %d-%d',
            $segment->dungeonRoute === null ? 'gap' : 'route',
            $segment->levels->min,
            $segment->levels->max,
        ))->all());
        $this->assertSame($covered !== [], $row->hasRoute());
    }

    /**
     * @return array<string, array{0: list<array{0: int, 1: int}>, 1: list<string>}>
     */
    public static function fromCoveredProvider(): array
    {
        return [
            'nothing covered'         => [[], ['gap 2-20']],
            'everything covered'      => [[[2, 20]], ['route 2-20']],
            'before, between, after'  => [[[4, 9], [12, 15]], ['gap 2-3', 'route 4-9', 'gap 10-11', 'route 12-15', 'gap 16-20']],
            'routes next to another'  => [[[2, 9], [10, 20]], ['route 2-9', 'route 10-20']],
            'gap of a single level'   => [[[2, 9], [11, 20]], ['route 2-9', 'gap 10-10', 'route 11-20']],
            'highest levels first'    => [[[11, 20], [2, 9]], ['route 2-9', 'gap 10-10', 'route 11-20']],
        ];
    }
}
