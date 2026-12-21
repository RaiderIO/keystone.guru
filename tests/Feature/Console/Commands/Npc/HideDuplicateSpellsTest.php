<?php

namespace Tests\Feature\Console\Commands\Npc;

use App\Models\Spell\Spell;
use App\Models\Spell\SpellDispelType;
use App\Service\Npc\NpcSpellVisibilityServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSameNameNpcSpells;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('Npc')]
final class HideDuplicateSpellsTest extends PublicTestCase
{
    use CreatesSameNameNpcSpells;

    #[Test]
    public function handle_givenNpcWithSameNameSpells_returnsSuccessKeepingOnlyTheMostInformativeVisible(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID, self::MIDDLE_SPELL_ID, self::UNIQUE_SPELL_ID]);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])
                ->expectsOutput('1 NPCs affected, 2 rows hidden, 0 rows shown again')
                ->assertExitCode(0);

            // Assert
            $this->assertFalse($this->findNpcSpell($npc, self::RICH_SPELL_ID)->hidden_for_npc);
            $this->assertTrue($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
            $this->assertTrue($this->findNpcSpell($npc, self::MIDDLE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse($this->findNpcSpell($npc, self::UNIQUE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse(Spell::query()->findOrFail(self::SPARSE_SPELL_ID)->hidden_on_map);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenSpellThatCannotBeDispelledBesideOneThatCan_returnsSuccessKeepingTheDispellableOneVisible(): void
    {
        // Arrange - equal in every other respect, so on a tie the lowest spell id, the undispellable one, would win
        $this->createSameNameSpells();

        try {
            Spell::query()->whereKey(self::SPARSE_SPELL_ID)->update(['dispel_type' => SpellDispelType::NotAvailable->translationKey()]);
            Spell::query()->whereKey(self::MIDDLE_SPELL_ID)->update(['cast_time' => null]);
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::MIDDLE_SPELL_ID]);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);

            // Assert
            $this->assertFalse($this->findNpcSpell($npc, self::MIDDLE_SPELL_ID)->hidden_for_npc);
            $this->assertTrue($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenOtherNpcCastingOnlyOneOfTheSameNameSpells_returnsSuccessLeavingItVisibleForThatNpc(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc      = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
            $otherNpc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID]);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id, $otherNpc->id]])->assertExitCode(0);

            // Assert
            $this->assertTrue($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse($this->findNpcSpell($otherNpc, self::SPARSE_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenSecondRun_returnsSuccessWithoutChanges(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID, self::MIDDLE_SPELL_ID]);
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);

            // Act
            $changes = $this->app->make(NpcSpellVisibilityServiceInterface::class)->hideDuplicateSpells([$npc->id]);

            // Assert
            $this->assertCount(0, $changes);
            $this->assertTrue($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
            $this->assertFalse($this->findNpcSpell($npc, self::RICH_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenSpellAnAdminShowedAgain_returnsSuccessKeepingItVisible(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);
            $this->app->make(NpcSpellVisibilityServiceInterface::class)
                ->setHiddenForNpcManually($this->findNpcSpell($npc, self::SPARSE_SPELL_ID), false);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);

            // Assert
            $sparseNpcSpell = $this->findNpcSpell($npc, self::SPARSE_SPELL_ID);
            $this->assertFalse($sparseNpcSpell->hidden_for_npc);
            $this->assertNotNull($sparseNpcSpell->hidden_manually_set_at);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenMostInformativeSpellAnAdminHid_returnsSuccessKeepingTheNextBestVisible(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID, self::MIDDLE_SPELL_ID]);
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);
            $this->app->make(NpcSpellVisibilityServiceInterface::class)
                ->setHiddenForNpcManually($this->findNpcSpell($npc, self::RICH_SPELL_ID), true);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])
                ->expectsOutput('1 NPCs affected, 0 rows hidden, 1 rows shown again')
                ->assertExitCode(0);

            // Assert
            $this->assertFalse($this->findNpcSpell($npc, self::MIDDLE_SPELL_ID)->hidden_for_npc);
            $this->assertTrue($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
            $this->assertTrue($this->findNpcSpell($npc, self::RICH_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenDryRun_returnsSuccessWithoutWriting(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id], '--dry-run' => true])
                ->expectsOutput('Dry run: 1 NPCs affected, 1 rows hidden, 0 rows shown again')
                ->assertExitCode(0);

            // Assert
            $this->assertFalse($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }

    #[Test]
    public function handle_givenKeptSpellLeftTheNpc_returnsSuccessShowingTheSpellItHidAgain(): void
    {
        // Arrange
        $this->createSameNameSpells();

        try {
            $npc = $this->createNpcWithSpells([self::SPARSE_SPELL_ID, self::RICH_SPELL_ID]);
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])->assertExitCode(0);
            $this->findNpcSpell($npc, self::RICH_SPELL_ID)->delete();

            // Act
            $this->artisan('npc:hideduplicatespells', ['--npc' => [$npc->id]])
                ->expectsOutput('1 NPCs affected, 0 rows hidden, 1 rows shown again')
                ->assertExitCode(0);

            // Assert
            $this->assertFalse($this->findNpcSpell($npc, self::SPARSE_SPELL_ID)->hidden_for_npc);
        } finally {
            $this->deleteSameNameSpells();
        }
    }
}
