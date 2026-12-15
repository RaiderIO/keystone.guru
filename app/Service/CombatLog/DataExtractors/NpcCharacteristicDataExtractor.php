<?php

namespace App\Service\CombatLog\DataExtractors;

use App;
use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Spell\Spell as SpellModel;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Characteristics\CharacteristicEvidenceRule;
use App\Service\CombatLog\DataExtractors\Logging\NpcCharacteristicDataExtractorLoggingInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\Guid\Creature;

class NpcCharacteristicDataExtractor implements DataExtractorInterface
{
    /**
     * The first application of each (npc, characteristic) pair this session, keyed `npcId-characteristicId` -
     * resolved against the NPCs in afterExtract.
     *
     * @var Collection<string, array{npc_id: int, spell: SpellModel, raw_event: string}>
     */
    private Collection $pendingSightings;

    /**
     * All (npc_id, characteristic_id) pairs observed this session — batch-upserted in afterExtract.
     *
     * @var Collection<int, array{npc_id: int, characteristic_id: int}>
     */
    private Collection $pendingObservations;

    /**
     * Newly discovered pairs with no existing NpcCharacteristic — written in afterExtract.
     *
     * @var Collection<int, array{npc_id: int, characteristic_id: int}>
     */
    private Collection $pendingNewNpcCharacteristics;

    /**
     * The curated characteristic spells whose application proves the characteristic - see
     * {@see CharacteristicEvidenceRule}.
     *
     * @var Collection<int, SpellModel>
     */
    private readonly Collection $spellsWithCharacteristics;

    private readonly NpcCharacteristicDataExtractorLoggingInterface $log;

    private ?string $currentCombatLogFilePath = null;

    private readonly CombatLogActivityEventServiceInterface $activityEventService;

    public function __construct(
        private readonly SpellRepositorySwooleInterface $spellRepository,
    ) {
        $this->pendingSightings             = collect();
        $this->pendingObservations          = collect();
        $this->pendingNewNpcCharacteristics = collect();

        $log = App::make(NpcCharacteristicDataExtractorLoggingInterface::class);
        /** @var NpcCharacteristicDataExtractorLoggingInterface $log */

        $this->log = $log;

        $this->activityEventService = App::make(CombatLogActivityEventServiceInterface::class);

        // Filtered once per extractor rather than per line: the catalog is the same for the whole run,
        // and a rejected spell would otherwise log for every event it appears in
        $this->spellsWithCharacteristics = $this->spellRepository->getAllWithCharacteristic()
            ->filter(function (SpellModel $spell): bool {
                if (CharacteristicEvidenceRule::isConclusive($spell)) {
                    return true;
                }

                $this->log->constructSpellEvidenceNotConclusive(
                    $spell->id,
                    array_flip(Characteristic::ALL)[$spell->characteristic_id] ?? (string)$spell->characteristic_id,
                );

                return false;
            });
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->currentCombatLogFilePath = $combatLogFilePath;
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        if (!($parsedEvent instanceof CombatLogEvent)) {
            return;
        }

        $prefix = $parsedEvent->getPrefix();
        if (!($prefix instanceof Spell)) {
            return;
        }

        if (!($parsedEvent->getSuffix() instanceof AuraAppliedInterface)) {
            return;
        }

        $destGuid = $parsedEvent->getGenericData()->getDestGuid();
        if (!($destGuid instanceof Creature) ||
            $destGuid->getUnitType() !== Creature::CREATURE_UNIT_TYPE_CREATURE) {
            return;
        }

        $spellId = $prefix->getSpellId();
        /** @var SpellModel|null $spell */
        $spell = $this->spellsWithCharacteristics->get($spellId);
        if ($spell === null) {
            return;
        }

        $npcId    = $destGuid->getId();
        $dedupKey = sprintf('%d-%d', $npcId, $spell->characteristic_id);
        if ($this->pendingSightings->has($dedupKey)) {
            return;
        }

        $this->pendingSightings->put($dedupKey, [
            'npc_id'    => $npcId,
            'spell'     => $spell,
            'raw_event' => $parsedEvent->getRawEvent(),
        ]);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->resolvePendingSightings();

        $observedOn = Carbon::today();
        if ($this->pendingObservations->isNotEmpty()) {
            $now  = Carbon::now()->toDateTimeString();
            $rows = $this->pendingObservations->map(fn(array $obs) => [
                'npc_id'            => $obs['npc_id'],
                'characteristic_id' => $obs['characteristic_id'],
                'observed_on'       => $observedOn->toDateString(),
                'combat_log_path'   => $this->currentCombatLogFilePath ?? '',
                'created_at'        => $now,
                'updated_at'        => $now,
            ])->all();

            CombatLogNpcCharacteristicObservation::upsertWithDeadlockRetry(
                $rows,
                ['npc_id', 'characteristic_id', 'observed_on'],
                ['combat_log_path', 'updated_at'],
            );
        }

        foreach ($this->pendingNewNpcCharacteristics as $pending) {
            $npcCharacteristic = NpcCharacteristic::firstOrCreate([
                'npc_id'            => $pending['npc_id'],
                'characteristic_id' => $pending['characteristic_id'],
            ]);

            if ($npcCharacteristic->wasRecentlyCreated) {
                $this->activityEventService->recordNpcCharacteristicAdded(
                    $pending['npc_id'],
                    $pending['characteristic_id'],
                    $this->currentCombatLogFilePath,
                    $result->getGameVersionId(),
                    $observedOn,
                );

                $result->createdNpcCharacteristic();
            }
        }

        $this->pendingSightings             = collect();
        $this->pendingObservations          = collect();
        $this->pendingNewNpcCharacteristics = collect();
        $this->currentCombatLogFilePath     = null;
    }

