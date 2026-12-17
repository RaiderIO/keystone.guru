<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSameNameNpcSpells;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Compendium')]
final class NpcCompendiumControllerHiddenForNpcTest extends PublicTestCase
{
    use CreatesSameNameNpcSpells;
    use GeneratesRetailCompendiumUrls;

    #[Test]
    public function show_givenSpellHiddenForThatNpc_leavesItOutOfTheSpellsAndTheEventFeed(): void
    {
        // Arrange
        $npc = Npc::with('classification')->firstOrFail();

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        try {
            $this->createSameNameSpells();
            foreach ([self::SPARSE_SPELL_ID => true, self::RICH_SPELL_ID => false] as $spellId => $hiddenForNpc) {
                NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => $spellId, 'hidden_for_npc' => $hiddenForNpc]);
                CombatLogNpcEvent::create([
                    'npc_id'          => $npc->id,
                    'event_type'      => CombatLogNpcEventType::SpellAssigned,
                    'model_class'     => Spell::class,
                    'model_id'        => $spellId,
                    'combat_log_path' => '/tmp/test.log',
                ]);
            }

            // Act
            $response = $this->get(route('npc.compendium.show', $npc));

            // Assert
            $response->assertOk();
            $response->assertViewHas('npc', static fn(Npc $viewNpc) => $viewNpc->spells->contains('id', self::RICH_SPELL_ID) &&
                !$viewNpc->spells->contains('id', self::SPARSE_SPELL_ID));
            $response->assertViewHas('eventFeed', static fn(Collection $eventFeed) => $eventFeed->contains('model_id', self::RICH_SPELL_ID) &&
                !$eventFeed->contains('model_id', self::SPARSE_SPELL_ID));
        } finally {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        }
    }

    #[Test]
    public function show_givenSpellHiddenForAnotherNpc_keepsItInTheSpells(): void
    {
        // Arrange
        $npc = Npc::with('classification')->firstOrFail();

        DB::beginTransaction();

        try {
            $this->createSameNameSpells();
            $otherNpc = Npc::query()->whereKeyNot($npc->id)->firstOrFail();
            NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => self::SPARSE_SPELL_ID]);
            NpcSpell::query()->create(['npc_id' => $otherNpc->id, 'spell_id' => self::SPARSE_SPELL_ID, 'hidden_for_npc' => true]);

            // Act
            $response = $this->get(route('npc.compendium.show', $npc));

            // Assert
            $response->assertOk();
            $response->assertViewHas('npc', static fn(Npc $viewNpc) => $viewNpc->spells->contains('id', self::SPARSE_SPELL_ID));
        } finally {
            DB::rollBack();
        }
    }
}
