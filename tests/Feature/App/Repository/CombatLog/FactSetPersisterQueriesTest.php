<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Repository')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class FactSetPersisterQueriesTest extends PublicTestCase
{
    use CreatesNpc;
    use CreatesSpell;
    use RollsBackBothDatabases;

    private const int DUNGEON_ID              = 6596001;
    private const int OTHER_DUNGEON_ID        = 6596002;
    private const int CHARACTERISTIC_ID       = 6596011;
    private const int OTHER_CHARACTERISTIC_ID = 6596012;

    #[Test]
    public function getSchoolsMasksById_givenSomeOfTheSpells_returnsTheirMasksWithoutHydratingModels(): void
    {
        // Arrange
        $first  = $this->createSpell(['schools_mask' => 4]);
        $second = $this->createSpell(['schools_mask' => 0]);
        $this->createSpell(['schools_mask' => 8]);
        $hydrated = $this->countHydratedSpells();

        // Act
        $schoolsMasks = app(SpellRepositoryInterface::class)->getSchoolsMasksById([$first->id, $second->id, $second->id + 1000]);

        // Assert
        $this->assertSame([$first->id => 4, $second->id => 0], $schoolsMasks);
        $this->assertSame(0, $hydrated());
    }

    #[Test]
    public function findSchoolsMask_givenASpell_returnsItsMask(): void
    {
        // Arrange
        $spell = $this->createSpell(['schools_mask' => 4]);
        $this->createSpell(['schools_mask' => 8]);

        // Act
        $schoolsMask = app(SpellRepositoryInterface::class)->findSchoolsMask($spell->id);

        // Assert
        $this->assertSame(4, $schoolsMask);
    }

    #[Test]
    public function findSchoolsMask_givenAMissingSpellAndOneWithoutASchool_returnsNullOnlyForTheMissingOne(): void
    {
        // Arrange
        $spell = $this->createSpell(['schools_mask' => 0]);

        // Act
        $existing = app(SpellRepositoryInterface::class)->findSchoolsMask($spell->id);
        $missing  = app(SpellRepositoryInterface::class)->findSchoolsMask($spell->id + 1000);

        // Assert
        $this->assertSame(0, $existing);
        $this->assertNull($missing);
    }

    #[Test]
    public function setMissingSchoolsMask_givenASpellWithoutASchool_setsOnlyThatSpell(): void
    {
        // Arrange
        $spell = $this->createSpell(['schools_mask' => 0]);
        $other = $this->createSpell(['schools_mask' => 0]);

        // Act
        $updated = app(SpellRepositoryInterface::class)->setMissingSchoolsMask($spell->id, 4);

        // Assert
        $this->assertSame(1, $updated);
        $this->assertSame([4, 0], [$spell->refresh()->schools_mask, $other->refresh()->schools_mask]);
    }

    #[Test]
    public function setMissingSchoolsMask_givenASpellWithASchool_updatesNothing(): void
    {
        // Arrange
        $spell = $this->createSpell(['schools_mask' => 8]);

        // Act
        $updated = app(SpellRepositoryInterface::class)->setMissingSchoolsMask($spell->id, 4);

        // Assert
        $this->assertSame(0, $updated);
        $this->assertSame(8, $spell->refresh()->schools_mask);
    }

    #[Test]
    public function getCategoriesById_givenSomeOfTheSpells_returnsTheirCategories(): void
    {
        // Arrange
        $first  = $this->createSpell(['category' => 'spells.category.unknown']);
        $second = $this->createSpell(['category' => null]);
        $this->createSpell(['category' => 'spells.category.mage']);

        // Act
        $categories = app(SpellRepositoryInterface::class)->getCategoriesById([$first->id, $second->id, $second->id + 1000]);

        // Assert
        $this->assertSame([$first->id => 'spells.category.unknown', $second->id => null], $categories);
    }

    #[Test]
    public function getRowsById_givenSomeOfTheSpells_returnsPlainRowsOfTheGivenColumns(): void
    {
        // Arrange
        $first  = $this->createSpell(['aura' => true, 'duration' => 3000]);
        $second = $this->createSpell(['aura' => false, 'duration' => null]);
        $this->createSpell();
        $hydrated = $this->countHydratedSpells();

        // Act
        $rows = app(SpellRepositoryInterface::class)->getRowsById([$first->id, $second->id], ['duration', 'aura']);

        // Assert - an uncast tinyint, where a model would give a boolean
        $this->assertEquals([$first->id, $second->id], $rows->keys()->all());
        $this->assertSame(['id' => $first->id, 'duration' => 3000, 'aura' => 1], (array)$rows->get($first->id));
        $this->assertSame(['id' => $second->id, 'duration' => null, 'aura' => 0], (array)$rows->get($second->id));
        $this->assertSame(0, $hydrated());
    }

    #[Test]
    public function getExistingIds_givenAnExistingAndAMissingNpc_returnsOnlyTheExistingOne(): void
    {
        // Arrange
        $npc = $this->createNpcInDatabase();
        $this->createNpcInDatabase();

        // Act
        $npcIds = app(NpcRepositoryInterface::class)->getExistingIds([$npc->id, $npc->id + 1000]);

        // Assert
        $this->assertSame([$npc->id], $npcIds->all());
    }

    #[Test]
    public function findAllByIdWithNpcSpells_givenSomeOfTheNpcs_returnsThemKeyedByIdWithTheirSpells(): void
    {
        // Arrange
        $first  = $this->createNpcInDatabase();
        $second = $this->createNpcInDatabase();
        $this->createNpcInDatabase();
        NpcSpell::query()->insert(['npc_id' => $second->id, 'spell_id' => 6596021]);

        // Act
        $npcs = app(NpcRepositoryInterface::class)->findAllByIdWithNpcSpells([$first->id, $second->id]);

        // Assert
        $this->assertSame([$first->id, $second->id], $npcs->keys()->all());
        $this->assertSame([true, true], $npcs->map(static fn(Npc $npc) => $npc->relationLoaded('npcSpells'))->values()->all());
        $this->assertSame([6596021], $npcs->get($second->id)?->npcSpells->pluck('spell_id')->all());
    }

    #[Test]
    public function findAllByIdWithNpcCharacteristics_givenSomeOfTheNpcs_returnsThemKeyedByIdWithTheirCharacteristics(): void
    {
        // Arrange
        $first  = $this->createNpcInDatabase();
        $second = $this->createNpcInDatabase();
        $this->createNpcInDatabase();
        NpcCharacteristic::query()->insert(['npc_id' => $second->id, 'characteristic_id' => self::CHARACTERISTIC_ID]);

        // Act
        $npcs = app(NpcRepositoryInterface::class)->findAllByIdWithNpcCharacteristics([$first->id, $second->id]);

        // Assert
        $this->assertSame([$first->id, $second->id], $npcs->keys()->all());
        $this->assertSame([true, true], $npcs->map(static fn(Npc $npc) => $npc->relationLoaded('npcCharacteristics'))->values()->all());
        $this->assertSame([self::CHARACTERISTIC_ID], $npcs->get($second->id)?->npcCharacteristics->pluck('characteristic_id')->all());
    }

    #[Test]
    public function insertOrIgnoreLink_givenAnotherDungeonOfTheSpell_insertsOneLink(): void
    {
        // Arrange
        $spell = $this->createSpell();
        SpellDungeon::query()->insert(['spell_id' => $spell->id, 'dungeon_id' => self::DUNGEON_ID]);
        $countBefore = SpellDungeon::query()->count();

        // Act
        $inserted = app(SpellDungeonRepositoryInterface::class)->insertOrIgnoreLink($spell->id, self::OTHER_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $inserted);
        $this->assertSame($countBefore + 1, SpellDungeon::query()->count());
        $this->assertTrue(SpellDungeon::query()->where('spell_id', $spell->id)->where('dungeon_id', self::OTHER_DUNGEON_ID)->exists());
    }

    #[Test]
    public function insertOrIgnoreLink_givenAnExistingLink_insertsNothingAndKeepsTheRow(): void
    {
        // Arrange
        $spell    = $this->createSpell();
        $existing = SpellDungeon::query()->create(['spell_id' => $spell->id, 'dungeon_id' => self::DUNGEON_ID]);

        // Act
        $inserted = app(SpellDungeonRepositoryInterface::class)->insertOrIgnoreLink($spell->id, self::DUNGEON_ID);

        // Assert
        $this->assertSame(0, $inserted);
        $this->assertSame([$existing->id], SpellDungeon::query()->where('spell_id', $spell->id)->pluck('id')->all());
    }

    #[Test]
    public function getLinksBySpellIds_givenSomeOfTheSpells_returnsTheirLinksAsPlainRows(): void
    {
        // Arrange
        $spell = $this->createSpell();
        $other = $this->createSpell();
        SpellDungeon::query()->insert([
            ['spell_id' => $spell->id, 'dungeon_id' => self::DUNGEON_ID],
            ['spell_id' => $spell->id, 'dungeon_id' => self::OTHER_DUNGEON_ID],
            ['spell_id' => $other->id, 'dungeon_id' => self::DUNGEON_ID],
        ]);

        // Act
        $links = app(SpellDungeonRepositoryInterface::class)->getLinksBySpellIds([$spell->id]);

        // Assert
        $this->assertEqualsCanonicalizing([
            (object)['spell_id' => $spell->id, 'dungeon_id' => self::DUNGEON_ID],
            (object)['spell_id' => $spell->id, 'dungeon_id' => self::OTHER_DUNGEON_ID],
        ], $links->all());
    }

    #[Test]
    public function insertOrIgnore_givenAnExistingAndANewNpcSpell_insertsOnlyTheNewOne(): void
    {
        // Arrange
        $npc         = $this->createNpcInDatabase();
        $existing    = NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => 6596021]);
        $repository  = app(NpcSpellRepositoryInterface::class);
        $countBefore = NpcSpell::query()->count();

        // Act
        $insertedExisting = $repository->insertOrIgnore([['npc_id' => $npc->id, 'spell_id' => 6596021]]);
        $insertedNew      = $repository->insertOrIgnore([['npc_id' => $npc->id, 'spell_id' => 6596022]]);

        // Assert
        $this->assertSame([0, 1], [$insertedExisting, $insertedNew]);
        $this->assertSame($countBefore + 1, NpcSpell::query()->count());
        $this->assertSame([$existing->id], NpcSpell::query()->where('npc_id', $npc->id)->where('spell_id', 6596021)->pluck('id')->all());
    }

    #[Test]
    public function firstOrCreateLink_givenAnotherCharacteristicOfTheNpc_createsOneRow(): void
    {
        // Arrange
        $npc = $this->createNpcInDatabase();
        NpcCharacteristic::query()->insert(['npc_id' => $npc->id, 'characteristic_id' => self::CHARACTERISTIC_ID]);
        $countBefore = NpcCharacteristic::query()->count();

        // Act
        $npcCharacteristic = app(NpcCharacteristicRepositoryInterface::class)->firstOrCreateLink($npc->id, self::OTHER_CHARACTERISTIC_ID);

        // Assert
        $this->assertTrue($npcCharacteristic->wasRecentlyCreated);
        $this->assertSame([$npc->id, self::OTHER_CHARACTERISTIC_ID], [$npcCharacteristic->npc_id, $npcCharacteristic->characteristic_id]);
        $this->assertSame($countBefore + 1, NpcCharacteristic::query()->count());
    }

    #[Test]
    public function firstOrCreateLink_givenAnExistingCharacteristicOfTheNpc_returnsThatRow(): void
    {
        // Arrange
        $npc      = $this->createNpcInDatabase();
        $existing = NpcCharacteristic::query()->create(['npc_id' => $npc->id, 'characteristic_id' => self::CHARACTERISTIC_ID]);

        // Act
        $npcCharacteristic = app(NpcCharacteristicRepositoryInterface::class)->firstOrCreateLink($npc->id, self::CHARACTERISTIC_ID);

        // Assert
        $this->assertFalse($npcCharacteristic->wasRecentlyCreated);
        $this->assertSame($existing->id, $npcCharacteristic->id);
        $this->assertSame(1, NpcCharacteristic::query()->where('npc_id', $npc->id)->count());
    }

    #[Test]
    public function getAllWithUiMapId_givenFloorsWithAndWithoutOne_returnsThoseWithOneByDungeonAndUiMapId(): void
    {
        // Arrange
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        $template  = Floor::query()->whereNotNull('ui_map_id')->firstOrFail();
        foreach ([6596032, null, 6596031] as $uiMapId) {
            $floor             = $template->replicate();
            $floor->dungeon_id = $dungeonId;
            $floor->ui_map_id  = $uiMapId;
            $floor->save();
        }

        // Act
        $floors = app(FloorRepositoryInterface::class)->getAllWithUiMapId();

        // Assert
        $this->assertSame(['dungeon_id', 'ui_map_id'], array_keys($floors->firstOrFail()->getAttributes()));
        $this->assertSame(Floor::query()->whereNotNull('ui_map_id')->count(), $floors->count());
        $this->assertSame(
            [6596031, 6596032],
            $floors->where('dungeon_id', $dungeonId)->pluck('ui_map_id')->filter(static fn(int $uiMapId) => $uiMapId >= 6596031)->values()->all(),
        );
        $dungeonIds = $floors->pluck('dungeon_id')->all();
        $this->assertSame(collect($dungeonIds)->sort()->values()->all(), $dungeonIds);
    }

    /**
     * @return callable(): int The number of spell models read from the database since this call
     */
    private function countHydratedSpells(): callable
    {
        $hydrated = 0;
        Event::listen(sprintf('eloquent.retrieved: %s', Spell::class), static function () use (&$hydrated): void {
            $hydrated++;
        });

        return static function () use (&$hydrated): int {
            return $hydrated;
        };
    }
}
