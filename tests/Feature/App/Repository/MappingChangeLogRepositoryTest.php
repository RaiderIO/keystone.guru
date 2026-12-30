<?php

namespace Tests\Feature\App\Repository;

use App\Models\Enemy;
use App\Models\Mapping\MappingChangeLog;
use App\Repositories\Database\Mapping\MappingChangeLogRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MappingChangeLogRepository')]
#[Group(Tier::FULL)]
final class MappingChangeLogRepositoryTest extends PublicTestCase
{
    #[Test]
    public function getFromId_givenEarlierAndLaterChangeLogs_returnsTheGivenOneAndLater(): void
    {
        // Arrange
        /** @var array<int, int> $ids */
        $ids = [];

        try {
            for ($i = 0; $i < 3; $i++) {
                $ids[] = MappingChangeLog::create([
                    'dungeon_id'   => null,
                    'model_id'     => 1,
                    'model_class'  => Enemy::class,
                    'before_model' => null,
                    'after_model'  => null,
                ])->id;
            }

            // Act
            $result = new MappingChangeLogRepository()->getFromId($ids[1]);

            // Assert
            $this->assertSame([$ids[1], $ids[2]], $result->pluck('id')->all());
        } finally {
            MappingChangeLog::query()->whereKey($ids)->delete();
        }
    }
}
