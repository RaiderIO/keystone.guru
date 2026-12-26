<?php

namespace Tests\Feature\Controller\Ajax;

use App\Http\Requests\Spell\AjaxDuplicateSpellChoiceFormRequest;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Service\Spell\DuplicateSpellServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Spell')]
#[Group('DuplicateSpells')]
#[Group(Tier::FULL)]
final class AjaxDuplicateSpellControllerTest extends AjaxPublicTestCase
{
    use CreatesNpc;
    use CreatesSpell;

    private Npc $npc;

    private Spell $first;

    private Spell $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->npc    = $this->createNpcInDatabase();
        $this->first  = $this->createSpell(['name' => 'Test Choice Spell 6622']);
        $this->second = $this->createSpell(['name' => 'Test Choice Spell 6622', 'duplicate_of_spell_id' => 116]);
        foreach ([$this->first, $this->second] as $spell) {
            NpcSpell::query()->create(['npc_id' => $this->npc->id, 'spell_id' => $spell->id]);
        }
    }

    protected function tearDown(): void
    {
        NpcSpell::query()->whereIn('spell_id', [$this->first->id, $this->second->id])->delete();
        app(DuplicateSpellServiceInterface::class)->forgetCandidateCount();

        parent::tearDown();
    }

    #[Test]
    public function update_givenOneSpellToHide_hidesItAndRecordsBothAsChosen(): void
    {
        // Act
        $response = $this->putJson(route('ajax.admin.duplicatespells.update'), [
            'shown'  => [$this->first->id],
            'hidden' => [$this->second->id],
        ]);

        // Assert
        $response->assertNoContent();
        $this->assertFalse($this->first->refresh()->hidden_on_map);
        $this->assertNotNull($this->first->visibility_set_by_admin_at);
        $this->assertTrue($this->second->refresh()->hidden_on_map);
        $this->assertNotNull($this->second->visibility_set_by_admin_at);
        $this->assertNull($this->second->duplicate_of_spell_id);
    }

    #[Test]
    public function update_givenSpellThatIsTheLastOfItsNameOnAnotherNpc_returnsValidationErrorAndHidesNothing(): void
    {
        // Arrange
        $otherNpcId = $this->npc->id + 1;
        NpcSpell::query()->create(['npc_id' => $otherNpcId, 'spell_id' => $this->second->id]);

        // Act
        $response = $this->putJson(route('ajax.admin.duplicatespells.update'), [
            'shown'  => [$this->first->id],
            'hidden' => [$this->second->id],
        ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['hidden' => (string)$otherNpcId]);
        $this->assertFalse($this->second->refresh()->hidden_on_map);
    }

    #[Test]
    public function update_givenSpellHiddenBetweenValidationAndSave_returnsValidationErrorAndSavesNothing(): void
    {
        // Arrange - the third spell covers the other NPC when the request is validated, and not when it is saved
        $otherNpcId = $this->npc->id + 1;
        $third      = $this->createSpell(['name' => 'Test Choice Spell 6622']);
        foreach ([$this->second, $third] as $spell) {
            NpcSpell::query()->create(['npc_id' => $otherNpcId, 'spell_id' => $spell->id]);
        }
        $this->app->afterResolving(
            AjaxDuplicateSpellChoiceFormRequest::class,
            static fn() => Spell::query()->whereKey($third->id)->update(['hidden_on_map' => true]),
        );

        try {
            // Act
            $response = $this->putJson(route('ajax.admin.duplicatespells.update'), [
                'shown'  => [$this->first->id],
                'hidden' => [$this->second->id],
            ]);

            // Assert
            $this->assertTrue($third->refresh()->hidden_on_map);
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['hidden' => __('view_admin.tools.npc.duplicatespells.npc_left_without', ['npcs' => $otherNpcId])]);
            $this->assertFalse($this->second->refresh()->hidden_on_map);
            $this->assertNull($this->first->refresh()->visibility_set_by_admin_at);
        } finally {
            NpcSpell::query()->where('npc_id', $otherNpcId)->delete();
        }
    }

    #[Test]
    public function update_givenNonAdmin_returnsForbiddenAndHidesNothing(): void
    {
        // Arrange
        $nonAdmin = User::factory()->create();

        try {
            $this->actingAs($nonAdmin);

            // Act
            $response = $this->putJson(route('ajax.admin.duplicatespells.update'), [
                'shown'  => [$this->first->id],
                'hidden' => [$this->second->id],
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertFalse($this->second->refresh()->hidden_on_map);
        } finally {
            $nonAdmin->delete();
        }
    }
}