    /**
     * Loads every NPC the session's sightings name in one query, then queues an observation (and, when the NPC
     * lacks it, a new NpcCharacteristic) for each sighting that is conclusive on its NPC.
     */
    private function resolvePendingSightings(): void
    {
        if ($this->pendingSightings->isEmpty()) {
            return;
        }

        $npcs = Npc::with('npcCharacteristics')
            ->whereIn('id', $this->pendingSightings->pluck('npc_id')->unique()->values())
            ->get()
            ->keyBy('id');

        /** @var array<int, true> $loggedMissingNpcIds */
        $loggedMissingNpcIds = [];
        foreach ($this->pendingSightings as $sighting) {
            $npcId = $sighting['npc_id'];
            $spell = $sighting['spell'];

            $characteristicId = $spell->characteristic_id;
            if ($characteristicId === null) {
                continue;
            }

            $characteristicKey = array_flip(Characteristic::ALL)[$characteristicId] ?? (string)$characteristicId;

            /** @var Npc|null $npc */
            $npc = $npcs->get($npcId);
            if ($npc === null) {
                if (!isset($loggedMissingNpcIds[$npcId])) {
                    $loggedMissingNpcIds[$npcId] = true;
                    $this->log->extractDataNpcNotFound($npcId);
                }

                continue;
            }

            if (!CharacteristicEvidenceRule::isConclusiveOn($spell, $npc)) {
                $this->log->extractDataEvidenceNotConclusiveOnNpc($npcId, $characteristicKey);

                continue;
            }

            // Always queue an observation — this keeps the rolling window alive even for already-known characteristics
            $this->pendingObservations->push([
                'npc_id'            => $npcId,
                'characteristic_id' => $characteristicId,
            ]);

            if ($npc->npcCharacteristics->contains('characteristic_id', $characteristicId)) {
                $this->log->extractDataCharacteristicAlreadyAssigned($npcId, $characteristicKey);
            } else {
                $this->pendingNewNpcCharacteristics->push([
                    'npc_id'            => $npcId,
                    'characteristic_id' => $characteristicId,
                ]);

                $this->log->extractDataAssignedCharacteristicToNpc($npcId, $characteristicKey, $sighting['raw_event']);
            }
        }
    }
}
