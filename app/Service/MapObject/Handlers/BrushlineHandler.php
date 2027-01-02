<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\Brushline\BrushlineChangedEvent;
use App\Events\Models\Brushline\BrushlineDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Brushline;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<Brushline>
 */
class BrushlineHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return Brushline::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new BrushlineChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new BrushlineDeletedEvent($context, $user, $mapObject);
    }
}
