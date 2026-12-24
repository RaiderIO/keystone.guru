<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\CharacterClass;
use App\Models\CharacterRace;
use App\Models\Faction;
use Database\Seeders\CharacterRacesSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CharacterRace')]
#[Group(Tier::FULL)]
final class CharacterRacesSeederTest extends PublicTestCase
{
    /** dungeon_route_player_races refers to these ids: a race that is on the site never gets another one */
    private const array RACE_IDS_BY_KEY = [
        CharacterRace::CHARACTER_RACE_HUMAN               => 1,
        CharacterRace::CHARACTER_RACE_DWARF               => 2,
        CharacterRace::CHARACTER_RACE_NIGHT_ELF           => 3,
        CharacterRace::CHARACTER_RACE_GNOME               => 4,
        CharacterRace::CHARACTER_RACE_DRAENEI             => 5,
        CharacterRace::CHARACTER_RACE_WORGEN              => 6,
        CharacterRace::CHARACTER_RACE_PANDAREN_ALLIANCE   => 7,
        CharacterRace::CHARACTER_RACE_VOID_ELF            => 8,
        CharacterRace::CHARACTER_RACE_LIGHTFORGED_DRAENEI => 9,
        CharacterRace::CHARACTER_RACE_DARK_IRON_DWARF     => 10,
        CharacterRace::CHARACTER_RACE_DRACTHYR_ALLIANCE   => 11,
        CharacterRace::CHARACTER_RACE_ORC                 => 12,
        CharacterRace::CHARACTER_RACE_UNDEAD              => 13,
        CharacterRace::CHARACTER_RACE_TAUREN              => 14,
        CharacterRace::CHARACTER_RACE_TROLL               => 15,
        CharacterRace::CHARACTER_RACE_BLOOD_ELF           => 16,
        CharacterRace::CHARACTER_RACE_GOBLIN              => 17,
        CharacterRace::CHARACTER_RACE_PANDAREN_HORDE      => 18,
        CharacterRace::CHARACTER_RACE_NIGHTBORNE          => 19,
        CharacterRace::CHARACTER_RACE_HIGHMOUNTAIN_TAUREN => 20,
        CharacterRace::CHARACTER_RACE_MAGHAR_ORC          => 21,
        CharacterRace::CHARACTER_RACE_DRACTHYR_HORDE      => 22,
        CharacterRace::CHARACTER_RACE_KUL_TIRAN_HUMAN     => 23,
        CharacterRace::CHARACTER_RACE_ZANDALARI_TROLL     => 24,
        CharacterRace::CHARACTER_RACE_MECHAGNOME          => 25,
        CharacterRace::CHARACTER_RACE_VULPERA             => 26,
        CharacterRace::CHARACTER_RACE_EARTHEN_ALLIANCE    => 27,
        CharacterRace::CHARACTER_RACE_EARTHEN_HORDE       => 28,
        CharacterRace::CHARACTER_RACE_HARANIR_ALLIANCE    => 29,
        CharacterRace::CHARACTER_RACE_HARANIR_HORDE       => 30,
    ];

    #[Test]
    public function run_givenAnEmptyTable_givesEveryRaceItsPermanentId(): void
    {
        // Arrange
        $tempTable = DatabaseSeeder::getTempTableName(CharacterRace::class);
        DB::statement(sprintf('DROP TABLE IF EXISTS %s;', $tempTable));
        DB::statement(sprintf('CREATE TABLE %s LIKE %s;', $tempTable, (new CharacterRace())->getTable()));

        try {
            // Act
            (new CharacterRacesSeeder())->run();

            // Assert
            $this->assertSame(self::RACE_IDS_BY_KEY, DB::table($tempTable)->orderBy('id')->pluck('id', 'key')->all());
        } finally {
            DB::statement(sprintf('DROP TABLE IF EXISTS %s;', $tempTable));
        }
    }

    #[Test]
    #[DataProvider('classes_givenHaranir_DataProvider')]
    public function classes_givenHaranir_returnsTheClassesBlizzardAllows(string $raceKey, string $factionKey): void
    {
        // Act
        $race = CharacterRace::query()->with(['faction', 'classes'])->where('key', $raceKey)->firstOrFail();

        // Assert
        $this->assertSame($factionKey, $race->faction->key);
        $this->assertEqualsCanonicalizing([
            CharacterClass::CHARACTER_CLASS_DRUID,
            CharacterClass::CHARACTER_CLASS_HUNTER,
            CharacterClass::CHARACTER_CLASS_MAGE,
            CharacterClass::CHARACTER_CLASS_MONK,
            CharacterClass::CHARACTER_CLASS_PRIEST,
            CharacterClass::CHARACTER_CLASS_ROGUE,
            CharacterClass::CHARACTER_CLASS_SHAMAN,
            CharacterClass::CHARACTER_CLASS_WARLOCK,
            CharacterClass::CHARACTER_CLASS_WARRIOR,
        ], $race->classes->pluck('key')->all());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function classes_givenHaranir_DataProvider(): array
    {
        return [
            'alliance' => [CharacterRace::CHARACTER_RACE_HARANIR_ALLIANCE, Faction::FACTION_ALLIANCE],
            'horde'    => [CharacterRace::CHARACTER_RACE_HARANIR_HORDE, Faction::FACTION_HORDE],
        ];
    }
}
