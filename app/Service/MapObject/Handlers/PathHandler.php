<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Events\Models\Path\PathChangedEvent;
use App\Events\Models\Path\PathDeletedEvent;
use App\Models\Path;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<Path>
 */
class PathHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return Path::class;
    }

    #[Override]
    public function afterSave(Model $mapObject, ?Model $beforeMapObject, array $data): void
    {
        $mapObject->setLinkedAwakenedObeliskByMapIconId($data['linked_awakened_obelisk_id'] ?? null);
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new PathChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new PathDeletedEvent($context, $user, $mapObject);
    }
}
