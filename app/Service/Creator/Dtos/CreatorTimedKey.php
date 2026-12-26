<?php

namespace App\Service\Creator\Dtos;

use App\Models\UserCharacter;

/**
 * The highest key a creator timed this season with the one character they chose to show publicly.
 */
readonly class CreatorTimedKey
{
    public function __construct(
        public int           $keyLevel,
        public UserCharacter $userCharacter,
    ) {
    }
}
