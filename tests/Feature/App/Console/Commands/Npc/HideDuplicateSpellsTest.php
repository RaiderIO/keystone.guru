<?php

namespace Tests\Feature\App\Console\Commands\Npc;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Spell')]
#[Group('DuplicateSpells')]
#[Group(Tier::FULL)]
final class HideDuplicateSpellsTest extends PublicTestCase
{
    use CreatesNpc;
    use CreatesSpell;

    private Npc $npc;

    private Spell $cast;

    private Spell $effect;

    protected function setUp(): void
    {
        parent::setUp();

        // The command also hides the duplicates among the spells a developer's database really has
        DB::beginTransaction();

        $this->npc  = $this->createNpcInDatabase();
        $this->cast = $this->createSpell([
            'name'                 => 'Test Duplicate Spell 6622',
            'cast_time'            => 2000,
            'description_template' => 'Deals damage.',
            'description_format'   => 'Deals damage.',
        ]);
        $this->effect = $this->createSpell([
            'name'                 => 'Test Duplicate Spell 6622',
            'description_template' => sprintf('$@spelldesc%d', $this->cast->id),
            'description_format'   => 'Deals damage.',
        ]);
        foreach ([$this->cast, $this->effect] as $spell) {
            NpcSpell::query()->create(['npc_id' => $this->npc->id, 'spell_id' => $spell->id]);
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function handle_givenCastAndItsEffect_hidesTheEffectAndKeepsTheNpcSpellRows(): void
    {
        // Act
        $this->artisan('npc:hideduplicatespells')
            ->expectsOutputToContain(sprintf('hide %d, keep %d', $this->effect->id, $this->cast->id))
            ->assertSuccessful();

        // Assert
        $this->assertTrue($this->effect->refresh()->hidden_on_map);
        $this->assertNull($this->effect->visibility_set_by_admin_at);
        $this->assertSame($this->cast->id, $this->effect->duplicate_of_spell_id);
        $this->assertFalse($this->cast->refresh()->hidden_on_map);
        $this->assertSame([$this->cast->id], $this->npc->spells()->pluck('spells.id')->all());
        $this->assertSame(2, NpcSpell::query()->where('npc_id', $this->npc->id)->count());
    }

    #[Test]
    public function handle_givenKeptSpellThatLeftTheNpc_reportsTheHiddenSpellAsMissing(): void
    {
        // Arrange
        $this->effect->update(['hidden_on_map' => true, 'duplicate_of_spell_id' => $this->cast->id]);
        NpcSpell::query()->where('npc_id', $this->npc->id)->where('spell_id', $this->cast->id)->delete();

        // Act & Assert
        $this->artisan('npc:hideduplicatespells', ['--dry-run' => true])
            ->expectsOutputToContain(sprintf('missing on NPC %d: %d', $this->npc->id, $this->effect->id))
            ->expectsOutputToContain('REMIND THE OWNER')
            ->assertSuccessful();
    }

    #[Test]
    public function handle_givenDryRun_hidesNothing(): void
    {
        // Act
        $this->artisan('npc:hideduplicatespells', ['--dry-run' => true])
            ->expectsOutputToContain(sprintf('hide %d, keep %d', $this->effect->id, $this->cast->id))
            ->assertSuccessful();

        // Assert
        $this->assertFalse($this->effect->refresh()->hidden_on_map);
    }

    #[Test]
    public function handle_givenAdminShowedTheEffectAgain_keepsItVisibleAndRemindsOfTheChoice(): void
    {
        // Arrange
        $this->effect->update(['visibility_set_by_admin_at' => now()]);

        // Act
        $this->artisan('npc:hideduplicatespells')
            ->expectsOutputToContain(sprintf('choose between %d, %d', $this->cast->id, $this->effect->id))
            ->expectsOutputToContain('REMIND THE OWNER')
            ->assertSuccessful();

        // Assert
        $this->assertFalse($this->effect->refresh()->hidden_on_map);
    }

    #[Test]
    public function hideDuplicates_givenKeptSpellHiddenAfterDetection_leavesItsDuplicateVisible(): void
    {
        // Arrange
        $service = app(DuplicateSpellServiceInterface::class);
        $groups  = $service->getGroups()->filter(
            fn(DuplicateSpellGroup $group): bool => array_key_exists($this->effect->id, $group->keptIdByHiddenId),
        );
        $this->cast->update(['hidden_on_map' => true, 'visibility_set_by_admin_at' => now()]);

        // Act
        $hidden = $service->hideDuplicates($groups);

        // Assert
        $this->assertCount(1, $groups);
        $this->assertSame(0, $hidden);
        $this->assertFalse($this->effect->refresh()->hidden_on_map);
    }
}
