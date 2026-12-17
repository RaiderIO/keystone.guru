<?php

namespace Tests\Fixtures\Traits;

use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use Tests\TestCase;

/**
 * Three spells sharing one name that differ only in how much they tell a player, plus one spell with a name of its
 * own. Delete them with deleteSameNameSpells() in the test's finally.
 *
 * @mixin TestCase
 */
trait CreatesSameNameNpcSpells
{
    use CreatesNpc;

    protected const string SAME_NAME = 'Test Same Name Spell 6385';

    /** Score 2: a dispel type and a school. */
    protected const int SPARSE_SPELL_ID = 961638501;

    /** Score 5: also a cast time, a duration and a description. */
    protected const int RICH_SPELL_ID = 961638502;

    /** Score 3: also a cast time. */
    protected const int MIDDLE_SPELL_ID = 961638503;

    protected const int UNIQUE_SPELL_ID = 961638504;

    protected function createSameNameSpells(): void
    {
        $this->deleteSameNameSpells();

        $this->createTestSpell(self::SPARSE_SPELL_ID, self::SAME_NAME);
        $this->createTestSpell(self::RICH_SPELL_ID, self::SAME_NAME, [
            'cast_time'            => 2000,
            'duration'             => 6000,
            'description_template' => 'Deals $s1 Shadow damage to all enemies within 8 yards.',
        ]);
        $this->createTestSpell(self::MIDDLE_SPELL_ID, self::SAME_NAME, ['cast_time' => 2000]);
        $this->createTestSpell(self::UNIQUE_SPELL_ID, 'Test Unique Spell 6385');
    }

    protected function deleteSameNameSpells(): void
    {
        $spellIds = [self::SPARSE_SPELL_ID, self::RICH_SPELL_ID, self::MIDDLE_SPELL_ID, self::UNIQUE_SPELL_ID];

        NpcSpell::query()->whereIn('spell_id', $spellIds)->delete();
        Spell::query()->whereKey($spellIds)->delete();
    }

    /**
     * @param array<int, int> $spellIds
     */
    protected function createNpcWithSpells(array $spellIds): Npc
    {
        $npc = $this->createNpcInDatabase();
        foreach ($spellIds as $spellId) {
            NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => $spellId]);
        }

        return $npc;
    }

    protected function findNpcSpell(Npc $npc, int $spellId): NpcSpell
    {
        return NpcSpell::query()->where('npc_id', $npc->id)->where('spell_id', $spellId)->firstOrFail();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createTestSpell(int $id, string $name, array $attributes = []): Spell
    {
        return Spell::query()->create(array_merge([
            'id'              => $id,
            'game_version_id' => 1,
            'dispel_type'     => 'spelldispeltype.magic',
            'icon_name'       => 'inv_misc_questionmark',
            'name'            => $name,
            'schools_mask'    => 1,
        ], $attributes));
    }
}
