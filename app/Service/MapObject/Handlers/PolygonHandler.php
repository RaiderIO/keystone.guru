<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Events\Models\Polygon\PolygonChangedEvent;
use App\Events\Models\Polygon\PolygonDeletedEvent;
use App\Models\Polygon;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<Polygon>
 */
class PolygonHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return Polygon::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new PolygonChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new PolygonDeletedEvent($context, $user, $mapObject);
    }
}
