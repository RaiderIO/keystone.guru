<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\MapIcon\MapIconChangedEvent;
use App\Events\Models\MapIcon\MapIconDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<MapIcon>
 */
class MapIconHandler extends AbstractMapObjectHandler
{
    public function __construct(private readonly CoordinatesServiceInterface $coordinatesService)
    {
    }

    public function getModelClass(): string
    {
        return MapIcon::class;
    }

    #[Override]
    public function prepareData(array $data, ?MappingVersion $mappingVersion): array
    {
        // The team is only assigned once the icon is saved
        $data['team_id'] = null;

        return $data;
    }

    #[Override]
    public function afterSave(Model $mapObject, ?Model $beforeMapObject, array $data): void
    {
        $teamId = $data['team_id'] ?? null;
        if ($teamId !== null) {
            $mapObject->update([
                'team_id'          => $teamId,
                'dungeon_route_id' => null,
            ]);
        }

        // Set or unset the linked awakened obelisks now that we have an ID
        $mapObject->setLinkedAwakenedObeliskByMapIconId($data['linked_awakened_obelisk_id'] ?? null);
    }

    #[Override]
    public function logsMappingChange(?Model $beforeMapObject, ?Model $afterMapObject): bool
    {
        // An icon that is shared with a team has no route either, so only its mapping version tells it is part of the mapping
        return $beforeMapObject?->mapping_version_id !== null || $afterMapObject?->mapping_version_id !== null;
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new MapIconChangedEvent($this->coordinatesService, $context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new MapIconDeletedEvent($context, $user, $mapObject);
    }
}
