<?php

namespace App\Repositories\Database\Dtos;

/**
 * The highest key a user timed in one dungeon and season with the character they show publicly, and where to check it.
 */
readonly class PublicCharacterTimedRun
{
    public function __construct(
        public int    $keyLevel,
        public string $raiderIOProfileUrl,
    ) {
    }

    /**
     * @return string Differs whenever a card that shows this run looks different.
     */
    public function getCardVariant(): string
    {
        return sprintf('%d %s', $this->keyLevel, $this->raiderIOProfileUrl);
    }

    /**
     * @return array{key_level: int, character_url: string}
     */
    public function toArray(): array
    {
        return [
            'key_level'     => $this->keyLevel,
            'character_url' => $this->raiderIOProfileUrl,
        ];
    }
}
