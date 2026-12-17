<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSameNameNpcSpells;
use Tests\TestCases\AjaxPublicTestCase;

#[Group('Controller')]
#[Group('Npc')]
final class AjaxNpcSpellControllerTest extends AjaxPublicTestCase
{
    use CreatesSameNameNpcSpells;

    private const int ADMIN_USER_ID     = 1;
    private const int NON_ADMIN_USER_ID = 3;

    #[Test]
    public function updateVisibility_givenAdmin_returnsNoContentAndHidesTheSpellForThatNpcByHand(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc      = $this->createNpcWithSpells([self::SPARSE_SPELL_ID]);
            $npcSpell = $this->findNpcSpell($npc, self::SPARSE_SPELL_ID);
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $response = $this->putJson(route('ajax.admin.npcspell.visibility.update', $npcSpell), ['hidden_for_npc' => 1]);

            // Assert
            $response->assertNoContent();
            $npcSpell->refresh();
            $this->assertTrue($npcSpell->hidden_for_npc);
            $this->assertNotNull($npcSpell->hidden_manually_set_at);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function updateVisibility_givenNonAdmin_returnsForbiddenWithoutChangingTheRow(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc      = $this->createNpcWithSpells([self::SPARSE_SPELL_ID]);
            $npcSpell = $this->findNpcSpell($npc, self::SPARSE_SPELL_ID);
            $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

            // Act
            $response = $this->putJson(route('ajax.admin.npcspell.visibility.update', $npcSpell), ['hidden_for_npc' => 1]);

            // Assert
            $response->assertForbidden();
            $this->assertFalse($npcSpell->refresh()->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function updateVisibility_givenNoHiddenForNpc_returnsUnprocessableContent(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc      = $this->createNpcWithSpells([self::SPARSE_SPELL_ID]);
            $npcSpell = $this->findNpcSpell($npc, self::SPARSE_SPELL_ID);
            $this->be(User::findOrFail(self::ADMIN_USER_ID));

            // Act
            $response = $this->putJson(route('ajax.admin.npcspell.visibility.update', $npcSpell), []);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['hidden_for_npc']);
        } finally {
            $this->deleteSameNameSpells();
        }
    }
}
