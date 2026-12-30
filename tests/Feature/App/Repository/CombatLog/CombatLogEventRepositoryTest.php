<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\CombatLogEvent;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Repositories\Database\CombatLog\CombatLogEventRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLogEventRepository')]
#[Group(Tier::FULL)]
final class CombatLogEventRepositoryTest extends PublicTestCase
{
    private CombatLogEventRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new CombatLogEventRepository();

        $connection = DB::connection('combatlog');
        $connection->beginTransaction();
        $this->beforeApplicationDestroyed(static fn() => $connection->rollBack());

        CombatLogEvent::query()->delete();
        foreach (['run-a', 'run-b', 'run-a'] as $index => $runId) {
            $this->insertCombatLogEvent($runId, $index + 1);
        }
    }

    #[Test]
    public function getByRunId_givenEventsOfTwoRuns_returnsOnlyThoseOfTheGivenRun(): void
    {
        // Act
        $result = $this->repository->getByRunId('run-a');

        // Assert
        $this->assertEqualsCanonicalizing([1, 3], $result->pluck('level')->all());
    }

    #[Test]
    public function getNewest_givenMoreEventsThanTheLimit_returnsTheLastInsertedNewestFirst(): void
    {
        // Act
        $result = $this->repository->getNewest(2);

        // Assert
        $this->assertSame([3, 2], $result->pluck('level')->all());
    }

    #[Test]
    public function chunkAll_givenMoreEventsThanOneChunk_passesEveryEventInChunks(): void
    {
        // Arrange
        $chunks = [];

        // Act
        $this->repository->chunkAll(2, static function (Collection $combatLogEvents) use (&$chunks): void {
            $chunks[] = $combatLogEvents->pluck('level')->all();
        });

        // Assert
        $this->assertSame([[1, 2], [3]], $chunks);
    }

    private function insertCombatLogEvent(string $runId, int $level): void
    {
        CombatLogEvent::query()->insert([
            'run_id'             => $runId,
            'keystone_run_id'    => 1,
            'logged_run_id'      => 1,
            'period'             => 1,
            'season'             => 'season-tww-1',
            'region_id'          => 1,
            'realm_type'         => 'live',
            'wow_instance_id'    => 1,
            'challenge_mode_id'  => 1,
            'level'              => $level,
            'affix_ids'          => '[]',
            'success'            => true,
            'duration_ms'        => 1,
            'par_time_ms'        => 1,
            'timer_fraction'     => 1,
            'num_deaths'         => 0,
            'ui_map_id'          => 1,
            'pos_x'              => 0,
            'pos_y'              => 0,
            'pos_grid_x'         => 0,
            'pos_grid_y'         => 0,
            'average_item_level' => 1,
            'num_members'        => 5,
            'event_type'         => CombatLogEventEventType::NpcDeath->value,
            'characters'         => '[]',
            'context'            => '[]',
        ]);
    }
}
