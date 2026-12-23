<?php

namespace App\Service\BattleNet\Dtos;

/**
 * A character, or a whole list of them, that Blizzard returned in a form we cannot read or with a class or race we do
 * not know. It still exists, so its absence from the characters says nothing.
 */
readonly class SkippedCharacter
{
    /**
     * @param string      $region              GameServerRegion::*
     * @param string|null $realmSlug           Null when it could not be read
     * @param int|null    $blizzardCharacterId Null when it could not be read
     */
    public function __construct(
        public string  $region,
        public ?string $realmSlug = null,
        public ?int    $blizzardCharacterId = null,
    ) {
    }

    /** Without the realm or the id it can be any character of the region. */
    public function isIdentified(): bool
    {
        return $this->realmSlug !== null && $this->blizzardCharacterId !== null;
    }
}
