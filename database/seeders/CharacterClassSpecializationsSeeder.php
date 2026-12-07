<?php

namespace Database\Seeders;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use Exception;
use Illuminate\Database\Seeder;

class CharacterClassSpecializationsSeeder extends Seeder implements TableSeederInterface
{
    /**
     * @throws Exception
     */
    public function run(): void
    {
        /** @var array<string, int> $characterClassIds */
        $characterClassIds = CharacterClass::all()->pluck('id', 'key')->all();

        // @formatter:off
        $characterClassSpecializationsAttributes = [
            [
                'key'                => 'blood',
                'name'               => 'specializations.death_knight.blood',
                'specialization_id'  => 250,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT],
            ],
            [
                'key'                => 'frost',
                'name'               => 'specializations.death_knight.frost',
                'specialization_id'  => 251,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT],
            ],
            [
                'key'                => 'unholy',
                'name'               => 'specializations.death_knight.unholy',
                'specialization_id'  => 252,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEATH_KNIGHT],
            ],
            [
                'key'                => 'havoc',
                'name'               => 'specializations.demon_hunter.havoc',
                'specialization_id'  => 577,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEMON_HUNTER],
            ],
            [
                'key'                => 'vengeance',
                'name'               => 'specializations.demon_hunter.vengeance',
                'specialization_id'  => 581,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEMON_HUNTER],
            ],
            [
                'key'                => 'balance',
                'name'               => 'specializations.druid.balance',
                'specialization_id'  => 102,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DRUID],
            ],
            [
                'key'                => 'feral',
                'name'               => 'specializations.druid.feral',
                'specialization_id'  => 103,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DRUID],
            ],
            [
                'key'                => 'guardian',
                'name'               => 'specializations.druid.guardian',
                'specialization_id'  => 104,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DRUID],
            ],
            [
                'key'                => 'restoration',
                'name'               => 'specializations.druid.restoration',
                'specialization_id'  => 105,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DRUID],
            ],
            [
                'key'                => 'devastation',
                'name'               => 'specializations.evoker.devastation',
                'specialization_id'  => 1467,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_EVOKER],
            ],
            [
                'key'                => 'preservation',
                'name'               => 'specializations.evoker.preservation',
                'specialization_id'  => 1468,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_EVOKER],
            ],
            [
                'key'                => 'augmentation',
                'name'               => 'specializations.evoker.augmentation',
                'specialization_id'  => 1473,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_EVOKER],
            ],
            [
                'key'                => 'beast_mastery',
                'name'               => 'specializations.hunter.beast_mastery',
                'specialization_id'  => 253,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_HUNTER],
            ],
            [
                'key'                => 'marksmanship',
                'name'               => 'specializations.hunter.marksmanship',
                'specialization_id'  => 254,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_HUNTER],
            ],
            [
                'key'                => 'survival',
                'name'               => 'specializations.hunter.survival',
                'specialization_id'  => 255,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_HUNTER],
            ],
            [
                'key'                => 'arcane',
                'name'               => 'specializations.mage.arcane',
                'specialization_id'  => 62,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MAGE],
            ],
            [
                'key'                => 'fire',
                'name'               => 'specializations.mage.fire',
                'specialization_id'  => 63,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MAGE],
            ],
            [
                'key'                => 'frost',
                'name'               => 'specializations.mage.frost',
                'specialization_id'  => 64,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MAGE],
            ],
            [
                'key'                => 'brewmaster',
                'name'               => 'specializations.monk.brewmaster',
                'specialization_id'  => 268,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MONK],
            ],
            [
                'key'                => 'mistweaver',
                'name'               => 'specializations.monk.mistweaver',
                'specialization_id'  => 270,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MONK],
            ],
            [
                'key'                => 'windwalker',
                'name'               => 'specializations.monk.windwalker',
                'specialization_id'  => 269,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_MONK],
            ],
            [
                'key'                => 'holy',
                'name'               => 'specializations.paladin.holy',
                'specialization_id'  => 65,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PALADIN],
            ],
            [
                'key'                => 'protection',
                'name'               => 'specializations.paladin.protection',
                'specialization_id'  => 66,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PALADIN],
            ],
            [
                'key'                => 'retribution',
                'name'               => 'specializations.paladin.retribution',
                'specialization_id'  => 70,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PALADIN],
            ],
            [
                'key'                => 'discipline',
                'name'               => 'specializations.priest.discipline',
                'specialization_id'  => 256,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PRIEST],
            ],
            [
                'key'                => 'holy',
                'name'               => 'specializations.priest.holy',
                'specialization_id'  => 257,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PRIEST],
            ],
            [
                'key'                => 'shadow',
                'name'               => 'specializations.priest.shadow',
                'specialization_id'  => 258,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_PRIEST],
            ],
            [
                'key'                => 'assassination',
                'name'               => 'specializations.rogue.assassination',
                'specialization_id'  => 259,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_ROGUE],
            ],
            [
                'key'                => 'outlaw',
                'name'               => 'specializations.rogue.outlaw',
                'specialization_id'  => 260,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_ROGUE],
            ],
            [
                'key'                => 'subtlety',
                'name'               => 'specializations.rogue.subtlety',
                'specialization_id'  => 261,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_ROGUE],
            ],
            [
                'key'                => 'elemental',
                'name'               => 'specializations.shaman.elemental',
                'specialization_id'  => 262,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_SHAMAN],
            ],
            [
                'key'                => 'enhancement',
                'name'               => 'specializations.shaman.enhancement',
                'specialization_id'  => 263,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_SHAMAN],
            ],
            [
                'key'                => 'restoration',
                'name'               => 'specializations.shaman.restoration',
                'specialization_id'  => 264,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_SHAMAN],
            ],
            [
                'key'                => 'affliction',
                'name'               => 'specializations.warlock.affliction',
                'specialization_id'  => 265,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARLOCK],
            ],
            [
                'key'                => 'demonology',
                'name'               => 'specializations.warlock.demonology',
                'specialization_id'  => 266,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARLOCK],
            ],
            [
                'key'                => 'destruction',
                'name'               => 'specializations.warlock.destruction',
                'specialization_id'  => 267,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARLOCK],
            ],
            [
                'key'                => 'arms',
                'name'               => 'specializations.warrior.arms',
                'specialization_id'  => 71,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARRIOR],
            ],
            [
                'key'                => 'fury',
                'name'               => 'specializations.warrior.fury',
                'specialization_id'  => 72,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARRIOR],
            ],
            [
                'key'                => 'protection',
                'name'               => 'specializations.warrior.protection',
                'specialization_id'  => 73,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_WARRIOR],
            ],
            [
                'key'                => 'devourer',
                'name'               => 'specializations.demon_hunter.devourer',
                'specialization_id'  => 1480,
                'character_class_id' => $characterClassIds[CharacterClass::CHARACTER_CLASS_DEMON_HUNTER],
            ],
        ];
        // @formatter:on

        CharacterClassSpecialization::from(DatabaseSeeder::getTempTableName(CharacterClassSpecialization::class))
            ->insert($characterClassSpecializationsAttributes);
    }

    public static function getAffectedModelClasses(): array
    {
        return [
            CharacterClassSpecialization::class,
        ];
    }

    /**
     * @return array<int, string>|null
     */
    public static function getAffectedEnvironments(): ?array
    {
        // All environments
        return null;
    }
}
