<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Npc\Npc;
use App\Repositories\Database\Npc\NpcRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcRepository')]
#[Group(Tier::FULL)]
final class NpcRepositoryEncounterIdsTest extends PublicTestCase
{
    use CreatesNpc;

    #[Test]
    public function getEncounterIdsByNpcId_givenNpcsWithAndWithoutAnEncounter_returnsThoseWithOneInOrderOfNpcId(): void
    {
        // Arrange
        $firstNpc            = $this->createNpcInDatabase();
        $npcWithoutEncounter = $this->createNpcInDatabase();
        $secondNpc           = $this->createNpcInDatabase();
        Npc::query()->whereKey($firstNpc->id)->update(['encounter_id' => 999_002]);
        Npc::query()->whereKey($secondNpc->id)->update(['encounter_id' => 999_001]);

        // Act
        $result = new NpcRepository()->getEncounterIdsByNpcId();

        // Assert
        $npcIds = $result->keys()->all();
        $this->assertSame(
            [$firstNpc->id => 999_002, $secondNpc->id => 999_001],
            $result->only([$firstNpc->id, $npcWithoutEncounter->id, $secondNpc->id])->all(),
        );
        $this->assertSame($npcIds, collect($npcIds)->sort()->values()->all());
    }
}
