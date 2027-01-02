<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\FloorUnionArea\FloorUnionAreaChangedEvent;
use App\Events\Models\FloorUnionArea\FloorUnionAreaDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Floor\FloorUnionArea;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<FloorUnionArea>
 */
class FloorUnionAreaHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return FloorUnionArea::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new FloorUnionAreaChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new FloorUnionAreaDeletedEvent($context, $user, $mapObject);
    }
}
