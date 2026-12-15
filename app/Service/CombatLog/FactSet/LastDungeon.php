<?php

namespace App\Service\CombatLog\FactSet;

/**
 * The dungeon of a combat log's last line that set one, with the PROJECT_ID in force on that line: the log's game
 * version resolves from it.
 *
 * @phpstan-type LastDungeonArray array{dungeon_id: int, project_id: int|null}
 */
final readonly class LastDungeon
{
    public function __construct(
        public int  $dungeonId,
        public ?int $projectId,
    ) {
    }

    /**
     * @param LastDungeonArray $lastDungeon as the FactSet schema validated it
     */
    public static function fromArray(array $lastDungeon): self
    {
        return new self($lastDungeon['dungeon_id'], $lastDungeon['project_id']);
    }

    /**
     * @return LastDungeonArray
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'project_id' => $this->projectId,
        ];
    }
}
