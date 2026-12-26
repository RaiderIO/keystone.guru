<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\CharacterRaceClassCoupling;
use Database\Seeders\CharacterRaceClassesSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CharacterRace')]
final class CharacterRaceClassesSeederTest extends PublicTestCase
{
    /**
     * @param array<int, string> $expectedClassKeys
     */
    #[Test]
    #[DataProvider('run_givenRace_DataProvider')]
    public function run_givenRace_seedsTheClassesBlizzardAllows(string $raceKey, array $expectedClassKeys): void
    {
        // Arrange
        $tempTable = DatabaseSeeder::getTempTableName(CharacterRaceClassCoupling::class);
        DB::statement(sprintf('DROP TABLE IF EXISTS %s;', $tempTable));
        DB::statement(sprintf('CREATE TABLE %s LIKE %s;', $tempTable, (new CharacterRaceClassCoupling())->getTable()));

        try {
            // Act
            (new CharacterRaceClassesSeeder())->run();

            // Assert
            $classIds = DB::table($tempTable)
                ->where('character_race_id', CharacterRace::query()->where('key', $raceKey)->firstOrFail()->id)
                ->pluck('character_class_id');

            $this->assertEqualsCanonicalizing(
                $expectedClassKeys,
                $classIds->map(static fn(int $id): string => CharacterClass::query()->findOrFail($id)->key)->all(),
            );
        } finally {
            DB::statement(sprintf('DROP TABLE IF EXISTS %s;', $tempTable));
        }
    }

    /**
     * @return array<string, array{string, array<int, string>}>
     */
    public static function run_givenRace_DataProvider(): array
    {
        $dracthyrClasses = [
            CharacterClass::CHARACTER_CLASS_WARRIOR,
            CharacterClass::CHARACTER_CLASS_HUNTER,
            CharacterClass::CHARACTER_CLASS_MAGE,
            CharacterClass::CHARACTER_CLASS_PRIEST,
            CharacterClass::CHARACTER_CLASS_ROGUE,
            CharacterClass::CHARACTER_CLASS_WARLOCK,
            CharacterClass::CHARACTER_CLASS_EVOKER,
        ];

        return [
            'void elf, demon hunter included' => [
                CharacterRace::CHARACTER_RACE_VOID_ELF,
                [
                    CharacterClass::CHARACTER_CLASS_WARRIOR,
                    CharacterClass::CHARACTER_CLASS_HUNTER,
                    CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT,
                    CharacterClass::CHARACTER_CLASS_MAGE,
                    CharacterClass::CHARACTER_CLASS_PRIEST,
                    CharacterClass::CHARACTER_CLASS_MONK,
                    CharacterClass::CHARACTER_CLASS_ROGUE,
                    CharacterClass::CHARACTER_CLASS_WARLOCK,
                    CharacterClass::CHARACTER_CLASS_DEMON_HUNTER,
                ],
            ],
            'tauren, mage included' => [
                CharacterRace::CHARACTER_RACE_TAUREN,
                [
                    CharacterClass::CHARACTER_CLASS_WARRIOR,
                    CharacterClass::CHARACTER_CLASS_HUNTER,
                    CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT,
                    CharacterClass::CHARACTER_CLASS_MAGE,
                    CharacterClass::CHARACTER_CLASS_PRIEST,
                    CharacterClass::CHARACTER_CLASS_MONK,
                    CharacterClass::CHARACTER_CLASS_ROGUE,
                    CharacterClass::CHARACTER_CLASS_WARLOCK,
                    CharacterClass::CHARACTER_CLASS_SHAMAN,
                    CharacterClass::CHARACTER_CLASS_PALADIN,
                    CharacterClass::CHARACTER_CLASS_DRUID,
                ],
            ],
            'alliance dracthyr' => [CharacterRace::CHARACTER_RACE_DRACTHYR_ALLIANCE, $dracthyrClasses],
            'horde dracthyr'    => [CharacterRace::CHARACTER_RACE_DRACTHYR_HORDE, $dracthyrClasses],
            'gnome, no druid'   => [
                CharacterRace::CHARACTER_RACE_GNOME,
                [
                    CharacterClass::CHARACTER_CLASS_WARRIOR,
                    CharacterClass::CHARACTER_CLASS_HUNTER,
                    CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT,
                    CharacterClass::CHARACTER_CLASS_MAGE,
                    CharacterClass::CHARACTER_CLASS_PRIEST,
                    CharacterClass::CHARACTER_CLASS_MONK,
                    CharacterClass::CHARACTER_CLASS_ROGUE,
                    CharacterClass::CHARACTER_CLASS_WARLOCK,
                ],
            ],
        ];
    }
}
