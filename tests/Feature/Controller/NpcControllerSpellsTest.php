<?php

namespace Tests\Feature\Controller;

use App\Events\Models\Npc\NpcChangedEvent;
use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Dungeon;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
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

    private int $newNpcId;

    private int $lastMappingChangeLogId;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([NpcChangedEvent::class]);

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
        $this->dungeon                = $this->createDungeon();
        $this->npc                    = $this->createNpcInDatabase();
        $this->newNpcId               = $this->npc->id + 1;
        NpcDungeon::query()->insert(['npc_id' => $this->npc->id, 'dungeon_id' => $this->dungeon->id]);

        $this->be(User::findOrFail(self::ADMIN_USER_ID));
    }

    protected function tearDown(): void
    {
        $npcIds = [$this->npc->id, $this->newNpcId];
        Npc::query()->whereKey($this->newNpcId)->delete();
        NpcSpell::query()->whereIn('npc_id', $npcIds)->delete();
        NpcCharacteristic::query()->whereIn('npc_id', $npcIds)->delete();
        NpcDungeon::query()->whereIn('npc_id', $npcIds)->delete();
        NpcEnemyForces::query()->whereIn('npc_id', $npcIds)->delete();
        CombatLogNpcCharacteristicObservation::query()->whereIn('npc_id', $npcIds)->delete();
        CombatLogNpcEvent::query()->whereIn('npc_id', $npcIds)->delete();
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

    #[Test]
    public function edit_givenAnNpcWithSpells_sendsTheSpellsItWasOpenedWith(): void
    {
        // Arrange
        $visible = $this->createSpell();
        $hidden  = $this->createSpell(['hidden_on_map' => true]);
        $this->assignSpells($this->npc->id, [$visible->id, $hidden->id]);

        // Act
        $response = $this->get(route('admin.npc.edit', ['npc' => $this->npc->id]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('<input type="hidden" name="original_spells" value="%d,%d">', $visible->id, $hidden->id), false);
    }

    #[Test]
    public function update_givenASpellIngestedAfterTheFormWasOpened_deletesOnlyTheDeselectedSpell(): void
    {
        // Arrange
        $kept       = $this->createSpell();
        $deselected = $this->createSpell();
        $added      = $this->createSpell();
        $ingested   = $this->createSpell();
        $this->assignSpells($this->npc->id, [$kept->id, $deselected->id, $ingested->id]);
        $keptRowId = NpcSpell::query()->where('npc_id', $this->npc->id)->where('spell_id', $kept->id)->value('id');

        // Act
        $response = $this->patch(route('admin.npc.update', ['npc' => $this->npc->id]), $this->getPayload([
            'original_spells' => sprintf('%d,%d', $kept->id, $deselected->id),
            'spells'          => [$kept->id, $added->id],
        ]));

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([$kept->id, $added->id, $ingested->id], $this->getSpellIds($this->npc->id));
        $this->assertSame($keptRowId, NpcSpell::query()->where('npc_id', $this->npc->id)->where('spell_id', $kept->id)->value('id'));
    }

    #[Test]
    public function update_givenTheFormWasOpenedWithoutSpells_keepsASpellIngestedSince(): void
    {
        // Arrange
        $ingested = $this->createSpell();
        $this->assignSpells($this->npc->id, [$ingested->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['original_spells' => '']),
        );

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([$ingested->id], $this->getSpellIds($this->npc->id));
    }

    #[Test]
    public function update_givenNoOriginalSpells_replacesAllSpells(): void
    {
        // Arrange
        $selected = $this->createSpell();
        $other    = $this->createSpell();
        $this->assignSpells($this->npc->id, [$other->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['spells' => [$selected->id]]),
        );

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([$selected->id], $this->getSpellIds($this->npc->id));
    }

    #[Test]
    public function update_givenMalformedOriginalSpells_returnsAValidationErrorAndKeepsTheSpells(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $this->assignSpells($this->npc->id, [$spell->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['original_spells' => sprintf('%d,abc', $spell->id)]),
        );

        // Assert
        $response->assertSessionHasErrors('original_spells');
        $this->assertSame([$spell->id], $this->getSpellIds($this->npc->id));
    }

    #[Test]
    public function update_givenANewNpcId_movesTheSpellsAlongExceptTheDeselectedOne(): void
    {
        // Arrange
        $kept       = $this->createSpell();
        $deselected = $this->createSpell();
        $ingested   = $this->createSpell();
        $this->assignSpells($this->npc->id, [$kept->id, $deselected->id, $ingested->id]);
        $this->assignSpells($this->newNpcId, [$ingested->id]);

        // Act
        $response = $this->patch(route('admin.npc.update', ['npc' => $this->npc->id]), $this->getPayload([
            'id'              => $this->newNpcId,
            'original_spells' => sprintf('%d,%d', $kept->id, $deselected->id),
            'spells'          => [$kept->id],
        ]));

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([], $this->getSpellIds($this->npc->id));
        $this->assertSame([$kept->id, $ingested->id], $this->getSpellIds($this->newNpcId));
    }

    #[Test]
    public function update_givenANewNpcIdAndNoOriginalSpells_deletesNoneOfTheOldIdsSpells(): void
    {
        // Arrange
        $selected = $this->createSpell();
        $other    = $this->createSpell();
        $this->assignSpells($this->npc->id, [$selected->id, $other->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['id' => $this->newNpcId, 'spells' => [$selected->id]]),
        );

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([$selected->id, $other->id], $this->getSpellIds($this->newNpcId));
    }

    #[Test]
    public function update_givenANewNpcId_movesTheCharacteristicsWithTheirObservationsAndEvents(): void
    {
        // Arrange
        [$both, $onlyOld] = Characteristic::query()->orderBy('id')->limit(2)->pluck('id')->all();
        $spell            = $this->createSpell();
        $this->assignCharacteristics($this->npc->id, [$both, $onlyOld]);
        $this->assignCharacteristics($this->newNpcId, [$both]);
        $this->observeCharacteristic($this->npc->id, $both, '2026-12-01');
        $this->observeCharacteristic($this->npc->id, $both, '2026-12-02');
        $this->observeCharacteristic($this->npc->id, $onlyOld, '2026-12-01');
        $this->observeCharacteristic($this->newNpcId, $both, '2026-12-01');
        $eventId = CombatLogNpcEvent::query()->create([
            'npc_id'      => $this->npc->id,
            'event_type'  => CombatLogNpcEventType::SpellAssigned,
            'model_class' => Spell::class,
            'model_id'    => $spell->id,
        ])->id;

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['id' => $this->newNpcId]),
        );

        // Assert
        $response->assertSessionHasNoErrors()->assertOk();
        $this->assertSame([], $this->getCharacteristicIds($this->npc->id));
        $this->assertSame([$both, $onlyOld], $this->getCharacteristicIds($this->newNpcId));
        $this->assertSame([
            sprintf('%d 2026-12-01', $both),
            sprintf('%d 2026-12-02', $both),
            sprintf('%d 2026-12-01', $onlyOld),
        ], $this->getObservations($this->newNpcId));
        $this->assertSame($this->newNpcId, CombatLogNpcEvent::query()->whereKey($eventId)->value('npc_id'));
    }

    #[Test]
    public function update_givenADecimalNpcId_returnsAValidationErrorAndKeepsTheSpells(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $this->assignSpells($this->npc->id, [$spell->id]);

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['id' => sprintf('%d.6', $this->npc->id), 'original_spells' => (string)$spell->id, 'spells' => [$spell->id]]),
        );

        // Assert
        $response->assertSessionHasErrors('id');
        $this->assertSame([$spell->id], $this->getSpellIds($this->npc->id));
    }

    #[Test]
    public function update_givenTheIdOfAnotherNpc_returnsAValidationError(): void
    {
        // Arrange
        $otherNpc = $this->createNpcInDatabase();

        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['id' => $otherNpc->id]),
        );

        // Assert
        $response->assertSessionHasErrors('id');
    }

    #[Test]
    public function update_givenSaveAsNewWithTheUnchangedId_returnsAValidationError(): void
    {
        // Act
        $response = $this->patch(
            route('admin.npc.update', ['npc' => $this->npc->id]),
            $this->getPayload(['submit' => 'Save as new NPC']),
        );

        // Assert
        $response->assertSessionHasErrors('id');
    }

    #[Test]
    public function savenew_givenTheIdOfAnExistingNpc_returnsAValidationError(): void
    {
        // Act
        $response = $this->post(route('admin.npc.savenew'), $this->getPayload());

        // Assert
        $response->assertSessionHasErrors('id');
    }

    #[Test]
    public function updateNpcId_givenTheSameNpcId_keepsEveryRow(): void
    {
        // Arrange
        $spell            = $this->createSpell();
        $characteristicId = (int)Characteristic::query()->min('id');
        $this->assignSpells($this->npc->id, [$spell->id]);
        $this->assignCharacteristics($this->npc->id, [$characteristicId]);

        // Act
        app(NpcSpellRepositoryInterface::class)->updateNpcId($this->npc->id, $this->npc->id);
        app(NpcCharacteristicRepositoryInterface::class)->updateNpcId($this->npc->id, $this->npc->id);

        // Assert
        $this->assertSame([$spell->id], $this->getSpellIds($this->npc->id));
        $this->assertSame([$characteristicId], $this->getCharacteristicIds($this->npc->id));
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

    /**
     * @param array<int, int> $characteristicIds
     */
    private function assignCharacteristics(int $npcId, array $characteristicIds): void
    {
        NpcCharacteristic::query()->insert(array_map(static fn(int $characteristicId): array => [
            'npc_id'            => $npcId,
            'characteristic_id' => $characteristicId,
        ], $characteristicIds));
    }

    /**
     * @return array<int, int>
     */
    private function getCharacteristicIds(int $npcId): array
    {
        return NpcCharacteristic::query()->where('npc_id', $npcId)->orderBy('characteristic_id')->pluck('characteristic_id')->all();
    }

    private function observeCharacteristic(int $npcId, int $characteristicId, string $observedOn): void
    {
        CombatLogNpcCharacteristicObservation::query()->create([
            'npc_id'            => $npcId,
            'characteristic_id' => $characteristicId,
            'observed_on'       => $observedOn,
            'combat_log_path'   => 'test.txt',
        ]);
    }

    /**
     * @return array<int, string> The characteristic id and the day of each observation.
     */
    private function getObservations(int $npcId): array
    {
        return CombatLogNpcCharacteristicObservation::query()
            ->where('npc_id', $npcId)
            ->orderBy('characteristic_id')
            ->orderBy('observed_on')
            ->get()
            ->map(static fn(CombatLogNpcCharacteristicObservation $observation): string => sprintf(
                '%d %s',
                $observation->characteristic_id,
                $observation->observed_on->toDateString(),
            ))
            ->all();
    }
}
