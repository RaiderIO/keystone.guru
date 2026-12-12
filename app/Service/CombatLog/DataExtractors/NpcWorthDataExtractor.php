<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Logic\CombatLog\BaseEvent;
use App\Logic\CombatLog\CombatEvents\Advanced\AdvancedDataInterface;
use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatEvents\CombatLogEvent;
use App\Logic\CombatLog\CombatEvents\Prefixes\Range;
use App\Logic\CombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use App\Logic\CombatLog\CombatEvents\Suffixes\Damage\DamageInterface;
use App\Logic\CombatLog\CombatEvents\Suffixes\Heal;
use App\Logic\CombatLog\CombatEvents\Suffixes\Missed\MissedInterface;
use App\Logic\CombatLog\CombatEvents\Suffixes\SpellBase;
use App\Logic\CombatLog\Guid\MissType\Absorb;
use App\Logic\CombatLog\SpecialEvents\ChallengeModeStart;
use App\Logic\CombatLog\SpecialEvents\CombatantInfo\CombatantInfoInterface;
use App\Logic\CombatLog\SpecialEvents\EncounterEnd\EncounterEndInterface;
use App\Logic\CombatLog\SpecialEvents\EncounterStart\EncounterStartInterface;
use App\Logic\CombatLog\SpecialEvents\SpecialEvent;
use App\Logic\CombatLog\SpecialEvents\UnitDied;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\Spell\KnownSpell;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthLogObservation;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthObservationRow;
use App\Service\CombatLog\DataExtractors\NpcWorth\PullObservationRow;
use App\Service\CombatLog\DataExtractors\NpcWorth\RunIdentifier;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records, per combat log file, what killing each hostile NPC cost the party and what each pull looked like: one raw
 * combat_log_npc_worth_observations row per NPC id and one combat_log_pull_observations row per pull. Turning them
 * into a value per NPC is left to the aggregation. A file that holds several runs, such as a raw log uploaded for
 * analysis, writes one set of rows per CHALLENGE_MODE_START, all under the file's run_key.
 */
class NpcWorthDataExtractor implements DataExtractorInterface
{
    private const int INSERT_CHUNK_SIZE = 500;

    private const int EVENT_DAMAGE       = 1;
    private const int EVENT_MISSED       = 2;
    private const int EVENT_CAST_START   = 3;
    private const int EVENT_CAST_SUCCESS = 4;
    private const int EVENT_INTERRUPT    = 5;
    private const int EVENT_AURA_APPLIED = 6;
    private const int EVENT_DISPEL       = 7;
    private const int EVENT_HEAL         = 8;
    private const int EVENT_SUMMON       = 9;

    /** SWING_DAMAGE_LANDED repeats SWING_DAMAGE from the target's side and is left out so a swing counts once */
    private const array EVENTS = [
        'SPELL_DAMAGE'          => self::EVENT_DAMAGE,
        'SPELL_PERIODIC_DAMAGE' => self::EVENT_DAMAGE,
        'SPELL_BUILDING_DAMAGE' => self::EVENT_DAMAGE,
        'RANGE_DAMAGE'          => self::EVENT_DAMAGE,
        'SWING_DAMAGE'          => self::EVENT_DAMAGE,
        'SPELL_MISSED'          => self::EVENT_MISSED,
        'SPELL_PERIODIC_MISSED' => self::EVENT_MISSED,
        'RANGE_MISSED'          => self::EVENT_MISSED,
        'SWING_MISSED'          => self::EVENT_MISSED,
        'SPELL_CAST_START'      => self::EVENT_CAST_START,
        'SPELL_CAST_SUCCESS'    => self::EVENT_CAST_SUCCESS,
        'SPELL_INTERRUPT'       => self::EVENT_INTERRUPT,
        'SPELL_AURA_APPLIED'    => self::EVENT_AURA_APPLIED,
        'SPELL_DISPEL'          => self::EVENT_DISPEL,
        'SPELL_STOLEN'          => self::EVENT_DISPEL,
        'SPELL_HEAL'            => self::EVENT_HEAL,
        'SPELL_PERIODIC_HEAL'   => self::EVENT_HEAL,
        'SPELL_SUMMON'          => self::EVENT_SUMMON,
    ];

