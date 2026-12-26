<?php

namespace App\Service\RaiderIO\Dtos;

/**
 * The Mythic+ score of a character in one season, above zero, and the color Raider.IO shows it in.
 */
readonly class CharacterScore
{
    /**
     * @param string $color As #rrggbb
     */
    public function __construct(
        public float  $score,
        public string $color,
    ) {
    }
}
