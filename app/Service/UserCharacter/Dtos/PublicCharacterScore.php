<?php

namespace App\Service\UserCharacter\Dtos;

/**
 * The Raider.IO Mythic+ score to show for the character a user shows publicly, in Raider.IO's color, and where to check
 * it.
 */
readonly class PublicCharacterScore
{
    /**
     * @param string $color              As #rrggbb
     * @param bool   $isOfPreviousSeason Whether it is the score of the season before the current one
     */
    public function __construct(
        public float  $score,
        public string $color,
        public string $raiderIOProfileUrl,
        public bool   $isOfPreviousSeason,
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
        return sprintf('%d %s %s %d', $this->getRoundedScore(), $this->color, $this->raiderIOProfileUrl, (int)$this->isOfPreviousSeason);
    }
}
