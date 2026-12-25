<?php

namespace App\Repositories\Database\Npc;

use App\Models\Npc\NpcCharacteristic;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;

class NpcCharacteristicRepository extends DatabaseRepository implements NpcCharacteristicRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NpcCharacteristic::class);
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
}
