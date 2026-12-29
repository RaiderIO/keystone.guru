<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
final class DungeonRoutePartySlotsTest extends PublicTestCase
{
    #[Test]
    public function getPartySlots_givenRowsWithoutASlot_matchesTheRowsInTheOrderTheyWereSaved(): void
    {
        // Arrange
        $mage    = $this->findClass(CharacterClass::CHARACTER_CLASS_MAGE);
        $warrior = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $frost   = $this->findSpecialization($mage);
        $orc     = $this->findRace(CharacterRace::CHARACTER_RACE_ORC);
        $troll   = $this->findRace(CharacterRace::CHARACTER_RACE_TROLL);
        $route   = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$mage->id, null], [$warrior->id, null], [$mage->id, null]], [[$frost->id, null]], [[$troll->id, null], [$orc->id, null]]);

            // Act
            $partySlots = $route->getPartySlots();

            // Assert
            $this->assertSame([
                [$mage->id, $frost->id, $troll->id],
                [$warrior->id, null, $orc->id],
                [$mage->id, null, null],
            ], $this->ids($partySlots));
        } finally {
            $route->delete();
        }
    }

    #[Test]
    public function getPartySlots_givenASpecializationWithoutASlotOfTheSecondClass_matchesItToThatClass(): void
    {
        // Arrange
        $warrior    = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $warlock    = $this->findClass(CharacterClass::CHARACTER_CLASS_WARLOCK);
        $affliction = $this->findSpecialization($warlock);
        $route      = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$warrior->id, null], [$warlock->id, null]], [[$affliction->id, null]], []);

            // Act
            $partySlots = $route->getPartySlots();

            // Assert
            $this->assertSame([
                [$warrior->id, null, null],
                [$warlock->id, $affliction->id, null],
            ], $this->ids($partySlots));
        } finally {
            $route->delete();
        }
    }

    #[Test]
    public function getPartySlots_givenMoreSpecializationsWithoutASlotThanClasses_leavesTheOtherClassesAlone(): void
    {
        // Arrange - two warriors and a mage, whose shared class was stored once
        $warrior                = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $mage                   = $this->findClass(CharacterClass::CHARACTER_CLASS_MAGE);
        $frost                  = $this->findSpecialization($mage);
        [$firstSpec, $nextSpec] = CharacterClassSpecialization::query()->where('character_class_id', $warrior->id)->orderBy('id')->limit(2)->get()->all();
        $route                  = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$warrior->id, null], [$mage->id, null]], [[$firstSpec->id, null], [$nextSpec->id, null], [$frost->id, null]], []);

            // Act
            $partySlots = $route->getPartySlots();

            // Assert
            $this->assertSame([
                [$warrior->id, $firstSpec->id, null],
                [$mage->id, $frost->id, null],
                [null, $nextSpec->id, null],
            ], $this->ids($partySlots));
        } finally {
            $route->delete();
        }
    }

    #[Test]
    public function getPartySlots_givenRowsWithASlot_matchesTheRowsBySlot(): void
    {
        // Arrange - the rows are not in slot order
        $mage    = $this->findClass(CharacterClass::CHARACTER_CLASS_MAGE);
        $warrior = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $frost   = $this->findSpecialization($mage);
        $orc     = $this->findRace(CharacterRace::CHARACTER_RACE_ORC);
        $route   = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$mage->id, 3], [$warrior->id, 1]], [[$frost->id, 3]], [[$orc->id, 1]]);

            // Act
            $partySlots = $route->getPartySlots();

            // Assert
            $this->assertSame([
                [null, null, null],
                [$warrior->id, null, $orc->id],
                [null, null, null],
                [$mage->id, $frost->id, null],
            ], $this->ids($partySlots));
        } finally {
            $route->delete();
        }
    }

    #[Test]
    public function getSetupAttribute_givenAGapInTheParty_keysEveryValueByItsSlot(): void
    {
        // Arrange - the front-end looks up the class and race of a specialization by its key
        $mage    = $this->findClass(CharacterClass::CHARACTER_CLASS_MAGE);
        $warrior = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $frost   = $this->findSpecialization($mage);
        $orc     = $this->findRace(CharacterRace::CHARACTER_RACE_ORC);
        $route   = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$warrior->id, 0], [$mage->id, 2]], [[$frost->id, 2]], [[$orc->id, 2]]);

            // Act
            $setup = $route->setup;

            // Assert
            $this->assertSame([0 => $warrior->id, 2 => $mage->id], $setup['classes']->map(static fn(CharacterClass $characterClass): int => $characterClass->id)->all());
            $this->assertSame([2 => $frost->id], $setup['specializations']->map(static fn(CharacterClassSpecialization $specialization): int => $specialization->id)->all());
            $this->assertSame([2 => $orc->id], $setup['races']->map(static fn(CharacterRace $characterRace): int => $characterRace->id)->all());
        } finally {
            $route->delete();
        }
    }

    #[Test]
    public function compositionForm_givenAGapInTheParty_loadsEveryValueIntoItsOwnSlot(): void
    {
        // Arrange
        $mage    = $this->findClass(CharacterClass::CHARACTER_CLASS_MAGE);
        $warrior = $this->findClass(CharacterClass::CHARACTER_CLASS_WARRIOR);
        $frost   = $this->findSpecialization($mage);
        $orc     = $this->findRace(CharacterRace::CHARACTER_RACE_ORC);
        $route   = DungeonRoute::factory()->create();

        try {
            $this->insertParty($route, [[$warrior->id, 0], [$mage->id, 2]], [[$frost->id, 2]], [[$orc->id, 2]]);

            // Act - the form pushes its script to a section, which a wrapping view has to yield
            view('common.group.composition', ['dungeonroute' => $route])->render(static function ($view) use (&$scripts): void {
                $scripts = $view->getFactory()->yieldContent('scripts');
            });

            // Assert
            $this->assertTrue(preg_match("/'common\\/group\\/composition', (\\{.*\\})\\);/", (string)$scripts, $matches) === 1);
            $defaults = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['defaults'];
            $this->assertSame([$warrior->id, 0, $mage->id], array_column($defaults['classes'], 'id'));
            $this->assertSame([0, 0, $frost->id], array_column($defaults['specializations'], 'id'));
            $this->assertSame([0, 0, $orc->id], array_column($defaults['races'], 'id'));
        } finally {
            $route->delete();
        }
    }

    private function findClass(string $key): CharacterClass
    {
        return CharacterClass::query()->where('key', $key)->firstOrFail();
    }

    private function findSpecialization(CharacterClass $characterClass): CharacterClassSpecialization
    {
        return CharacterClassSpecialization::query()->where('character_class_id', $characterClass->id)->firstOrFail();
    }

    private function findRace(string $key): CharacterRace
    {
        return CharacterRace::query()->where('key', $key)->firstOrFail();
    }

    /**
     * @param list<array{int, int|null}> $classes         id and slot, for each of the three
     * @param list<array{int, int|null}> $specializations
     * @param list<array{int, int|null}> $races
     */
    private function insertParty(DungeonRoute $route, array $classes, array $specializations, array $races): void
    {
        foreach ($classes as [$id, $slot]) {
            DungeonRoutePlayerClass::create(['dungeon_route_id' => $route->id, 'character_class_id' => $id, 'slot' => $slot]);
        }
        foreach ($specializations as [$id, $slot]) {
            DungeonRoutePlayerSpecialization::create(['dungeon_route_id' => $route->id, 'character_class_specialization_id' => $id, 'slot' => $slot]);
        }
        foreach ($races as [$id, $slot]) {
            DungeonRoutePlayerRace::create(['dungeon_route_id' => $route->id, 'character_race_id' => $id, 'slot' => $slot]);
        }
    }

    /**
     * @param  Collection<int, array{class: CharacterClass|null, specialization: CharacterClassSpecialization|null, race: CharacterRace|null}> $partySlots
     * @return list<array{int|null, int|null, int|null}>
     */
    private function ids(Collection $partySlots): array
    {
        return array_values($partySlots->map(static fn(array $slot): array => [
            $slot['class']?->id,
            $slot['specialization']?->id,
            $slot['race']?->id,
        ])->all());
    }
}
