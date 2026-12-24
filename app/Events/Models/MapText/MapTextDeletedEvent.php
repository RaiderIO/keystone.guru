<?php

namespace App\Events\Models\MapText;

use App\Events\Models\ModelDeletedEvent;

class MapTextDeletedEvent extends ModelDeletedEvent
{
    public function broadcastAs(): string
    {
        return 'maptext-deleted';
    }
}
