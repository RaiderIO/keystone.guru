<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Events\Models\MountableArea\MountableAreaChangedEvent;
use App\Events\Models\MountableArea\MountableAreaDeletedEvent;
use App\Models\MountableArea;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<MountableArea>
 */
class MountableAreaHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return MountableArea::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new MountableAreaChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new MountableAreaDeletedEvent($context, $user, $mapObject);
    }
}
