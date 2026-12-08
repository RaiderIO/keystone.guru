<?php

namespace App\Models\DungeonRoute;

enum DungeonRouteThumbnailJobStatus: string
{
    case Queued    = 'queued';
    case Completed = 'completed';
    case Expired   = 'expired';
    case Error     = 'error';
}
