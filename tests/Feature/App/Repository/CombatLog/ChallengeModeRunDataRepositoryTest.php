<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\ChallengeModeRunData;
use App\Repositories\Database\CombatLog\ChallengeModeRunDataRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('ChallengeModeRunDataRepository')]
#[Group(Tier::FULL)]
final class ChallengeModeRunDataRepositoryTest extends PublicTestCase
{
    private ChallengeModeRunDataRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new ChallengeModeRunDataRepository();

        $connection = DB::connection('combatlog');
        $connection->beginTransaction();
        $this->beforeApplicationDestroyed(static fn() => $connection->rollBack());

        ChallengeModeRunData::query()->delete();
        $this->createRunData('unprocessed-1', false);
        $this->createRunData('processed-1', true);
        $this->createRunData('unprocessed-2', false);
        $this->createRunData('unprocessed-3', false);
    }

    /**
     * @param array<int, array<int, string>> $expectedChunks
     */
    #[Test]
    #[DataProvider('forConversionProvider')]
    public function countForConversion_givenProcessedAndUnprocessedRows_returnsTheNumberToConvert(
        bool  $includeProcessed,
        array $expectedChunks,
    ): void {
        // Act
        $result = $this->repository->countForConversion($includeProcessed);

        // Assert
        $this->assertSame(count(array_merge(...$expectedChunks)), $result);
    }

    /**
     * @param array<int, array<int, string>> $expectedChunks
     */
    #[Test]
    #[DataProvider('forConversionProvider')]
    public function chunkForConversion_givenProcessedAndUnprocessedRows_passesTheRowsToConvertInChunks(
        bool  $includeProcessed,
        array $expectedChunks,
    ): void {
        // Arrange
        $chunks = [];

        // Act
        $this->repository->chunkForConversion($includeProcessed, 2, static function (Collection $rows) use (&$chunks): bool {
            $chunks[] = $rows->pluck('run_id')->all();

            return true;
        });

        // Assert
        $this->assertSame($expectedChunks, $chunks);
    }

    /**
     * @return array<string, array{bool, array<int, array<int, string>>}>
     */
    public static function forConversionProvider(): array
    {
        return [
            'only unprocessed rows' => [false, [['unprocessed-1', 'unprocessed-2'], ['unprocessed-3']]],
            'every row'             => [true, [['unprocessed-1', 'processed-1'], ['unprocessed-2', 'unprocessed-3']]],
        ];
    }

    #[Test]
    public function chunkForConversion_givenRowsMarkedProcessedByTheCallback_skipsNone(): void
    {
        // Arrange
        $runIds = [];

        // Act
        $this->repository->chunkForConversion(false, 1, static function (Collection $rows) use (&$runIds): bool {
            foreach ($rows as $row) {
                $runIds[] = $row->run_id;
                $row->update(['processed' => true]);
            }

            return true;
        });

        // Assert
        $this->assertSame(['unprocessed-1', 'unprocessed-2', 'unprocessed-3'], $runIds);
    }

    #[Test]
    public function chunkForConversion_givenCallbackReturningFalse_stops(): void
    {
        // Arrange
        $chunkCount = 0;

        // Act
        $this->repository->chunkForConversion(false, 1, static function () use (&$chunkCount): bool {
            $chunkCount++;

            return false;
        });

        // Assert
        $this->assertSame(1, $chunkCount);
    }

    private function createRunData(string $runId, bool $processed): void
    {
        ChallengeModeRunData::query()->create([
            'challenge_mode_run_id' => -1,
            'run_id'                => $runId,
            'correlation_id'        => $runId,
            'post_body'             => '{}',
            'processed'             => $processed,
        ]);
    }
}
