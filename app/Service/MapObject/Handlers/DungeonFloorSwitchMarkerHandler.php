<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerChangedEvent;
use App\Events\Models\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<DungeonFloorSwitchMarker>
 */
class DungeonFloorSwitchMarkerHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return DungeonFloorSwitchMarker::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new DungeonFloorSwitchMarkerChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new DungeonFloorSwitchMarkerDeletedEvent($context, $user, $mapObject);
    }
}
