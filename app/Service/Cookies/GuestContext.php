<?php

namespace App\Service\Cookies;

/**
 * The game version and dungeon a visitor last chose, as carried by their cookies. The request layer builds one per
 * request from the cookies and writes back whatever changed; anything else passes {@see GuestContext::none()}.
 */
final class GuestContext
{
    public const string GAME_VERSION_COOKIE    = 'game_version';
    public const string DUNGEON_CONTEXT_COOKIE = 'dungeon_context';

    /** @var array<string, string> */
    private array $changedCookies = [];

    public function __construct(
        private ?string $gameVersionKey = null,
        private ?string $dungeonKey = null,
    ) {
    }

    public function getGameVersionKey(): ?string
    {
        return $this->gameVersionKey;
    }

    public function setGameVersionKey(string $gameVersionKey): void
    {
        if ($gameVersionKey !== $this->gameVersionKey) {
            $this->gameVersionKey                            = $gameVersionKey;
            $this->changedCookies[self::GAME_VERSION_COOKIE] = $gameVersionKey;
        }
    }

    public function getDungeonKey(): ?string
    {
        return $this->dungeonKey;
    }

    public function setDungeonKey(string $dungeonKey): void
    {
        if ($dungeonKey !== $this->dungeonKey) {
            $this->dungeonKey                                   = $dungeonKey;
            $this->changedCookies[self::DUNGEON_CONTEXT_COOKIE] = $dungeonKey;
        }
    }

    /**
     * @return array<string, string> Cookie name => value for every value set to something new since construction.
     */
    public function getChangedCookies(): array
    {
        return $this->changedCookies;
    }

    public static function none(): self
    {
        return new self();
    }
}
