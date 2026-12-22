<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Console\Commands\CombatLog\BackfillWorthSeasons;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\GameServerRegion;
use App\Models\Season;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('CombatLog')]
#[Group('NpcWorth')]
final class BackfillWorthSeasonsTest extends PublicTestCase
{
    private const int POLLED_RUN_ID         = 963_220_001;
    private const int EARLIER_POLLED_RUN_ID = 963_220_002;
    private const int IMPORTED_RUN_ID       = 963_220_003;
    private const int ATTRIBUTED_RUN_ID     = 963_220_004;
    private const array RUN_IDS             = [self::POLLED_RUN_ID, self::EARLIER_POLLED_RUN_ID, self::IMPORTED_RUN_ID, self::ATTRIBUTED_RUN_ID];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $start = Season::query()->findOrFail(Season::SEASON_TWW_S3)->start(GameServerRegion::getDefaultRegion())->utc();

        $this->observe(self::POLLED_RUN_ID, null, $start->copy()->addHour());
        $this->observe(self::EARLIER_POLLED_RUN_ID, null, $start->copy()->subHour());
        $this->observe(self::IMPORTED_RUN_ID, null, null);
        $this->observe(self::ATTRIBUTED_RUN_ID, Season::SEASON_TWW_S2, $start->copy()->addHour());
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $runKeys = array_map(static fn(int $runId) => sprintf('run:%d', $runId), self::RUN_IDS);
            CombatLogNpcWorthObservation::query()->whereIn('run_key', $runKeys)->delete();
            CombatLogPullObservation::query()->whereIn('run_key', $runKeys)->delete();
            ParsedCombatLog::query()->whereIn('run_id', self::RUN_IDS)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenRunsWithoutASeason_attributesOnlyThoseThePollClaimedDuringTheSeason(): void
    {
        // Act
        $this->artisan(BackfillWorthSeasons::class, ['season' => Season::SEASON_TWW_S3])->assertSuccessful();

        // Assert
        $expected = [
            self::POLLED_RUN_ID         => Season::SEASON_TWW_S3,
            self::EARLIER_POLLED_RUN_ID => null,
            self::IMPORTED_RUN_ID       => null,
            self::ATTRIBUTED_RUN_ID     => Season::SEASON_TWW_S2,
        ];
        $this->assertSame($expected, $this->getSeasonIdByRunId(CombatLogNpcWorthObservation::class));
        $this->assertSame($expected, $this->getSeasonIdByRunId(CombatLogPullObservation::class));
    }

    #[Test]
    public function handle_givenDryRun_writesNothing(): void
    {
        // Act
        $this->artisan(BackfillWorthSeasons::class, ['season' => Season::SEASON_TWW_S3, '--dry-run' => true])
            ->expectsOutputToContain('1 claimed by the poll during season')
            ->assertSuccessful();

        // Assert
        $this->assertNull($this->getSeasonIdByRunId(CombatLogNpcWorthObservation::class)[self::POLLED_RUN_ID]);
        $this->assertNull($this->getSeasonIdByRunId(CombatLogPullObservation::class)[self::POLLED_RUN_ID]);
    }

    #[Test]
    public function handle_givenAnUnknownSeason_fails(): void
    {
        // Act & Assert
        $this->artisan(BackfillWorthSeasons::class, ['season' => 999_999])
            ->expectsOutput('Season 999999 not found')
            ->assertFailed();
    }

    /**
     * @param  class-string<CombatLogNpcWorthObservation|CombatLogPullObservation> $modelClass
     * @return array<int, int|null>
     */
    private function getSeasonIdByRunId(string $modelClass): array
    {
        $result = [];
        foreach (self::RUN_IDS as $runId) {
            $result[$runId] = $modelClass::query()->where('run_key', sprintf('run:%d', $runId))->firstOrFail()->season_id;
        }

        return $result;
    }

    private function observe(int $runId, ?int $seasonId, ?Carbon $claimedAt): void
    {
        $attributes = [
            'run_key'         => sprintf('run:%d', $runId),
            'combat_log_path' => sprintf('/tmp/run_%d_segment_1.txt', $runId),
            'season_id'       => $seasonId,
        ];
        CombatLogNpcWorthObservation::factory()->create($attributes);
        CombatLogPullObservation::factory()->create($attributes);

        if ($claimedAt !== null) {
            ParsedCombatLog::query()->create(['run_id' => $runId, 'extracted_data' => true, 'created_at' => $claimedAt, 'updated_at' => $claimedAt]);
        }
    }
}
