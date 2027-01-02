<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Npc\NpcCharacteristic;
use App\Repositories\BaseRepositoryInterface;
use Closure;
use Illuminate\Support\Collection;

/**
 * @method NpcCharacteristic                  create(array<string, mixed> $attributes)
 * @method NpcCharacteristic|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcCharacteristic                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcCharacteristic                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                               save(NpcCharacteristic $model)
 * @method bool                               update(NpcCharacteristic $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                               delete(NpcCharacteristic $model)
 * @method Collection<int, NpcCharacteristic> all()
 * @method bool                               exists(array<int, string> $columns)
 */
interface NpcCharacteristicRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Gives an NPC a characteristic, unless it has it already.
     */
    public function firstOrCreateLink(int $npcId, int $characteristicId): NpcCharacteristic;

    /**
     * The number of characteristics of the NPCs in any of the dungeons.
     *
     * @param Collection<int, int> $dungeonIds
     */
    public function countInDungeons(Collection $dungeonIds): int;

    /**
     * Walks the characteristics of the NPCs in any of the dungeons, by id.
     *
     * @param Collection<int, int>                              $dungeonIds
     * @param Closure(Collection<int, NpcCharacteristic>): void $callback
     */
    public function chunkInDungeons(Collection $dungeonIds, int $chunkSize, Closure $callback): void;

    /**
     * Deletes one row, provided it still belongs to the NPC it was read with.
     *
     * @return int The number of rows deleted
     */
    public function deleteByIdAndNpcId(int $id, int $npcId): int;

    /**
     * Re-point every characteristic row from one NPC id to another. A characteristic the new id already has keeps its
     * row there, and the old id's row goes.
     *
     * @return int The number of rows updated
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;
}