    private const string AURA_TYPE_DEBUFF = 'DEBUFF';

    private ?NpcWorthLogObservation $observation = null;

    private ?DataExtractionCurrentDungeon $currentDungeon = null;

    private string $combatLogFilePath = '';

    private int $runIndex = 0;

    /** @var list<NpcWorthObservationRow> */
    private array $npcRows = [];

    /** @var list<PullObservationRow> */
    private array $pullRows = [];

    private readonly UnitDefeatedFilter $unitDefeatedFilter;

    public function __construct(
        private readonly CombatLogNpcWorthObservationRepositoryInterface $combatLogNpcWorthObservationRepository,
        private readonly CombatLogPullObservationRepositoryInterface     $combatLogPullObservationRepository,
    ) {
        $this->unitDefeatedFilter = new UnitDefeatedFilter();
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->observation       = null;
        $this->currentDungeon    = null;
        $this->combatLogFilePath = $combatLogFilePath;
        $this->runIndex          = 0;
        $this->npcRows           = [];
        $this->pullRows          = [];
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        if ($parsedEvent instanceof ChallengeModeStart) {
            $this->finishObservation();
        }

        if ($this->currentDungeon !== $currentDungeon || $this->observation === null) {
            $this->currentDungeon = $currentDungeon;
            if ($this->observation === null) {
                $this->observation = new NpcWorthLogObservation($currentDungeon->dungeon->id, $currentDungeon->keyLevel, $currentDungeon->affixGroup?->id);
            } else {
                $this->observation->setContext($currentDungeon->dungeon->id, $currentDungeon->keyLevel, $currentDungeon->affixGroup?->id);
            }
        }

        $observation = $this->observation;

        if ($parsedEvent instanceof CombatLogEvent) {
            $this->extractCombatLogEvent($observation, $parsedEvent);
        } elseif ($parsedEvent instanceof UnitDied && $parsedEvent->getEventName() === SpecialEvent::SPECIAL_EVENT_UNIT_DIED) {
            $this->extractUnitDied($observation, $parsedEvent);
        } elseif ($parsedEvent instanceof CombatantInfoInterface) {
            $playerGuid = $parsedEvent->getPlayerGuid();
            if ($playerGuid !== null) {
                $observation->setPartySpecId($playerGuid->getGuid(), $parsedEvent->getCurrentSpecId());
            }
        } elseif ($parsedEvent instanceof EncounterStartInterface) {
            $observation->startEncounter($parsedEvent->getEncounterId(), $parsedEvent->getTimestamp()->getTimestampMs());
        } elseif ($parsedEvent instanceof EncounterEndInterface) {
            $observation->endEncounter();
        }
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->finishObservation();
        $now      = Carbon::now();
        $npcRows  = array_map(static fn(NpcWorthObservationRow $row) => $row->toDatabaseRow(), $this->npcRows);
        $pullRows = array_map(static fn(PullObservationRow $row) => $row->toDatabaseRow(), $this->pullRows);

        // The file's ParsedCombatLog marker is written after this, so a failure further on re-reads the whole file:
        // the unique keys skip what an earlier attempt stored, and the transaction keeps both tables in step
        DB::connection((new CombatLogNpcWorthObservation())->getConnectionName())->transaction(function () use ($now, $npcRows, $pullRows): void {
            foreach (array_chunk($npcRows, self::INSERT_CHUNK_SIZE) as $chunk) {
                $this->combatLogNpcWorthObservationRepository->insertOrIgnore(array_map(static fn(array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $chunk));
            }

            foreach (array_chunk($pullRows, self::INSERT_CHUNK_SIZE) as $chunk) {
                $this->combatLogPullObservationRepository->insertOrIgnore(array_map(static fn(array $row) => $row + ['created_at' => $now, 'updated_at' => $now], $chunk));
            }
        });

        $this->currentDungeon = null;
        $this->npcRows        = [];
        $this->pullRows       = [];
    }

    private function finishObservation(): void
    {
        if ($this->observation === null) {
            return;
        }

        $rows              = $this->observation->finish(new RunIdentifier(WalkGraphDataExtractor::getRunKey($this->combatLogFilePath), $this->combatLogFilePath, $this->runIndex++));
        $this->observation = null;
        array_push($this->npcRows, ...$rows->npcRows);
        array_push($this->pullRows, ...$rows->pullRows);
    }

    private function extractCombatLogEvent(NpcWorthLogObservation $observation, CombatLogEvent $combatLogEvent): void
    {
        $event = self::EVENTS[$combatLogEvent->getEventName()] ?? null;
        if ($event === null) {
            return;
        }

        $genericData = $combatLogEvent->getGenericData();
        $sourceGuid  = $genericData->getSourceGuidRaw();
        $destGuid    = $genericData->getDestGuidRaw();
        $sourceClass = $observation->classify($sourceGuid, $genericData->getSourceFlags());

        // A player's summon can carry hostile NPC flags, so it is marked player-side before its flags classify it
        if ($event === self::EVENT_SUMMON) {
            $observation->recordSummon($sourceClass, $destGuid, $genericData->getDestFlags());

            return;
        }

        $destClass   = $observation->classify($destGuid, $genericData->getDestFlags());
        $timestampMs = $combatLogEvent->getTimestamp()->getTimestampMs();

        $advancedData = null;
        if ($combatLogEvent instanceof AdvancedCombatLogEvent) {
            $advancedData = $combatLogEvent->getAdvancedData();
            $observation->recordMaxHp($advancedData->getInfoGuidRaw(), $advancedData->getMaxHP());
        }

        if ($sourceClass !== NpcWorthLogObservation::CLASS_NONE) {
            $this->recordEvent($observation, $combatLogEvent, $event, $sourceGuid, $sourceClass, $destGuid, $destClass, $timestampMs);
        }

        if ($advancedData !== null) {
            $this->recordDefeatAtHealth($observation, $advancedData, $timestampMs);
        }
    }

    private function recordEvent(
        NpcWorthLogObservation $observation,
        CombatLogEvent         $combatLogEvent,
        int                    $event,
        string                 $sourceGuid,
        int                    $sourceClass,
        string                 $destGuid,
        int                    $destClass,
        int                    $timestampMs,
    ): void {
        $suffix = $combatLogEvent->getSuffix();
        switch ($event) {
            case self::EVENT_DAMAGE:
                if ($suffix instanceof DamageInterface) {
                    // Overkill is -1 for a non-lethal hit and 0 for an exactly lethal one
                    $overKill = $suffix->getOverKill();
                    $observation->recordDamage(
                        $sourceGuid,
                        $sourceClass,
                        $destGuid,
                        $destClass,
                        $suffix->getAmount() - max(0, $overKill) + $suffix->getAbsorbed(),
                        $overKill >= 0,
                        $timestampMs,
                    );
                }
                break;
            case self::EVENT_MISSED:
                if ($suffix instanceof MissedInterface && $suffix->getMissType() instanceof Absorb) {
                    $observation->recordDamage(
                        $sourceGuid,
                        $sourceClass,
                        $destGuid,
                        $destClass,
                        $suffix->getAmountMissed(),
                        false,
                        $timestampMs,
                    );
                }
                break;
            case self::EVENT_CAST_START:
            case self::EVENT_CAST_SUCCESS:
                $prefix = $combatLogEvent->getPrefix();
                if ($sourceClass === NpcWorthLogObservation::CLASS_NPC &&
                    $prefix instanceof Range &&
                    !KnownSpell::isBlockedInCombatLogs($prefix->getSpellId())) {
                    $observation->recordCast($sourceGuid, $prefix->getSpellId(), $event === self::EVENT_CAST_START);
                }
                break;
            case self::EVENT_INTERRUPT:
                if ($sourceClass === NpcWorthLogObservation::CLASS_PLAYER_SIDE &&
                    $destClass === NpcWorthLogObservation::CLASS_NPC &&
                    $suffix instanceof SpellBase) {
                    $observation->recordInterrupt($destGuid, $suffix->getExtraSpellId());
                }
                break;
            case self::EVENT_AURA_APPLIED:
                $prefix = $combatLogEvent->getPrefix();
                if ($sourceClass === NpcWorthLogObservation::CLASS_NPC &&
                    str_starts_with($destGuid, 'Player-') &&
                    $prefix instanceof Range &&
                    $suffix instanceof AuraAppliedInterface &&
                    $suffix->getAuraType() === self::AURA_TYPE_DEBUFF) {
                    $observation->recordDebuffApplied($sourceGuid, $destGuid, $prefix->getSpellId());
                }
                break;
            case self::EVENT_DISPEL:
                if ($sourceClass === NpcWorthLogObservation::CLASS_PLAYER_SIDE && $suffix instanceof SpellBase) {
                    if ($destClass === NpcWorthLogObservation::CLASS_NPC) {
                        $observation->recordPurge($destGuid, $suffix->getExtraSpellId());
                    } elseif ($destClass === NpcWorthLogObservation::CLASS_PLAYER_SIDE) {
                        $observation->recordDispel($destGuid, $suffix->getExtraSpellId());
                    }
                }
                break;
            case self::EVENT_HEAL:
                $prefix = $combatLogEvent->getPrefix();
                if ($sourceClass === NpcWorthLogObservation::CLASS_NPC &&
                    $destClass === NpcWorthLogObservation::CLASS_NPC &&
                    $prefix instanceof Range &&
                    $suffix instanceof Heal) {
                    $observation->recordHealing($sourceGuid, $destGuid, $prefix->getSpellId(), $suffix->getAmount() - $suffix->getOverHealing());
                }
                break;
        }
    }

    /**
     * An NPC that despawns, teleports away or turns friendly instead of dying is defeated once its health reaches
     * the share {@see UnitDefeatedFilter} lists for it.
     */
    private function recordDefeatAtHealth(NpcWorthLogObservation $observation, AdvancedDataInterface $advancedData, int $timestampMs): void
    {
        $infoGuid = $advancedData->getInfoGuidRaw();
        $npcId    = $observation->getTrackedNpcId($infoGuid);
        if ($npcId !== null && $this->unitDefeatedFilter->isDefeatedAtHealth($npcId, $advancedData->getCurrentHP(), $advancedData->getMaxHP())) {
            $observation->recordNpcDeath($infoGuid, $timestampMs);
        }
    }

    /**
     * An NPC that dies unconscious is defeated as much as one that dies; a player that does is not counted as a death.
     */
    private function extractUnitDied(NpcWorthLogObservation $observation, UnitDied $unitDied): void
    {
        $genericData = $unitDied->getGenericData();
        $destGuid    = $genericData->getDestGuidRaw();
        $timestampMs = $unitDied->getTimestamp()->getTimestampMs();

        if (str_starts_with($destGuid, 'Player-')) {
            if (!$unitDied->isUnconsciousOnDeath()) {
                $observation->recordPlayerDeath($destGuid, $timestampMs);
            }
        } elseif ($observation->classify($destGuid, $genericData->getDestFlags()) === NpcWorthLogObservation::CLASS_NPC) {
            $observation->recordNpcDeath($destGuid, $timestampMs);
        }
    }
}
