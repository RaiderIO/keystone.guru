<?php

namespace Tests\Feature\App\Repository;

use App\Models\EnemyForcesCheckpoint;
use App\Repositories\Database\EnemyForcesCheckpointRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyForcesCheckpointRepository')]
#[Group(Tier::FULL)]
final class EnemyForcesCheckpointRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function deleteByIds_givenSomeOfTheCheckpoints_deletesOnlyThose(): void
    {
        // Arrange - what is left of them goes with the mapping version, when the created dungeon is deleted
        $dungeon                = $this->createDungeon();
        $enemyForcesCheckpoints = collect(['First', 'Second', 'Third'])->map(static fn(string $name) => EnemyForcesCheckpoint::query()->create([
            'mapping_version_id' => $dungeon->mappingVersions()->firstOrFail()->id,
            'floor_id'           => $dungeon->floors()->firstOrFail()->id,
            'name'               => $name,
            'lat'                => -100,
            'lng'                => 100,
        ]));

        // Act
        $result = new EnemyForcesCheckpointRepository()->deleteByIds($enemyForcesCheckpoints->take(2)->pluck('id'));

        // Assert
        $this->assertSame(2, $result);
        $this->assertSame(
            ['Third'],
            EnemyForcesCheckpoint::query()->whereKey($enemyForcesCheckpoints->pluck('id'))->pluck('name')->all(),
        );
    }
}
