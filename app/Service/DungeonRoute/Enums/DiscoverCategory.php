<?php

namespace App\Service\DungeonRoute\Enums;

/**
 * A discover page that lists routes and loads more of them on scroll.
 */
enum DiscoverCategory: string
{
    case Popular = 'popular';
    case New     = 'new';
}
