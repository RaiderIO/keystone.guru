<?php

namespace App\Service\DungeonTransport\Dtos;

use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;

/**
 * Where clicking a cross-dungeon transport on an explore page leads.
 */
class DungeonTransportNavigation
{
    /**
     * @param GameVersion           $gameVersion The game version to open the dungeon in.
     * @param Dungeon               $dungeon     The dungeon to open.
     * @param DungeonTransport|null $partner     The transport to land on, or null for the dungeon's default floor.
     * @param Floor|null            $facadeFloor The facade floor of the target's current mapping version, or null when it shows none.
     */
    public function __construct(
        public readonly GameVersion       $gameVersion,
        public readonly Dungeon           $dungeon,
        public readonly ?DungeonTransport $partner,
        public readonly ?Floor            $facadeFloor,
    ) {
    }

    /**
     * @param MapFacadeStyle $mapFacadeStyle A facade viewer lands on the facade floor, where the partner is drawn at its
     *                                       facade location.
     */
    public function getUrl(MapFacadeStyle $mapFacadeStyle): string
    {
        if ($this->partner === null) {
            return route('dungeon.explore.gameversion.view', [
                'gameVersion' => $this->gameVersion,
                'dungeon'     => $this->dungeon,
            ]);
        }

        $floor = $mapFacadeStyle === MapFacadeStyle::Facade && $this->facadeFloor !== null ?
            $this->facadeFloor :
            $this->partner->floor;

        return route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => $this->gameVersion,
            'dungeon'     => $this->dungeon,
            'floorIndex'  => $floor->index,
            'transport'   => $this->partner->id,
        ]);
    }
}
