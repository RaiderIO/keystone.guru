<?php

namespace App\Service\Npc;

use App\Models\Npc\Npc;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NpcService implements NpcServiceInterface
{
    public function __construct(
        private readonly NpcRepositoryInterface                                   $npcRepository,
        private readonly NpcCharacteristicRepositoryInterface                     $npcCharacteristicRepository,
        private readonly CombatLogNpcCharacteristicObservationRepositoryInterface $npcCharacteristicObservationRepository,
        private readonly CombatLogNpcEventRepositoryInterface                     $npcEventRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     * @param Collection<int, \App\Models\Dungeon> $dungeons
     */
    public function getNpcsForDropdown(Collection $dungeons): Collection
    {
        $npcIds = collect();

        foreach ($dungeons as $dungeon) {
            $npcIds->put(
                __($dungeon->name),
                $this->npcRepository->getWithEnglishNameByDungeonId($dungeon->id)
                    ->mapWithKeys(static fn(Npc $npc) => [
                        $npc->id => sprintf('%s (%d)', $npc->translated_name ?? $npc->name, $npc->id),
                    ]),
            );
        }

        return $npcIds;
    }

    public function moveCombatLogData(int $oldNpcId, int $newNpcId): void
    {
        $this->npcCharacteristicRepository->updateNpcId($oldNpcId, $newNpcId);

        DB::connection('combatlog')->transaction(function () use ($oldNpcId, $newNpcId): void {
            $this->npcCharacteristicObservationRepository->updateNpcId($oldNpcId, $newNpcId);
            $this->npcEventRepository->updateNpcId($oldNpcId, $newNpcId);
        });
    }
}
