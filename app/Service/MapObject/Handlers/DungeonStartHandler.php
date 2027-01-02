<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\DungeonStart\DungeonStartChangedEvent;
use App\Events\Models\DungeonStart\DungeonStartDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\DungeonStart;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<DungeonStart>
 */
class DungeonStartHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return DungeonStart::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new DungeonStartChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new DungeonStartDeletedEvent($context, $user, $mapObject);
    }
}
