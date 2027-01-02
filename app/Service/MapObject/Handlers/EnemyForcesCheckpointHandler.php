<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\EnemyForcesCheckpoint\EnemyForcesCheckpointChangedEvent;
use App\Events\Models\EnemyForcesCheckpoint\EnemyForcesCheckpointDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\EnemyForcesCheckpoint;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractMapObjectHandler<EnemyForcesCheckpoint>
 */
class EnemyForcesCheckpointHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return EnemyForcesCheckpoint::class;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new EnemyForcesCheckpointChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new EnemyForcesCheckpointDeletedEvent($context, $user, $mapObject);
    }
}
