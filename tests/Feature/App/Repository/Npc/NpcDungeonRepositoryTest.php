<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Npc\NpcDungeon;
use App\Repositories\Database\Npc\NpcDungeonRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcDungeonRepository')]
#[Group(Tier::FULL)]
final class NpcDungeonRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    /** @var array<int, int> No NPC has an id this high, so they occur in no dungeon but the test's own. */
    private const array NPC_IDS = [2_000_000_001, 2_000_000_002, 2_000_000_003];

    private const int UNRELATED_NPC_ID = 2_000_000_004;

    #[Test]
    public function findOtherDungeonWithMostNpcs_givenSeveralDungeonsWithTheNpcs_returnsTheOtherDungeonWithMostOfThem(): void
    {
        // Arrange - the dungeon itself has most of them, and the third dungeon has more NPCs, but not of these
        $dungeon      = $this->createDungeon();
        $smallDungeon = $this->createDungeon();
        $largeDungeon = $this->createDungeon();

        try {
            NpcDungeon::query()->insert([
                ['npc_id' => self::NPC_IDS[0], 'dungeon_id' => $dungeon->id],
                ['npc_id' => self::NPC_IDS[1], 'dungeon_id' => $dungeon->id],
                ['npc_id' => self::NPC_IDS[2], 'dungeon_id' => $dungeon->id],
                ['npc_id' => self::NPC_IDS[0], 'dungeon_id' => $smallDungeon->id],
                ['npc_id' => self::UNRELATED_NPC_ID, 'dungeon_id' => $smallDungeon->id],
                ['npc_id' => self::UNRELATED_NPC_ID, 'dungeon_id' => $smallDungeon->id],
                ['npc_id' => self::NPC_IDS[0], 'dungeon_id' => $largeDungeon->id],
                ['npc_id' => self::NPC_IDS[1], 'dungeon_id' => $largeDungeon->id],
            ]);

            // Act
            $result = new NpcDungeonRepository()->findOtherDungeonWithMostNpcs($dungeon, self::NPC_IDS);

            // Assert
            $this->assertNotNull($result);
            $this->assertSame($largeDungeon->id, $result->dungeon_id);
            $this->assertSame(2, (int)$result->getAttribute('npc_count'));
        } finally {
            NpcDungeon::query()->whereIn('npc_id', [...self::NPC_IDS, self::UNRELATED_NPC_ID])->delete();
        }
    }
}
