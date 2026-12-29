<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\GameVersion\GameVersion;
use App\Models\Npc\NpcHealth;
use App\Repositories\Database\Npc\NpcHealthRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcHealthRepository')]
#[Group(Tier::FULL)]
final class NpcHealthRepositoryTest extends PublicTestCase
{
    use CreatesNpc;

    #[Test]
    public function firstOrCreatePlaceholder_givenHealthInAnotherGameVersionOnly_createsThePlaceholder(): void
    {
        // Arrange
        $npc                              = $this->createNpcInDatabase();
        [$gameVersion, $otherGameVersion] = GameVersion::query()->orderBy('id')->limit(2)->get()->all();
        $this->createNpcHealth($npc->id, $otherGameVersion->id);

        try {
            // Act
            new NpcHealthRepository()->firstOrCreatePlaceholder($npc->id, $gameVersion->id);

            // Assert
            $this->assertEquals(
                [$gameVersion->id => NpcHealth::HEALTH_PLACEHOLDER, $otherGameVersion->id => 5],
                NpcHealth::query()->where('npc_id', $npc->id)->pluck('health', 'game_version_id')->all(),
            );
        } finally {
            NpcHealth::query()->where('npc_id', $npc->id)->delete();
        }
    }

    #[Test]
    public function firstOrCreatePlaceholder_givenKnownHealth_keepsIt(): void
    {
        // Arrange
        $npc         = $this->createNpcInDatabase();
        $gameVersion = GameVersion::getDefaultGameVersion();
        $npcHealth   = $this->createNpcHealth($npc->id, $gameVersion->id);

        try {
            // Act
            $result = new NpcHealthRepository()->firstOrCreatePlaceholder($npc->id, $gameVersion->id);

            // Assert
            $this->assertSame($npcHealth->id, $result->id);
            $this->assertSame([5], NpcHealth::query()->where('npc_id', $npc->id)->pluck('health')->all());
        } finally {
            NpcHealth::query()->where('npc_id', $npc->id)->delete();
        }
    }

    private function createNpcHealth(int $npcId, int $gameVersionId): NpcHealth
    {
        return NpcHealth::query()->create(['npc_id' => $npcId, 'game_version_id' => $gameVersionId, 'health' => 5]);
    }
}
