<?php

namespace App\Models\Metrics;

enum MetricCategory: int
{
    case DungeonRouteMdtCopy = 1;
    /** Nothing writes this case. */
    case ApiCall = 10;
}
