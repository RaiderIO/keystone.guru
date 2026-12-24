<?php

namespace Tests\Feature\App\Service\CombatLog\Splitters;

use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Splitters\ZoneChangeSplitter;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use ZipArchive;

#[Group('CombatLog')]
#[Group('ZoneChangeSplitter')]
#[Group(Tier::FULL)]
final class ZoneChangeSplitterTest extends PublicTestCase
{
    private const int VORTEX_PINNACLE_MAP_ID = 657;

    private const int OPEN_WORLD_MAP_ID = 999999;

    private const string COMBAT_LOG_VERSION = '5/13 16:22:53.381  COMBAT_LOG_VERSION,20,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,10.1.0,PROJECT_ID,1';

    private const string ZONE_CHANGE_VORTEX_PINNACLE = '5/13 16:22:54.381  ZONE_CHANGE,657,"The Vortex Pinnacle",23';

    private const string ZONE_CHANGE_OPEN_WORLD = '5/13 16:40:00.000  ZONE_CHANGE,999999,"Nowhere",0';

    private const string MAP_CHANGE_FIRST_VISIT = '5/13 16:22:55.381  MAP_CHANGE,325,"The Vortex Pinnacle",-111.332031,-1457.150024,1107.791016,-910.934998';

    private const string MAP_CHANGE_OPEN_WORLD = '5/13 16:41:00.000  MAP_CHANGE,999999,"Nowhere",-111.332031,-1457.150024,1107.791016,-910.934998';

    private const string MAP_CHANGE_SECOND_VISIT = '5/13 16:50:00.000  MAP_CHANGE,325,"The Vortex Pinnacle",-1.332031,-1457.150024,1107.791016,-910.934998';

    #[Test]
    public function splitCombatLog_givenTwoDungeonVisitsWithAnOpenWorldZoneBetween_returnsOneFilePerVisit(): void
    {
        // Arrange
        $this->assertValidDungeonMapIds();
        $directory = $this->createCombatLogDirectory();

        try {
            $combatLogPath = $this->writeCombatLog($directory, [
                self::COMBAT_LOG_VERSION,
                self::ZONE_CHANGE_VORTEX_PINNACLE,
                self::MAP_CHANGE_FIRST_VISIT,
                self::ZONE_CHANGE_OPEN_WORLD,
                self::MAP_CHANGE_OPEN_WORLD,
                str_replace('16:22:54.381', '16:49:00.000', self::ZONE_CHANGE_VORTEX_PINNACLE),
                self::MAP_CHANGE_SECOND_VISIT,
            ]);

            // Act
            $result = $this->createSplitter()->splitCombatLog($combatLogPath);

            // Assert
            $this->assertSame([
                sprintf('%s/WoWCombatLog-051323_095734_the-vortex-pinnacle.zip', $directory),
                sprintf('%s/WoWCombatLog-051323_095734_the-vortex-pinnacle-1.zip', $directory),
            ], $result->all());

            $firstVisit = $this->readZippedLines($result->firstOrFail());
            $this->assertSame(self::COMBAT_LOG_VERSION, $firstVisit[0]);
            $this->assertContains(self::MAP_CHANGE_FIRST_VISIT, $firstVisit);
            $this->assertNotContains(self::MAP_CHANGE_OPEN_WORLD, $firstVisit);

            $secondVisit = $this->readZippedLines((string)$result->get(1));
            $this->assertSame(self::COMBAT_LOG_VERSION, $secondVisit[0]);
            $this->assertContains(self::MAP_CHANGE_SECOND_VISIT, $secondVisit);
            $this->assertNotContains(self::MAP_CHANGE_FIRST_VISIT, $secondVisit);
            $this->assertNotContains(self::MAP_CHANGE_OPEN_WORLD, $secondVisit);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function splitCombatLog_givenRepeatedZoneChangeIntoTheSameDungeon_returnsOneFile(): void
    {
        // Arrange
        $this->assertValidDungeonMapIds();
        $directory = $this->createCombatLogDirectory();

        try {
            $combatLogPath = $this->writeCombatLog($directory, [
                self::COMBAT_LOG_VERSION,
                self::ZONE_CHANGE_VORTEX_PINNACLE,
                self::MAP_CHANGE_FIRST_VISIT,
                str_replace('16:22:54.381', '16:49:00.000', self::ZONE_CHANGE_VORTEX_PINNACLE),
                self::MAP_CHANGE_SECOND_VISIT,
            ]);

            // Act
            $result = $this->createSplitter()->splitCombatLog($combatLogPath);

            // Assert
            $this->assertCount(1, $result);
            $lines = $this->readZippedLines($result->firstOrFail());
            $this->assertContains(self::MAP_CHANGE_FIRST_VISIT, $lines);
            $this->assertContains(self::MAP_CHANGE_SECOND_VISIT, $lines);
        } finally {
            File::deleteDirectory($directory);
        }
    }

    #[Test]
    public function splitCombatLog_givenOnlyOpenWorldZoneChanges_returnsNoFiles(): void
    {
        // Arrange
        $this->assertValidDungeonMapIds();
        $directory = $this->createCombatLogDirectory();

        try {
            $combatLogPath = $this->writeCombatLog($directory, [
                self::COMBAT_LOG_VERSION,
                self::ZONE_CHANGE_OPEN_WORLD,
                self::MAP_CHANGE_OPEN_WORLD,
            ]);

            // Act
            $result = $this->createSplitter()->splitCombatLog($combatLogPath);

            // Assert
            $this->assertCount(0, $result);
            $this->assertSame([basename($combatLogPath)], array_values(array_diff(scandir($directory), ['.', '..'])));
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function assertValidDungeonMapIds(): void
    {
        $mapIds = app(DungeonRepositoryInterface::class)->getAllMapIds();

        $this->assertTrue($mapIds->contains(self::VORTEX_PINNACLE_MAP_ID), 'The Vortex Pinnacle must be a seeded dungeon');
        $this->assertFalse($mapIds->contains(self::OPEN_WORLD_MAP_ID), 'Map 999999 must not be a seeded dungeon');
    }

    private function createSplitter(): ZoneChangeSplitter
    {
        return new ZoneChangeSplitter(
            app(CombatLogServiceInterface::class),
            app(DungeonRepositoryInterface::class),
        );
    }

    private function createCombatLogDirectory(): string
    {
        $directory = sprintf('%s/zone_change_splitter_test_%d', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        File::makeDirectory($directory);

        return $directory;
    }

    /**
     * @param array<int, string> $lines
     */
    private function writeCombatLog(string $directory, array $lines): string
    {
        $combatLogPath = sprintf('%s/WoWCombatLog-051323_095734.txt', $directory);
        file_put_contents($combatLogPath, implode(PHP_EOL, $lines) . PHP_EOL);

        return $combatLogPath;
    }

    /**
     * @return array<int, string>
     */
    private function readZippedLines(string $zipPath): array
    {
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath));

        try {
            $contents = $zip->getFromIndex(0);
        } finally {
            $zip->close();
        }

        return array_values(array_filter(array_map(trim(...), explode("\n", (string)$contents))));
    }
}
