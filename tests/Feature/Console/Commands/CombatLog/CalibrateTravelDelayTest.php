<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Service\SimulationCraft\Enums\TravelDelayExclusion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('CalibrateTravelDelay')]
final class CalibrateTravelDelayTest extends PublicTestCase
{
    private const string FIXTURE_PATH = 'tests/Feature/Controller/Api/V1/APICombatLogController/Fixtures/TWW/tww_s1_ara_kara_city_of_echoes_3.json';

    #[Test]
    public function handle_givenCombatLogRouteJson_writesEveryTransitionToCsv(): void
    {
        // Arrange
        $csvFilePath = tempnam(sys_get_temp_dir(), 'calibrate_travel_delay_');

        try {
            // Act
            $exitCode = $this->artisan('combatlog:calibratetraveldelay', [
                'filePath' => base_path(self::FIXTURE_PATH),
                '--csv'    => $csvFilePath,
            ])->run();

            // Assert
            $this->assertSame(0, $exitCode);
            $lines = file($csvFilePath, FILE_IGNORE_NEW_LINES);
            $this->assertIsArray($lines);
            $this->assertSame(
                'dungeon,pull,predicted_seconds,observed_seconds,exclusion,predicted_yards,previous_pull_ended_at,pull_started_at,file',
                $lines[0],
            );
            $this->assertGreaterThan(1, count($lines));
            $this->assertStringStartsWith('ara_karacityofechoes,2,', $lines[1]);
            $this->assertStringEndsWith(',tww_s1_ara_kara_city_of_echoes_3.json', $lines[1], 'Every row names the run it came from');
        } finally {
            unlink($csvFilePath);
        }
    }

    #[Test]
    public function handle_givenOverheadOverride_addsItToEveryPullThatIsNotChained(): void
    {
        // Arrange
        $csvFilePaths = [
            0  => tempnam(sys_get_temp_dir(), 'calibrate_travel_delay_'),
            10 => tempnam(sys_get_temp_dir(), 'calibrate_travel_delay_'),
        ];

        try {
            // Act
            foreach ($csvFilePaths as $overhead => $csvFilePath) {
                $this->artisan('combatlog:calibratetraveldelay', [
                    'filePath'   => base_path(self::FIXTURE_PATH),
                    '--csv'      => $csvFilePath,
                    '--overhead' => $overhead,
                ])->run();
            }

            // Assert
            $rowsByOverhead = array_map(
                function (string $csvFilePath): array {
                    $lines = file($csvFilePath, FILE_IGNORE_NEW_LINES);
                    $this->assertIsArray($lines);

                    return array_map(
                        static function (string $line): array {
                            $columns = str_getcsv($line, escape: '');

                            return ['predictedSeconds' => (int)$columns[2], 'exclusion' => $columns[4]];
                        },
                        array_slice($lines, 1),
                    );
                },
                $csvFilePaths,
            );
            $exclusions = array_column($rowsByOverhead[0], 'exclusion');
            $this->assertContains(TravelDelayExclusion::Overlap->value, $exclusions, 'Precondition: the run has a chained pull');
            $this->assertNotEmpty(array_diff($exclusions, [TravelDelayExclusion::Overlap->value]), 'Precondition: the run has a pull that is not chained');
            foreach ($rowsByOverhead[0] as $index => $row) {
                $this->assertSame(
                    $row['exclusion'] === TravelDelayExclusion::Overlap->value ? 0 : $row['predictedSeconds'] + 10,
                    $rowsByOverhead[10][$index]['predictedSeconds'],
                );
            }
        } finally {
            array_map(unlink(...), $csvFilePaths);
        }
    }

    #[Test]
    public function handle_givenUnreadableCombatLogRoute_returnsFailure(): void
    {
        // Arrange
        $jsonFilePath = tempnam(sys_get_temp_dir(), 'calibrate_travel_delay_');
        file_put_contents($jsonFilePath, '{}');

        try {
            // Act
            $exitCode = $this->artisan('combatlog:calibratetraveldelay', ['filePath' => $jsonFilePath])->run();

            // Assert
            $this->assertSame(1, $exitCode);
        } finally {
            unlink($jsonFilePath);
        }
    }
}
