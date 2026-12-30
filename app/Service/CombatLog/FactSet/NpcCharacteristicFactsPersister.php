<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\Npc\Npc;
use App\Models\Spell\Spell as SpellModel;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Characteristics\CharacteristicEvidenceRule;
use App\Service\CombatLog\DataExtractors\Logging\NpcCharacteristicDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFacts;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Applies the NpcCharacteristic facts of one combat log file, deciding from what the database holds now:
 *
 * 1. keeps the sightings of spells that prove their characteristic, the first per (NPC, characteristic);
 * 2. drops those whose NPC does not exist or that do not prove it on this NPC;
 * 3. upserts an observation for each, then creates the NpcCharacteristic rows the NPCs lack, with their events.
 *
 * The observations go first: the event gate reads their density.
 */
class NpcCharacteristicFactsPersister
{
    public function __construct(
        private readonly NpcCharacteristicDataExtractorLoggingInterface $log,
        private readonly CombatLogActivityEventServiceInterface         $activityEventService,
        private readonly NpcRepositoryInterface                         $npcRepository,
        private readonly NpcCharacteristicRepositoryInterface           $npcCharacteristicRepository,
    ) {
    }

    /**
     * The curated characteristic spells whose application proves the characteristic - see
     * {@see CharacteristicEvidenceRule}. Read once per set of extractors, so a rejected spell logs once rather than
     * per file.
     *
     * @return Collection<int, SpellModel>
     */
    public function loadConclusiveSpells(SpellRepositorySwooleInterface $spellRepository): Collection
    {
        return $spellRepository->getAllWithCharacteristic()
            ->filter(function (SpellModel $spell): bool {
                if (CharacteristicEvidenceRule::isConclusive($spell)) {
                    return true;
                }

                $this->log->constructSpellEvidenceNotConclusive(spellId: $spell->id, characteristicKey: $this->characteristicKey($spell->characteristic_id));

                return false;
            });
    }

    /**
     * @param Collection<int, SpellModel> $conclusiveSpells from {@see loadConclusiveSpells()}
     */
    public function persist(
        NpcCharacteristicFacts $facts,
        Collection             $conclusiveSpells,
        ExtractedDataResult    $result,
        string                 $combatLogFilePath,
    ): void {
        $sightings = $this->firstSightingPerCharacteristic($facts, $conclusiveSpells);
        if ($sightings === []) {
            return;
        }

        [$observations, $newNpcCharacteristics] = $this->resolveSightings($sightings);
        if ($observations === []) {
            return;
        }

        $now        = Carbon::now();
        $observedOn = $now->copy()->startOfDay();
        $nowString  = $now->toDateTimeString();
        CombatLogNpcCharacteristicObservation::upsertWithDeadlockRetry(
            array_map(static fn(array $observation) => [
                'npc_id'            => $observation['npc_id'],
                'characteristic_id' => $observation['characteristic_id'],
                'observed_on'       => $observedOn->toDateString(),
                'combat_log_path'   => $combatLogFilePath,
                'created_at'        => $nowString,
                'updated_at'        => $nowString,
            ], $observations),
            ['npc_id', 'characteristic_id', 'observed_on'],
            ['combat_log_path', 'updated_at'],
        );

        foreach ($newNpcCharacteristics as $pending) {
            $npcCharacteristic = $this->npcCharacteristicRepository->firstOrCreateLink($pending['npc_id'], $pending['characteristic_id']);

            if ($npcCharacteristic->wasRecentlyCreated) {
                $this->activityEventService->recordNpcCharacteristicAdded(
                    $pending['npc_id'],
                    $pending['characteristic_id'],
                    $combatLogFilePath,
                    $result->getGameVersionId(),
                    $observedOn,
                );

                $result->createdNpcCharacteristic();
            }
        }
    }

    /**
     * @param  Collection<int, SpellModel>                                         $conclusiveSpells
     * @return list<array{npc_id: int, characteristic_id: int, spell: SpellModel}>
     */
    private function firstSightingPerCharacteristic(NpcCharacteristicFacts $facts, Collection $conclusiveSpells): array
    {
        /** @var array<string, array{npc_id: int, characteristic_id: int, spell: SpellModel}> $sightings */
        $sightings = [];
        foreach ($facts->auraSightings as $auraSighting) {
            /** @var SpellModel|null $spell */
            $spell = $conclusiveSpells->get($auraSighting->spellId);
            if ($spell === null || $spell->characteristic_id === null) {
                continue;
            }

            $sightings[sprintf('%d-%d', $auraSighting->npcId, $spell->characteristic_id)] ??= [
                'npc_id'            => $auraSighting->npcId,
                'characteristic_id' => $spell->characteristic_id,
                'spell'             => $spell,
            ];
        }

        return array_values($sightings);
    }

    /**
     * Loads every NPC the sightings name in one query, then keeps an observation (and, when the NPC lacks it, a new
     * NpcCharacteristic) for each sighting that is conclusive on its NPC.
     *
     * @param  list<array{npc_id: int, characteristic_id: int, spell: SpellModel}>                                       $sightings
     * @return array{list<array{npc_id: int, characteristic_id: int}>, list<array{npc_id: int, characteristic_id: int}>}
     */
    private function resolveSightings(array $sightings): array
    {
        $npcs = $this->npcRepository->findAllByIdWithNpcCharacteristics(array_values(array_unique(array_column($sightings, 'npc_id'))));

        $observations          = [];
        $newNpcCharacteristics = [];
        /** @var array<int, true> $loggedMissingNpcIds */
        $loggedMissingNpcIds = [];
        foreach ($sightings as $sighting) {
            $npcId             = $sighting['npc_id'];
            $characteristicId  = $sighting['characteristic_id'];
            $characteristicKey = $this->characteristicKey($characteristicId);

            /** @var Npc|null $npc */
            $npc = $npcs->get($npcId);
            if ($npc === null) {
                if (!isset($loggedMissingNpcIds[$npcId])) {
                    $loggedMissingNpcIds[$npcId] = true;
                    $this->log->extractDataNpcNotFound(npcId: $npcId);
                }

                continue;
            }

            if (!CharacteristicEvidenceRule::isConclusiveOn($sighting['spell'], $npc)) {
                $this->log->extractDataEvidenceNotConclusiveOnNpc(npcId: $npcId, characteristicKey: $characteristicKey);

                continue;
            }

            // Always an observation: it keeps the rolling window alive for characteristics the NPC already has
            $observations[] = ['npc_id' => $npcId, 'characteristic_id' => $characteristicId];

            if ($npc->npcCharacteristics->contains('characteristic_id', $characteristicId)) {
                $this->log->extractDataCharacteristicAlreadyAssigned(npcId: $npcId, characteristicKey: $characteristicKey);
            } else {
                $newNpcCharacteristics[] = ['npc_id' => $npcId, 'characteristic_id' => $characteristicId];

                $this->log->extractDataAssignedCharacteristicToNpc(npcId: $npcId, characteristicKey: $characteristicKey, spellId: $sighting['spell']->id);
            }
        }

        return [$observations, $newNpcCharacteristics];
    }

    private function characteristicKey(?int $characteristicId): string
    {
        return array_flip(Characteristic::ALL)[$characteristicId] ?? (string)$characteristicId;
    }
}
