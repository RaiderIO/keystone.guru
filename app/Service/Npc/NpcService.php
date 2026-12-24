<?php

namespace App\Service\Npc;

use App\Models\Npc\Npc;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NpcService implements NpcServiceInterface
{
    public function __construct(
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
                Npc::selectRaw('npcs.id, npc_name_translations.translation as name')
                    ->leftJoin('translations as npc_name_translations', function (JoinClause $clause) {
                        $clause->on('npc_name_translations.key', '=', 'npcs.name')
                            ->where('npc_name_translations.locale', '=', 'en_US');
                    })
                    ->join('npc_dungeons', 'npc_dungeons.npc_id', '=', 'npcs.id')
                    ->where('npc_dungeons.dungeon_id', $dungeon->id)
                    ->get([
                        'name',
                        'id',
                    ])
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
