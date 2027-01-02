<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\EnemyPack\EnemyPackChangedEvent;
use App\Events\Models\EnemyPack\EnemyPackDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\EnemyPack;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<EnemyPack>
 */
class EnemyPackHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return EnemyPack::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new EnemyPackChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new EnemyPackDeletedEvent($context, $user, $mapObject);
    }
}
