<?php

namespace App\Service\BattleNet\Dtos;

/** One World of Warcraft character of a Battle.net account. */
readonly class AccountCharacter
{
    /**
     * @param string $region              GameServerRegion::*
     * @param int    $blizzardCharacterId Unique within the region only
     * @param int    $characterClassId    CharacterClass::$id, not the Blizzard class id
     * @param int    $characterRaceId     CharacterRace::$id, not the Blizzard race id
     */
    public function __construct(
        public string $region,
        public int    $blizzardCharacterId,
        public string $name,
        public string $realmSlug,
        public string $realmName,
        public int    $characterClassId,
        public int    $characterRaceId,
        public int    $factionId,
        public int    $level,
    ) {
    }
}
