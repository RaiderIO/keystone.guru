<?php

namespace Tests\Feature\App\Service\ChallengeModeRunData;

use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\CombatLog\CombatLogEvent;
use App\Service\ChallengeModeRunData\ChallengeModeRunDataServiceInterface;
use App\Service\CombatLog\CombatLogRouteDungeonRouteServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\LoadsJsonFiles;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * convert() walks every unprocessed row in the table, and the seeded combat log database holds some of its own, so
 * each test runs inside a combatlog transaction that is rolled back afterwards.
 */
#[Group('ChallengeModeRunData')]
#[Group(Tier::FULL)]
final class ChallengeModeRunDataServiceConvertTest extends PublicTestCase
{
    use LoadsJsonFiles;

    private const string FIXTURE_NAME = 'TWW/tww_s1_ara_kara_city_of_echoes_3';

    private const string FIXTURE_ROOT_PATH = '../../../Controller/Api/V1/APICombatLogController/';

    #[Test]
    public function convert_givenUnprocessedAndProcessedRows_returnsTrueAndConvertsOnlyTheUnprocessedRow(): void
    {
        $connection = DB::connection('combatlog');
        $connection->beginTransaction();

        try {
            // Arrange
            ChallengeModeRunData::query()->where('processed', false)->update(['processed' => true]);
            $unprocessedRunData = $this->createChallengeModeRunData(false);
            $processedRunData   = $this->createChallengeModeRunData(true);

            // Act
            $result = app(ChallengeModeRunDataServiceInterface::class)->convert();

            // Assert
            $this->assertTrue($result);
            $this->assertTrue((bool)$unprocessedRunData->refresh()->processed);
            $this->assertGreaterThan(0, CombatLogEvent::query()->where('run_id', $unprocessedRunData->run_id)->count());
            $this->assertSame(0, CombatLogEvent::query()->where('run_id', $processedRunData->run_id)->count());
        } finally {
            $connection->rollBack();
        }
    }

    #[Test]
    public function convert_givenForceAndProcessedRow_returnsTrueAndConvertsItAgain(): void
    {
        $connection = DB::connection('combatlog');
        $connection->beginTransaction();

        try {
            // Arrange
            ChallengeModeRunData::query()->delete();
            $processedRunData = $this->createChallengeModeRunData(true);

            // Act
            $result = app(ChallengeModeRunDataServiceInterface::class)->convert(true);

            // Assert
            $this->assertTrue($result);
            $this->assertGreaterThan(0, CombatLogEvent::query()->where('run_id', $processedRunData->run_id)->count());
        } finally {
            $connection->rollBack();
        }
    }

    #[Test]
    public function convert_givenMoreUnprocessedRowsThanOneChunk_returnsTrueAndProcessesEveryRow(): void
    {
        $connection = DB::connection('combatlog');
        $connection->beginTransaction();

        try {
            // Arrange
            $createRouteDungeonRouteService = $this->createStubPublic(CombatLogRouteDungeonRouteServiceInterface::class);
            $createRouteDungeonRouteService->method('convertCombatLogRouteToCombatLogEvents')->willReturn(collect());
            $this->app->instance(CombatLogRouteDungeonRouteServiceInterface::class, $createRouteDungeonRouteService);

            ChallengeModeRunData::query()->delete();
            $postBody = json_encode($this->getJsonData(self::FIXTURE_NAME, self::FIXTURE_ROOT_PATH));
            $rows     = [];
            for ($i = 0; $i < 250; $i++) {
                $runId  = Str::uuid()->toString();
                $rows[] = [
                    'challenge_mode_run_id' => -1,
                    'run_id'                => $runId,
                    'correlation_id'        => $runId,
                    'post_body'             => $postBody,
                    'processed'             => false,
                ];
            }
            ChallengeModeRunData::insert($rows);

            // Act
            $result = app(ChallengeModeRunDataServiceInterface::class)->convert();

            // Assert
            $this->assertTrue($result);
            $this->assertSame(250, ChallengeModeRunData::query()->where('processed', true)->count());
            $this->assertSame(0, ChallengeModeRunData::query()->where('processed', false)->count());
        } finally {
            $connection->rollBack();
        }
    }

    private function createChallengeModeRunData(bool $processed): ChallengeModeRunData
    {
        $runId                         = Str::uuid()->toString();
        $postBody                      = $this->getJsonData(self::FIXTURE_NAME, self::FIXTURE_ROOT_PATH);
        $postBody['metadata']['runId'] = $runId;

        return ChallengeModeRunData::create([
            'challenge_mode_run_id' => -1,
            'run_id'                => $runId,
            'correlation_id'        => $runId,
            'post_body'             => json_encode($postBody),
            'processed'             => $processed,
        ]);
    }
}
