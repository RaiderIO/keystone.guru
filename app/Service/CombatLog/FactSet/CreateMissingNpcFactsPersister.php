<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcType;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFacts;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\NpcSighting;
use App\Service\CombatLog\DataExtractors\Logging\CreateMissingNpcDataExtractorLoggingInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates the NPCs the CreateMissingNpc facts of one combat log file sighted that the database does not have yet, each
 * with the dungeon it was first sighted in. Pets and creatures the file gives no name are left out.
 */
class CreateMissingNpcFactsPersister
{
    public function __construct(
        private readonly CreateMissingNpcDataExtractorLoggingInterface $log,
        private readonly NpcRepositoryInterface                        $npcRepository,
        private readonly NpcDungeonRepositoryInterface                 $npcDungeonRepository,
    ) {
    }

    public function persist(CreateMissingNpcFacts $facts, ExtractedDataResult $result): void
    {
        if ($facts->npcSightings === []) {
            return;
        }

        $existingNpcIds = $this->npcRepository
            ->getExistingIds(array_map(static fn(NpcSighting $sighting) => $sighting->npcId, $facts->npcSightings))
            ->flip();

        foreach ($facts->npcSightings as $sighting) {
            if ($existingNpcIds->has($sighting->npcId)) {
                continue;
            }

            if ($sighting->name === null) {
                $this->log->extractDataNpcNameNotFound(npcId: $sighting->npcId);

                continue;
            }

            if ($sighting->hasOwner) {
                $this->log->extractDataNpcWasAPet(npcId: $sighting->npcId, name: $sighting->name);

                continue;
            }

            $this->createNpc($result, $sighting->npcId, $sighting->name, $sighting->dungeonId);
        }
    }

    private function createNpc(ExtractedDataResult $result, int $npcId, string $name, int $dungeonId): void
    {
        try {
            // Without the transaction an NpcDungeon insert that fails leaves an Npc a retry skips as existing
            DB::transaction(function () use ($npcId, $name, $dungeonId) {
                $this->npcRepository->create([
                    'id'                => $npcId,
                    'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
                    'npc_type_id'       => NpcType::HUMANOID,
                    'npc_class_id'      => NpcClass::ALL[NpcClass::NPC_CLASS_MELEE],
                    'display_id'        => null,
                    'name'              => $name,
                    'aggressiveness'    => NpcAggressiveness::Aggressive,
                    'dangerous'         => 0,
                    'truesight'         => 0,
                ]);

                $this->npcDungeonRepository->create([
                    'npc_id'     => $npcId,
                    'dungeon_id' => $dungeonId,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            // Another worker created the NPC between the existence check and this insert
            $this->log->extractDataNpcCreatedElsewhere(npcId: $npcId, name: $name);

            return;
        }

        $result->createdNpc();

        $this->log->extractDataCreatedNpc(npcId: $npcId, name: $name, dungeonId: $dungeonId);
    }
}
