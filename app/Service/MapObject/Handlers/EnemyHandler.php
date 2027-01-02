<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\Enemy\EnemyChangedEvent;
use App\Events\Models\Enemy\EnemyDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<Enemy>
 */
class EnemyHandler extends AbstractMapObjectHandler
{
    /** The kill priorities the mapping editor posts for an enemy without one. */
    private const array NO_KILL_PRIORITY = [0, -1];

    public function __construct(private readonly CoordinatesServiceInterface $coordinatesService)
    {
    }

    public function getModelClass(): string
    {
        return Enemy::class;
    }

    #[Override]
    public function prepareData(array $data, ?MappingVersion $mappingVersion): array
    {
        if (array_key_exists('kill_priority', $data)) {
            $killPriority          = (int)$data['kill_priority'];
            $data['kill_priority'] = in_array($killPriority, self::NO_KILL_PRIORITY, true) ? null : $killPriority;
        }

        return $data;
    }

    /**
     * Loads what the admin map reads from a saved enemy, and moves an enemy that changed floors to the same in-game
     * location on its new floor.
     */
    #[Override]
    public function afterSave(Model $mapObject, ?Model $beforeMapObject, array $data): void
    {
        $mapObject->load([
            'npc',
            'npc.enemyForces',
            // The admin map re-assigns the enemy's npc from this response - include what the visuals/tooltips read
            'npc.type',
            'npc.class',
            'npc.npcBolsteringWhitelists',
            'npc.npcHealths',
            'npc.spells',
            'floor',
        ])->makeHidden(['floor']);

        // Perform floor change and move enemy to the correct location on the new floor
        $previousFloor = $beforeMapObject === null || $beforeMapObject->floor_id === $mapObject->floor_id ?
            null : Floor::query()->find($beforeMapObject->floor_id);
        if ($previousFloor !== null) {
            $ingameXY  = $this->coordinatesService->calculateIngameLocationForMapLocation($mapObject->getLatLng()->setFloor($previousFloor));
            $newLatLng = $this->coordinatesService->calculateMapLocationForIngameLocation($ingameXY->setFloor($mapObject->floor));

            $mapObject->update($newLatLng->toArray());
        }

        if ($mapObject->npc !== null) {
            $mapObject->npc->name = __($mapObject->npc->name);
            foreach ($mapObject->npc->spells as $spell) {
                $spell->name           = $spell->getTranslatedName();
                $spell->category       = __($spell->category);
                $spell->cooldown_group = __($spell->cooldown_group);
            }
        }
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new EnemyChangedEvent($this->coordinatesService, $context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new EnemyDeletedEvent($context, $user, $mapObject);
    }
}
