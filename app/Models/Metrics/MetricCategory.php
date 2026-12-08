<?php

namespace App\Models\Metrics;

enum MetricCategory: int
{
    case DungeonRouteMdtCopy = 1;
    /** Nothing writes this case; stored rows still carry it, with the request path as their tag. */
    case ApiCall = 10;
}
