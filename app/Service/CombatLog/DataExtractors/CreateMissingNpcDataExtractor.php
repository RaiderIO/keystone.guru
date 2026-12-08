<?php

namespace App\Service\CombatLog\DataExtractors;

use App;
use App\Logic\CombatLog\BaseEvent;
use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatEvents\CombatLogEvent;
use App\Logic\CombatLog\CombatEvents\Suffixes\Summon;
use App\Logic\CombatLog\Guid\Creature;
use App\Logic\CombatLog\Guid\Guid;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClass;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcType;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\DataExtractors\Logging\CreateMissingNpcDataExtractorLoggingInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Collection;

class CreateMissingNpcDataExtractor implements DataExtractorInterface
{
    /** @var Collection<int, int> */
    private readonly Collection $checkedNpcIds;

    /**
     * The first line naming each not-yet-checked creature this file, resolved against the database in afterExtract.
     *
     * @var array<int, array{guid: Creature, event: AdvancedCombatLogEvent, dungeonId: int}>
     */
    private array $pendingNpcSightings = [];

    private readonly CreateMissingNpcDataExtractorLoggingInterface $log;

    public function __construct()
    {
        $this->checkedNpcIds = collect(CombatLogDataExtractionService::SUMMONED_NPC_IDS);
        $log                 = App::make(CreateMissingNpcDataExtractorLoggingInterface::class);
        /** @var CreateMissingNpcDataExtractorLoggingInterface $log */

        $this->log = $log;
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->pendingNpcSightings = [];
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        // Don't create summoned enemies!
        if ($parsedEvent instanceof CombatLogEvent && $parsedEvent->getSuffix() instanceof Summon) {
            $guid = $parsedEvent->getGenericData()->getDestGuid();

            $npcId = $guid instanceof Creature ? $guid->getId() : null;
            if ($npcId !== null) {
                if ($this->checkedNpcIds->search($npcId) === false) {
                    $this->checkedNpcIds->push($npcId);

                    $this->log->extractDataNpcWasSummoned(
                        $npcId,
                        $parsedEvent->getGenericData()->getDestName(),
                    );
                }
            }

            return;
        }

        if (!($parsedEvent instanceof AdvancedCombatLogEvent)) {
            return;
        }

        $advancedData = $parsedEvent->getAdvancedData();

        // Cheap raw-string check before parsing the info GUID into a Guid instance - a Player- info
        // GUID can never be an NPC, so those lines skip Guid construction entirely.
        if (!Guid::isCreatureGuidString($advancedData->getInfoGuidRaw())) {
            return;
        }

        $guid = $advancedData->getInfoGuid();

        if ($guid instanceof Creature && $this->checkedNpcIds->search($guid->getId()) === false) {
            $this->checkedNpcIds->push($guid->getId());

            $this->pendingNpcSightings[$guid->getId()] = [
                'guid'      => $guid,
                'event'     => $parsedEvent,
                'dungeonId' => $currentDungeon->dungeon->id,
            ];
        }
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        if (empty($this->pendingNpcSightings)) {
            return;
        }

        $existingNpcIds = Npc::query()
            ->whereIn('id', array_keys($this->pendingNpcSightings))
            ->pluck('id')
            ->flip();

        foreach ($this->pendingNpcSightings as $npcId => $sighting) {
            if ($existingNpcIds->has($npcId)) {
                continue;
            }

            $this->createMissingNpc($result, $sighting['guid'], $sighting['event'], $sighting['dungeonId']);
        }

        $this->pendingNpcSightings = [];
    }

    private function createMissingNpc(
        ExtractedDataResult    $result,
        Creature               $guid,
        AdvancedCombatLogEvent $parsedEvent,
        int                    $dungeonId,
    ): void {
        // Determine name
        if ($parsedEvent->getGenericData()->getSourceGuid()?->getGuid() === $guid->getGuid()) {
            $name = $parsedEvent->getGenericData()->getSourceName();
        } elseif ($parsedEvent->getGenericData()->getDestGuid()?->getGuid() === $guid->getGuid()) {
            $name = $parsedEvent->getGenericData()->getDestName();
        } else {
            $this->log->extractDataNpcNameNotFound(
                $parsedEvent->getGenericData()->getSourceGuid()?->getGuid(),
                $parsedEvent->getGenericData()->getDestGuid()?->getGuid(),
            );

            return;
        }

        // Don't create any pets!
        if ($parsedEvent->getAdvancedData()->getOwnerGuid() !== null) {
            $this->log->extractDataNpcWasAPet($guid->getId(), $name);

            return;
        }

        $createdNpc = Npc::create([
            'id'                => $guid->getId(),
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
            'npc_type_id'       => NpcType::HUMANOID,
            'npc_class_id'      => NpcClass::ALL[NpcClass::NPC_CLASS_MELEE],
            'display_id'        => null,
            'name'              => $name,
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);

        if ($createdNpc instanceof Npc) { // @phpstan-ignore instanceof.alwaysTrue
            NpcDungeon::create([
                'npc_id'     => $createdNpc->id,
                'dungeon_id' => $dungeonId,
            ]);

            $result->createdNpc();

            $this->log->extractDataCreatedNpc(
                $guid->getId(),
                $name,
                $parsedEvent->getRawEvent(),
            );
        } else {
            $this->log->extractDataNpcNotCreated(
                $guid->getId(),
                $name,
            );
        }
    }
}
