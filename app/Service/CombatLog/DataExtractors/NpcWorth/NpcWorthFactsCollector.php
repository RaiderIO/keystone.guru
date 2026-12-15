<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use App\Logic\CombatLog\CombatLogRunDate;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;
use Illuminate\Support\Carbon;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Range;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Damage\DamageInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Heal;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Missed\MissedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\SpellBase;
use Wotuu\WowCombatLog\Guid\MissType\Absorb;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\CombatantInfo\CombatantInfoInterface;
use Wotuu\WowCombatLog\SpecialEvents\EncounterEnd\EncounterEndInterface;
use Wotuu\WowCombatLog\SpecialEvents\EncounterStart\EncounterStartInterface;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;

/**
 * Turns the parsed events of one combat log file into its NpcWorth facts: no database, no clock, no state beyond the
 * file. One run per CHALLENGE_MODE_START, or per dungeon for a log that only changes zones. The Rust `ingest facts`
 * subprocess is a port of this class and {@see NpcWorthLogObservation}; keep them in step.
 */
final class NpcWorthFactsCollector
{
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

    private ?NpcWorthContext $context = null;

    private int $runIndex = 0;

    /** @var list<NpcWorthRunRows> */
    private array $runRows = [];

    private ?Carbon $runAt = null;

    /** @var array<int, Carbon|null> run index => when the log says that run was played */
    private array $runAtByRunIndex = [];

    /** @var array<int, Carbon|null> the run dates of the file {@see finish()} last handed out */
    private array $finishedRunAtByRunIndex = [];

    /** @var array<int, true> */
    private readonly array $blockedSpellIds;

    /**
     * @param list<int> $blockedSpellIds the spells whose casts are left out
     */
    public function __construct(
        private readonly UnitDefeatedFilter $unitDefeatedFilter,
        array                               $blockedSpellIds,
    ) {
        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);
    }

    public function extract(NpcWorthContext $context, BaseEvent $parsedEvent): void
    {
        if ($parsedEvent instanceof ChallengeModeStart) {
            $this->finishObservation();
        }

        if ($this->context !== $context || $this->observation === null) {
            // A log without CHALLENGE_MODE_START moves between dungeons through ZONE_CHANGE alone
            if ($this->context?->dungeonId !== $context->dungeonId) {
                $this->finishObservation();
            }
            $this->context = $context;
            if ($this->observation === null) {
                $this->runAt       = CombatLogRunDate::fromLine($parsedEvent->getRawEvent());
                $this->observation = new NpcWorthLogObservation($context->dungeonId, $context->keyLevel, $context->affixIds);
            } else {
                $this->observation->setContext($context->dungeonId, $context->keyLevel, $context->affixIds);
            }
        }

        $observation = $this->observation;

        if ($parsedEvent instanceof CombatLogEvent) {
            $this->extractCombatLogEvent($observation, $parsedEvent);
        } elseif ($parsedEvent instanceof UnitDied) {
            $this->extractUnitDied($observation, $parsedEvent);
        } elseif ($parsedEvent instanceof CombatantInfoInterface) {
            $playerGuid = $parsedEvent->getPlayerGuid();
            if ($playerGuid !== null) {
                $observation->setPartySpecId($playerGuid->getGuid(), $parsedEvent->getCurrentSpecId());
            }
        } elseif ($parsedEvent instanceof EncounterStartInterface) {
            $observation->startEncounter($parsedEvent->getEncounterId(), $parsedEvent->getTimestamp()->getTimestampMs());
        } elseif ($parsedEvent instanceof EncounterEndInterface) {
            if ($this->unitDefeatedFilter->isEncounterDefeated($parsedEvent)) {
                $observation->recordEncounterDefeated(
                    $this->unitDefeatedFilter->getEncounterNpcIds($parsedEvent->getEncounterId()),
                    $parsedEvent->getTimestamp()->getTimestampMs(),
                );
            }
            $observation->endEncounter();
        }

        $defeatedGuid = $this->unitDefeatedFilter->getDefeatedUnitGuid($parsedEvent);
        if ($defeatedGuid !== null) {
            $observation->recordNpcDeath($defeatedGuid, $parsedEvent->getTimestamp()->getTimestampMs());
        }
    }

    /**
     * Ends the file and hands out its facts; the collector is ready for the next file afterwards.
     */
    public function finish(): NpcWorthFacts
    {
        $this->finishObservation();
        $facts = NpcWorthFacts::fromRunRows($this->runRows);

        $this->finishedRunAtByRunIndex = $this->runAtByRunIndex;
        $this->context                 = null;
        $this->runIndex                = 0;
        $this->runRows                 = [];
        $this->runAtByRunIndex         = [];

        return $facts;
    }

    /**
     * When the log says each run of the file {@see finish()} last handed out was played: the date of the line that
     * opened the run.
     *
     * @return array<int, Carbon|null> run index => run date
     */
    public function getFinishedRunAtByRunIndex(): array
    {
        return $this->finishedRunAtByRunIndex;
    }

    private function finishObservation(): void
    {
        if ($this->observation === null) {
            return;
        }

        $this->runAtByRunIndex[$this->runIndex] = $this->runAt;
        $this->runRows[]                        = $this->observation->finish($this->runIndex++);
        $this->observation                      = null;
        $this->runAt                            = null;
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

        if ($combatLogEvent instanceof AdvancedCombatLogEvent) {
            $advancedData = $combatLogEvent->getAdvancedData();
            $observation->recordMaxHp($advancedData->getInfoGuidRaw(), $advancedData->getMaxHP());
        }

        if ($sourceClass !== NpcWorthLogObservation::CLASS_NONE &&
            !$observation->isDefeated($sourceGuid) &&
            !$observation->isDefeated($destGuid)) {
            $this->recordEvent($observation, $combatLogEvent, $event, $sourceGuid, $sourceClass, $destGuid, $destClass, $timestampMs);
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
                    !isset($this->blockedSpellIds[$prefix->getSpellId()])) {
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
     * A player death; a unit that dies is classified here so a unit first seen dying is still counted as seen.
     */
    private function extractUnitDied(NpcWorthLogObservation $observation, UnitDied $unitDied): void
    {
        $genericData = $unitDied->getGenericData();
        $destGuid    = $genericData->getDestGuidRaw();

        if (str_starts_with($destGuid, 'Player-')) {
            $observation->recordPlayerDeath($destGuid, $unitDied->getTimestamp()->getTimestampMs());
        } else {
            $observation->classify($destGuid, $genericData->getDestFlags());
        }
    }
}
