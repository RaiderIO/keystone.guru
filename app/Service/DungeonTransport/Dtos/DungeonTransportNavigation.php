<?php

namespace App\Service\DungeonTransport\Dtos;

use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\GameVersion\GameVersion;

/**
 * Where clicking a cross-dungeon transport on an explore page leads.
 */
class DungeonTransportNavigation
{
    /**
     * @param GameVersion           $gameVersion The game version to open the dungeon in.
     * @param Dungeon               $dungeon     The dungeon to open.
     * @param DungeonTransport|null $partner     The transport to land on, or null for the dungeon's default floor.
     */
    public function __construct(
        public readonly GameVersion       $gameVersion,
        public readonly Dungeon           $dungeon,
        public readonly ?DungeonTransport $partner,
    ) {
    }

    public function getUrl(): string
    {
        return $this->partner === null ?
            route('dungeon.explore.gameversion.view', [
                'gameVersion' => $this->gameVersion,
                'dungeon'     => $this->dungeon,
            ]) :
            route('dungeon.explore.gameversion.view.floor', [
                'gameVersion' => $this->gameVersion,
                'dungeon'     => $this->dungeon,
                'floorIndex'  => $this->partner->floor->index,
                'transport'   => $this->partner->id,
            ]);
    }
}
