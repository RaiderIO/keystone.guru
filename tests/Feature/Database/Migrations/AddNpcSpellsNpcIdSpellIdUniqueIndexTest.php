<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Npc\NpcSpell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('NpcSpellsUniqueIndexMigration')]
final class AddNpcSpellsNpcIdSpellIdUniqueIndexTest extends PublicTestCase
{
    private const int NPC_ID         = 999651;
    private const int OTHER_NPC_ID   = 999652;
    private const int SPELL_ID       = 999653;
    private const int OTHER_SPELL_ID = 999654;

    private const string INDEX_NAME = 'npc_spells_npc_id_spell_id_unique';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->deleteTestRows();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->deleteTestRows();

            // A test that failed between down() and up() leaves the shared test schema without the index
            if (!$this->hasUniqueIndex()) {
                $this->requireMigration()->up();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function up_givenDuplicateNpcSpellRows_keepsTheLowestIdOfEachPair(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $migration->down();
        $original   = NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $duplicate  = NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $triplicate = NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $otherSpell = NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::OTHER_SPELL_ID]);
        $otherNpc   = NpcSpell::query()->create(['npc_id' => self::OTHER_NPC_ID, 'spell_id' => self::SPELL_ID]);

        // Act
        $migration->up();

        // Assert
        $this->assertNotNull(NpcSpell::query()->find($original->id));
        $this->assertNull(NpcSpell::query()->find($duplicate->id));
        $this->assertNull(NpcSpell::query()->find($triplicate->id));
        $this->assertNotNull(NpcSpell::query()->find($otherSpell->id));
        $this->assertNotNull(NpcSpell::query()->find($otherNpc->id));
    }

    #[Test]
    public function up_givenTheTableWithoutTheIndex_addsAUniqueIndexOnNpcIdAndSpellId(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $migration->down();

        // Act
        $migration->up();

        // Assert
        $this->assertSame(['npc_id', 'spell_id'], $this->uniqueIndexColumns()->get(self::INDEX_NAME));
    }

    #[Test]
    public function down_givenTheIndex_dropsTheUniqueIndex(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $this->assertTrue($this->hasUniqueIndex());

        // Act
        $migration->down();

        // Assert
        $this->assertFalse($this->hasUniqueIndex());
    }

    private function hasUniqueIndex(): bool
    {
        return $this->uniqueIndexColumns()->has(self::INDEX_NAME);
    }

    /**
     * @return Collection<string, list<string>>
     */
    private function uniqueIndexColumns(): Collection
    {
        return collect(Schema::getIndexes('npc_spells'))
            ->filter(static fn(array $index): bool => $index['unique'])
            ->mapWithKeys(static fn(array $index): array => [$index['name'] => $index['columns']]);
    }

    private function requireMigration(): mixed
    {
        return require base_path('database/migrations/2026_12_16_000000_add_npc_spells_npc_id_spell_id_unique_index.php');
    }

    private function deleteTestRows(): void
    {
        NpcSpell::query()
            ->whereIn('npc_id', [self::NPC_ID, self::OTHER_NPC_ID])
            ->delete();
    }
}
