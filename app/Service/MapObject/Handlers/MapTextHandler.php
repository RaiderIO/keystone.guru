<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\MapText\MapTextChangedEvent;
use App\Events\Models\MapText\MapTextDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<MapText>
 */
class MapTextHandler extends AbstractMapObjectHandler
{
    public function __construct(private readonly CoordinatesServiceInterface $coordinatesService)
    {
    }

    public function getModelClass(): string
    {
        return MapText::class;
    }

    #[Override]
    public function addFacadeAttributes(Model $mapObject, MappingVersion $mappingVersion): void
    {
        $mapObject->addFontScale($this->coordinatesService, $mappingVersion);
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new MapTextChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new MapTextDeletedEvent($context, $user, $mapObject);
    }
}
