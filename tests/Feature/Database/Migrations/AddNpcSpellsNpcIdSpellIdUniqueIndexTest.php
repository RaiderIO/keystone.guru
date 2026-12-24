<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Npc\NpcSpell;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcSpellsUniqueIndexMigration')]
#[Group('HoldsTableLock')]
#[Group(Tier::FULL)]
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
    public function up_givenADuplicateInsertedJustBeforeTheIndex_cleansUpAgainAndAddsTheIndex(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $migration->down();
        $original = NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $attempts = 0;
        $this->beforeAddingTheIndex(function () use (&$attempts): void {
            if (++$attempts === 1) {
                $this->insertDuplicate();
            }
        });

        // Act
        $exception = $this->catchQueryException($migration->up(...));

        // Assert
        $this->assertNull($exception);
        $this->assertSame(2, $attempts);
        $this->assertTrue($this->hasUniqueIndex());
        $this->assertSame([$original->id], NpcSpell::query()->where('npc_id', self::NPC_ID)->pluck('id')->all());
    }

    #[Test]
    public function up_givenADuplicateBeforeEveryAttempt_throwsAfterFiveAttempts(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $migration->down();
        NpcSpell::query()->create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $attempts = 0;
        $this->beforeAddingTheIndex(function () use (&$attempts): void {
            // Bounded, so that a sixth attempt and the up() of tearDown() succeed
            if (++$attempts <= 5) {
                $this->insertDuplicate();
            }
        });

        // Act
        $exception = $this->catchQueryException($migration->up(...));

        // Assert
        $this->assertSame(5, $attempts);
        $this->assertInstanceOf(UniqueConstraintViolationException::class, $exception);
    }

    #[Test]
    public function up_givenAnotherErrorWhileAddingTheIndex_throwsAfterOneAttempt(): void
    {
        // Arrange - an index of the same name appears just before the migration's own, MySQL error 1061
        $migration = $this->requireMigration();
        $migration->down();
        $attempts = 0;
        $this->beforeAddingTheIndex(static function () use (&$attempts): void {
            if (++$attempts === 1) {
                DB::statement(sprintf('CREATE INDEX %s ON npc_spells (npc_id)', self::INDEX_NAME));
            }
        });

        try {
            // Act
            $exception = $this->catchQueryException($migration->up(...));

            // Assert
            $this->assertSame(1, $attempts);
            $this->assertSame(1061, $exception?->errorInfo[1] ?? null);
        } finally {
            $migration->down();
        }
    }

    #[Test]
    public function up_givenTheIndexAlreadyExists_doesNothing(): void
    {
        // Arrange
        $migration = $this->requireMigration();
        $this->assertTrue($this->hasUniqueIndex());

        // Act
        $exception = $this->catchQueryException($migration->up(...));

        // Assert
        $this->assertNull($exception);
        $this->assertTrue($this->hasUniqueIndex());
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

    /**
     * @param callable(): void $callback
     */
    private function beforeAddingTheIndex(callable $callback): void
    {
        DB::connection()->beforeExecuting(static function (string $query) use ($callback): void {
            if (str_starts_with($query, 'alter table `npc_spells` add unique')) {
                $callback();
            }
        });
    }

    private function insertDuplicate(): void
    {
        NpcSpell::query()->insert(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
    }

    /**
     * @param callable(): void $callback
     */
    private function catchQueryException(callable $callback): ?QueryException
    {
        try {
            $callback();
        } catch (QueryException $e) {
            return $e;
        }

        return null;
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
