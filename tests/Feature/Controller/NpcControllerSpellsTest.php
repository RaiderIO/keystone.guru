<?php

namespace Tests\Feature\Controller;

use App\Events\Models\Npc\NpcChangedEvent;
use App\Models\Dungeon;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;

/**
 * The spells of an NPC come from combat logs and cannot be seeded again, so a save may not lose any by accident.
 */
#[Group('Controller')]
#[Group('Npc')]
final class NpcControllerSpellsTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;
    use CreatesSpell;

    private const int ADMIN_USER_ID = 1;

    private Dungeon $dungeon;

    private Npc $npc;

    private int $lastMappingChangeLogId;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([NpcChangedEvent::class]);

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
        $this->dungeon                = $this->createDungeon();
        $this->npc                    = $this->createNpcInDatabase();
        NpcDungeon::query()->insert(['npc_id' => $this->npc->id, 'dungeon_id' => $this->dungeon->id]);

        $this->be(User::findOrFail(self::ADMIN_USER_ID));
    }

    protected function tearDown(): void
    {
        NpcSpell::query()->where('npc_id', $this->npc->id)->delete();
        NpcDungeon::query()->where('npc_id', $this->npc->id)->delete();
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('update_givenAnInvalidSpellId_returnsAValidationErrorAndKeepsTheSpells_DataProvider')]
    public function update_givenAnInvalidSpellId_returnsAValidationErrorAndKeepsTheSpells(mixed $invalidSpellId, string $errorKey): void
    {
        // Arrange
        $spell = $this->createSpell();
        $this->assignSpells($this->npc->id, [$spell->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['spells' => [$spell->id, $invalidSpellId]]),
        );

        // Assert
        $response->assertSessionHasErrors($errorKey);
        $this->assertSame([$spell->id], $this->getSpellIds($this->npc->id));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function update_givenAnInvalidSpellId_returnsAValidationErrorAndKeepsTheSpells_DataProvider(): array
    {
        return [
            'null'                      => [null, 'spells.1'],
            'text'                      => ['abc', 'spells.1'],
            'number followed by text'   => ['1abc', 'spells.1'],
            'larger than the id column' => ['99999999999', 'spells'],
            'no such spell'             => ['899999999', 'spells'],
        ];
    }

    #[Test]
    public function update_givenSeveralSpells_storesThemAndChecksThemWithOneQuery(): void
    {
        // Arrange
        $spellIds = [$this->createSpell()->id, $this->createSpell()->id, $this->createSpell()->id];

        $existsQueryCount = 0;
        DB::listen(static function (QueryExecuted $query) use (&$existsQueryCount): void {
            if (preg_match('/^select count\(.*from `spells`/', $query->sql) === 1) {
                $existsQueryCount++;
            }
        });

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['spells' => $spellIds]),
        );

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame($spellIds, $this->getSpellIds($this->npc->id));
        $this->assertSame(1, $existsQueryCount);
    }

    /**
     * @param  array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function getPayload(array $attributes = []): array
    {
        return array_merge([
            'id'                => $this->npc->id,
            'name'              => $this->npc->name,
            'game_version_id'   => $this->npc->game_version_id,
            'classification_id' => $this->npc->classification_id,
            'npc_type_id'       => $this->npc->npc_type_id,
            'npc_class_id'      => $this->npc->npc_class_id,
            'aggressiveness'    => $this->npc->aggressiveness->value,
            'level'             => $this->npc->level,
            'dungeon_ids'       => [$this->dungeon->id],
            'submit'            => 'Submit',
        ], $attributes);
    }

    /**
     * @param array<int, int> $spellIds
     */
    private function assignSpells(int $npcId, array $spellIds): void
    {
        NpcSpell::query()->insert(array_map(static fn(int $spellId): array => [
            'npc_id'   => $npcId,
            'spell_id' => $spellId,
        ], $spellIds));
    }

    /**
     * @return array<int, int>
     */
    private function getSpellIds(int $npcId): array
    {
        return NpcSpell::query()->where('npc_id', $npcId)->orderBy('spell_id')->pluck('spell_id')->all();
    }
}
