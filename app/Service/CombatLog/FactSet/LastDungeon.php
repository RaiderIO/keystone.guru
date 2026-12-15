<?php

namespace App\Service\CombatLog\FactSet;

/**
 * The dungeon of a combat log's last line that set one, with the PROJECT_ID in force on that line: the log's game
 * version resolves from it.
 */
final readonly class LastDungeon
{
    public function __construct(
        public int  $dungeonId,
        public ?int $projectId,
    ) {
    }

    /**
     * @param array<string, mixed> $lastDungeon as the FactSet schema validated it
     */
    public static function fromArray(array $lastDungeon): self
    {
        return new self($lastDungeon['dungeon_id'], $lastDungeon['project_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'project_id' => $this->projectId,
        ];
    }
}
