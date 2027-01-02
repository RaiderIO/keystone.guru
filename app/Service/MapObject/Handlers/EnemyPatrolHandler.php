<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\EnemyPatrol\EnemyPatrolChangedEvent;
use App\Events\Models\EnemyPatrol\EnemyPatrolDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\EnemyPatrol;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<EnemyPatrol>
 */
class EnemyPatrolHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return EnemyPatrol::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new EnemyPatrolChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new EnemyPatrolDeletedEvent($context, $user, $mapObject);
    }
}
