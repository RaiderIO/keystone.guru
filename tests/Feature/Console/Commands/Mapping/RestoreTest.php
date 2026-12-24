<?php

namespace Tests\Feature\Console\Commands\Mapping;

use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\MapIcon;
use App\Models\Mapping\MappingChangeLog;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Mapping')]
#[Group(Tier::FULL)]
final class RestoreTest extends TestCase
{
    private const int TEST_MAPPING_VERSION_ID = -61380001;

    #[Test]
    public function handle_givenChangeLogsFromId_returnsLaterChangesRestoredAndEarlierOnesIgnored(): void
    {
        // Arrange
        $skippedEnemy  = Enemy::factory()->create(['seasonal_type' => null]);
        $restoredEnemy = Enemy::factory()->create(['seasonal_type' => null]);
        $comment       = sprintf('mapping restore test %s', uniqid());
        $firstLogId    = null;

        try {
            $skippedLog = $this->createChangeLog(Enemy::class, $skippedEnemy->id, '{"seasonal_type":"inspiring"}');
            $firstLogId = $skippedLog->id;

            $enemyLog   = $this->createChangeLog(Enemy::class, $restoredEnemy->id, '{"seasonal_type":"inspiring"}');
            $mapIconLog = $this->createChangeLog(MapIcon::class, 987654321, (string)json_encode([
                'id'                 => 987654321,
                'mapping_version_id' => self::TEST_MAPPING_VERSION_ID,
                'floor_id'           => 1,
                'map_icon_type_id'   => 1,
                'lat'                => -10,
                'lng'                => 20,
                'comment'            => $comment,
                'not_a_column'       => 'ignored',
            ]));

            // Act
            $this->artisan('mapping:restore', ['id' => $enemyLog->id])
                ->expectsOutput(sprintf('Successfully restored %s -> ID = %s', Enemy::class, $restoredEnemy->id))
                ->expectsOutput(sprintf('Successfully restored %s -> ID = %s', MapIcon::class, $mapIconLog->model_id))
                ->assertExitCode(0);

            // Assert
            $this->assertSame(EnemySeasonalType::Inspiring, $restoredEnemy->refresh()->seasonal_type);
            $this->assertNull($skippedEnemy->refresh()->seasonal_type);

            $mapIcon = MapIcon::query()->where('comment', $comment)->sole();
            $this->assertNotSame(987654321, $mapIcon->id);
            $this->assertSame(self::TEST_MAPPING_VERSION_ID, $mapIcon->mapping_version_id);
        } finally {
            MapIcon::query()->where('comment', $comment)->delete();
            Enemy::query()->whereKey([$skippedEnemy->id, $restoredEnemy->id])->delete();
            if ($firstLogId !== null) {
                MappingChangeLog::query()->where('id', '>=', $firstLogId)->delete();
            }
        }
    }

    #[Test]
    public function handle_givenChangeLogWithUnparsableAfterModel_returnsErrorAndCreatesNothing(): void
    {
        // Arrange
        $mapIconCountBefore = MapIcon::query()->count();
        $changeLog          = $this->createChangeLog(MapIcon::class, 123456789, 'not json');

        try {
            // Act
            $this->artisan('mapping:restore', ['id' => $changeLog->id])
                ->expectsOutput(sprintf('Unable to restore model %s -> ID = %s', MapIcon::class, 123456789))
                ->assertExitCode(0);

            // Assert
            $this->assertSame($mapIconCountBefore, MapIcon::query()->count());
        } finally {
            MappingChangeLog::query()->where('id', '>=', $changeLog->id)->delete();
        }
    }

    private function createChangeLog(string $modelClass, int $modelId, string $afterModel): MappingChangeLog
    {
        return MappingChangeLog::create([
            'dungeon_id'   => null,
            'model_id'     => $modelId,
            'model_class'  => $modelClass,
            'before_model' => null,
            'after_model'  => $afterModel,
        ]);
    }
}
