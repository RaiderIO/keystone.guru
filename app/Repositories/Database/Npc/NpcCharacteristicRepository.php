<?php

namespace App\Repositories\Database\Npc;

use App\Models\Npc\NpcCharacteristic;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class NpcCharacteristicRepository extends DatabaseRepository implements NpcCharacteristicRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NpcCharacteristic::class);
    }

    public function firstOrCreateLink(int $npcId, int $characteristicId): NpcCharacteristic
    {
        return NpcCharacteristic::firstOrCreate([
            'npc_id'            => $npcId,
            'characteristic_id' => $characteristicId,
        ]);
    }

    public function countInDungeons(Collection $dungeonIds): int
    {
        return $this->inDungeons($dungeonIds)->count();
    }

    public function chunkInDungeons(Collection $dungeonIds, int $chunkSize, Closure $callback): void
    {
        $this->inDungeons($dungeonIds)->chunkById($chunkSize, $callback);
    }

    public function deleteByIdAndNpcId(int $id, int $npcId): int
    {
        return NpcCharacteristic::query()
            ->whereKey($id)
            ->where('npc_id', $npcId)
            ->toBase()
            ->delete();
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        if ($oldNpcId === $newNpcId) {
            return 0;
        }

        NpcCharacteristic::query()
            ->where('npc_id', $oldNpcId)
            ->whereIn('characteristic_id', NpcCharacteristic::query()->where('npc_id', $newNpcId)->pluck('characteristic_id'))
            ->delete();

        return NpcCharacteristic::query()->where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
    }

    /**
     * @param  Collection<int, int>       $dungeonIds
     * @return Builder<NpcCharacteristic>
     */
    private function inDungeons(Collection $dungeonIds): Builder
    {
        return NpcCharacteristic::query()
            ->whereIn('npc_id', static function ($q) use ($dungeonIds): void {
                $q->select('npc_id')->from('npc_dungeons')->whereIn('dungeon_id', $dungeonIds);
            });
    }
}
