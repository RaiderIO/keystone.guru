<?php

namespace App\Events\Models\Polygon;

use App\Events\Models\ModelDeletedEvent;

class PolygonDeletedEvent extends ModelDeletedEvent
{
    public function broadcastAs(): string
    {
        return 'polygon-deleted';
    }
}
