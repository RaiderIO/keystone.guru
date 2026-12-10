<?php

namespace App\Models\Floor;

/**
 * The direction a floor lies in relative to another: stored on floor couplings, and on a dungeon floor switch marker
 * when the marker overrides its coupling's direction. floor_couplings.direction cannot hold None.
 */
enum FloorCouplingDirection: string
{
    case None  = 'none';
    case Up    = 'up';
    case Down  = 'down';
    case Left  = 'left';
    case Right = 'right';
}
