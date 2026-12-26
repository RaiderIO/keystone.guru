<?php

namespace App\Repositories\Database\Dtos;

/**
 * The Raider.IO Mythic+ score of the character a user shows publicly, in Raider.IO's color, and where to check it.
 */
readonly class PublicCharacterScore
{
    /**
     * @param string $color As #rrggbb
     */
    public function __construct(
        public float  $score,
        public string $color,
        public string $raiderIOProfileUrl,
    ) {
    }

    public function getRoundedScore(): int
    {
        return (int)round($this->score);
    }

    /**
     * @return string Differs whenever a card that shows this score looks different.
     */
    public function getCardVariant(): string
    {
        return sprintf('%d %s %s', $this->getRoundedScore(), $this->color, $this->raiderIOProfileUrl);
    }
}
