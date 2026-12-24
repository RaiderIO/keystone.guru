<?php

namespace Tests\Feature\App\Service\CombatLog;

use App\Service\CombatLog\CombatLogSplitServiceInterface;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use ZipArchive;

#[Group('CombatLog')]
#[Group('CombatLogSplitService')]
#[Group(Tier::FULL)]
final class CombatLogSplitServiceTest extends PublicTestCase
{
    private const array VORTEX_PINNACLE_VISIT = [
        '5/13 16:22:53.381  COMBAT_LOG_VERSION,20,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,10.1.0,PROJECT_ID,1',
        '5/13 16:22:53.381  ZONE_CHANGE,657,"The Vortex Pinnacle",23',
        '5/13 16:22:53.381  MAP_CHANGE,325,"The Vortex Pinnacle",-111.332031,-1457.150024,1107.791016,-910.934998',
    ];

    #[Test]
    public function splitCombatLogOnDungeonZoneChanges_givenZippedCombatLog_returnsSplitFilesNextToTheZip(): void
    {
        // Arrange
        $directory = sprintf('%s/combat_log_split_service_test_%d', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        $entryName = sprintf('WoWCombatLog-%d.txt', random_int(1, PHP_INT_MAX));
        $log       = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events    = LoggingFixtures::recordEvents($log);
        app()->instance(CombatLogServiceLoggingInterface::class, $log);

        try {
            File::makeDirectory($directory);
            $zipPath = sprintf('%s/upload.zip', $directory);
            $zip     = new ZipArchive();
            $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE));
            $zip->addFromString($entryName, implode(PHP_EOL, self::VORTEX_PINNACLE_VISIT) . PHP_EOL);
            $zip->close();

            // Act
            $result = app(CombatLogSplitServiceInterface::class)->splitCombatLogOnDungeonZoneChanges($zipPath);

            // Assert
            $expectedPath = sprintf('%s/upload_the-vortex-pinnacle.zip', $directory);
            $this->assertSame([$expectedPath], $result->all());
            $this->assertFileExists($expectedPath);
            $this->assertDirectoryDoesNotExist(dirname((string)$events->context('extractCombatLogExtractedArchive')['extractedFilePath']));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
