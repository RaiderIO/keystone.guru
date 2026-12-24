<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Service\CombatLog\DataExtractors\Logging\SpellDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellData\NpcSpellCandidate;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFacts;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use Illuminate\Support\Carbon;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLog')]
#[Group('SpellDataFactsPersister')]
#[Group(Tier::FULL)]
final class SpellDataFactsPersisterTest extends PublicTestCase
{
    private const int    NPC_ID          = 999641;
    private const int    SPELL_ID        = 999642;
    private const string COMBAT_LOG_PATH = '/tmp/test-6341.log';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $this->app->bind(
            SpellDataExtractorLoggingInterface::class,
            fn() => Mockery::mock(SpellDataExtractorLoggingInterface::class)->shouldIgnoreMissing(),
        );

        $this->deleteTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->deleteTestRows();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function persist_givenTheSameNpcSpellPairTwice_insertsOneRowAndOneSpellAssignedEvent(): void
    {
        // Arrange
        $this->createTestNpc();
        $this->createTestSpell();
        $dungeonId = Dungeon::query()->firstOrFail()->id;
        $candidate = new NpcSpellCandidate($dungeonId, self::NPC_ID, self::SPELL_ID);
        // The persister loads the NPC's spells once, so the second candidate is a worker that read the pair as missing
        // before another worker inserted it
        $facts  = new SpellDataFacts(npcSpellCandidates: [$candidate, $candidate]);
        $result = new ExtractedDataResult();

        // Act
        app(SpellDataFactsPersister::class)->persist($facts, $result, self::COMBAT_LOG_PATH, new SpellPropertyObservationBuffer());

        // Assert
        $this->assertSame(1, NpcSpell::query()->where('npc_id', self::NPC_ID)->where('spell_id', self::SPELL_ID)->count());
        $this->assertSame(1, CombatLogNpcEvent::query()
            ->where('npc_id', self::NPC_ID)
            ->where('event_type', CombatLogNpcEventType::SpellAssigned->value)
            ->where('model_id', self::SPELL_ID)
            ->count());
        $this->assertSame(1, $result->toArray()['createdNpcSpells']);
    }

    private function createTestNpc(): void
    {
        Npc::query()->create([
            'id'                => self::NPC_ID,
            'classification_id' => 1,
            'npc_type_id'       => 1,
            'npc_class_id'      => 1,
            'display_id'        => null,
            'name'              => 'Test NPC',
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);
    }

    private function createTestSpell(): void
    {
        Spell::query()->create([
            'id'              => self::SPELL_ID,
            'game_version_id' => 1,
            'category'        => SpellCategory::Unknown->translationKey(),
            'cooldown_group'  => null,
            'dispel_type'     => '',
            'mechanic'        => '',
            'icon_name'       => '',
            'name'            => 'TestSpell',
            'schools_mask'    => 1,
            'miss_types_mask' => 0,
            'aura'            => false,
            'debuff'          => false,
            'cast_time'       => 0,
            'duration'        => 0,
            'selectable'      => false,
            'hidden_on_map'   => false,
            'fetched_data_at' => Carbon::now(),
        ]);
    }

    private function deleteTestRows(): void
    {
        NpcSpell::query()->where('npc_id', self::NPC_ID)->delete();
        SpellDungeon::query()->where('spell_id', self::SPELL_ID)->delete();
        CombatLogNpcEvent::query()->where('npc_id', self::NPC_ID)->delete();
        Npc::query()->whereKey(self::NPC_ID)->delete();
        Spell::query()->whereKey(self::SPELL_ID)->delete();
    }
}
