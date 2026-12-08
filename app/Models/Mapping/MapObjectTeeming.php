<?php

namespace App\Models\Mapping;

/**
 * Whether a map object (enemy, enemy pack, enemy patrol) only exists with the Teeming affix (Visible) or only without
 * it (Hidden). A null column means it always exists.
 */
enum MapObjectTeeming: string
{
    case Visible = 'visible';
    case Hidden  = 'hidden';
}
