<?php

namespace Tests\Feature\App\Repository;

use App\Models\Npc\NpcSpell;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SpellRepository')]
#[Group(Tier::FULL)]
final class SpellRepositoryMissingSpellIdsTest extends PublicTestCase
{
    use CreatesNpc;
    use CreatesSpell;

    #[Test]
    public function getMissingSpellIds_givenNpcSpellsWithAndWithoutSpellRow_returnsOnlyMissingSpellIdsOnce(): void
    {
        // Arrange
        $npc            = $this->createNpcInDatabase();
        $otherNpc       = $this->createNpcInDatabase(['id' => $npc->id + 1]);
        $existingSpell  = $this->createSpell();
        $missingSpellId = $existingSpell->id + 1;
        $npcSpells      = [
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $existingSpell->id]),
            NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $missingSpellId]),
            NpcSpell::create(['npc_id' => $otherNpc->id, 'spell_id' => $missingSpellId]),
        ];

        try {
            // Act
            $result = app(SpellRepositoryInterface::class)->getMissingSpellIds();

            // Assert
            $this->assertSame(1, collect($result)->filter(fn($spellId) => (int)$spellId === $missingSpellId)->count());
            $this->assertNotContains($existingSpell->id, array_map('intval', $result));
        } finally {
            NpcSpell::query()->whereIn('id', array_map(fn(NpcSpell $npcSpell) => $npcSpell->id, $npcSpells))->delete();
        }
    }
}
