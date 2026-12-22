<?php

namespace Tests\Unit\App\Logic\CombatLog;

use App\Logic\CombatLog\CombatLogRunDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('CombatLog')]
#[Group('NpcWorth')]
final class CombatLogRunDateTest extends TestCase
{
    #[Test]
    #[DataProvider('datedLineProvider')]
    public function fromLine_givenALineWhoseTimestampCarriesAYear_returnsItsDate(string $line, string $expected): void
    {
        // Act
        $result = CombatLogRunDate::fromLine($line);

        // Assert
        $this->assertSame($expected, $result?->format('Y-m-d H:i:s'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function datedLineProvider(): array
    {
        return [
            'negative offset' => ['11/25/2026 09:54:06.0002-5  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1', '2026-11-25 09:54:06'],
            'no offset'       => ['1/3/2023 21:05:59.4801  ZONE_CHANGE,2521,"Ruby Life Pools",8', '2023-01-03 21:05:59'],
        ];
    }

    #[Test]
    #[DataProvider('undatedLineProvider')]
    public function fromLine_givenALineWithoutAYearInItsTimestamp_returnsNull(string $line): void
    {
        // Act
        $result = CombatLogRunDate::fromLine($line);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function undatedLineProvider(): array
    {
        return [
            'no year'        => ['1/3 21:05:59.480  ZONE_CHANGE,2521,"Ruby Life Pools",8'],
            'impossible day' => ['2/30/2023 21:05:59.480  ZONE_CHANGE,2521,"Ruby Life Pools",8'],
            'no timestamp'   => ['Search the gold piles for magic items!'],
        ];
    }

    #[Test]
    public function fromFile_givenAnUndatedLineBeforeADatedOne_returnsTheFirstDate(): void
    {
        // Arrange
        $filePath = tempnam(sys_get_temp_dir(), 'run_date_');
        file_put_contents($filePath, implode(PHP_EOL, [
            'Search the gold piles for magic items!',
            '1/3/2023 21:05:59.4801  ZONE_CHANGE,2521,"Ruby Life Pools",8',
            '1/4/2023 10:00:00.0001  ZONE_CHANGE,2521,"Ruby Life Pools",8',
        ]));

        try {
            // Act
            $result = CombatLogRunDate::fromFile($filePath);
        } finally {
            unlink($filePath);
        }

        // Assert
        $this->assertSame('2023-01-03 21:05:59', $result?->format('Y-m-d H:i:s'));
    }
}
