<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\FloorUnion\FloorUnionChangedEvent;
use App\Events\Models\FloorUnion\FloorUnionDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Floor\FloorUnion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<FloorUnion>
 */
class FloorUnionHandler extends AbstractMapObjectHandler
{
    public function getModelClass(): string
    {
        return FloorUnion::class;
    }

    /**
     * A floor union positions a floor onto the facade floor - its own lat/lng is a facade coordinate and must be stored
     * exactly as it came in.
     */
    #[Override]
    public function convertsFacadeCoordinates(): bool
    {
        return false;
    }

    #[Override]
    public function logsMappingChange(?Model $beforeMapObject, ?Model $afterMapObject): bool
    {
        return false;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new FloorUnionChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new FloorUnionDeletedEvent($context, $user, $mapObject);
    }
}
