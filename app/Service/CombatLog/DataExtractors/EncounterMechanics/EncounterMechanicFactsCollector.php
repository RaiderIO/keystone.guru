<?php

namespace App\Service\CombatLog\DataExtractors\EncounterMechanics;

use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthContext;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Range;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Damage\DamageInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Missed\MissedInterface;
use Wotuu\WowCombatLog\Guid\MissType\Absorb;
use Wotuu\WowCombatLog\SpecialEvents\EncounterEnd\EncounterEndInterface;
use Wotuu\WowCombatLog\SpecialEvents\EncounterStart\EncounterStartInterface;
use Wotuu\WowCombatLog\SpecialEvents\SpecialEvent;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;

/**
 * Turns the parsed events of one combat log file into its EncounterMechanic facts: no database, no clock, no state
 * beyond the file. One {@see EncounterObservation} per boss encounter attempt; an attempt without an ENCOUNTER_END in
 * the file is dropped. The Rust `ingest facts` subprocess is a port of this class; keep them in step.
 */
final class EncounterMechanicFactsCollector
{
    private const string EVENT_SPELL_SUMMON       = 'SPELL_SUMMON';
    private const string EVENT_SPELL_AURA_APPLIED = 'SPELL_AURA_APPLIED';

    private const string EVENT_SPELL_CAST_START = 'SPELL_CAST_START';

    private const array CAST_EVENTS = [
        self::EVENT_SPELL_CAST_START => true,
        'SPELL_CAST_SUCCESS'         => true,
    ];

    /** SWING_DAMAGE_LANDED repeats SWING_DAMAGE from the target's side and is left out so a swing counts once */
    private const array DAMAGE_EVENTS = [
        'SPELL_DAMAGE'          => true,
        'SPELL_PERIODIC_DAMAGE' => true,
        'SPELL_BUILDING_DAMAGE' => true,
        'RANGE_DAMAGE'          => true,
        'SWING_DAMAGE'          => true,
    ];

    /** @var array<int, true> */
    private readonly array $blockedSpellIds;

    private ?EncounterObservation $encounterObservation = null;

    /** @var list<EncounterObservationRow> */
    private array $observations = [];

    /**
     * @param list<int> $blockedSpellIds the spells whose casts are left out of the cast counts
     */
    public function __construct(array $blockedSpellIds)
    {
        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);
    }

    public function extract(NpcWorthContext $context, BaseEvent $parsedEvent): void
    {
        if ($this->encounterObservation === null) {
            if ($parsedEvent instanceof EncounterStartInterface) {
                $this->startEncounter($context, $parsedEvent);
            }

            return;
        }

        if ($parsedEvent instanceof CombatLogEvent) {
            $this->extractCombatLogEvent($this->encounterObservation, $parsedEvent);
        } elseif ($parsedEvent instanceof UnitDied && $parsedEvent->getEventName() === SpecialEvent::SPECIAL_EVENT_UNIT_DIED) {
            $this->encounterObservation->recordDeath(
                $parsedEvent->getGenericData()->getDestGuidRaw(),
                $parsedEvent->getTimestamp()->getTimestampMs(),
            );
        } elseif ($parsedEvent instanceof EncounterEndInterface) {
            $this->endEncounter($this->encounterObservation, $parsedEvent);
        } elseif ($parsedEvent instanceof EncounterStartInterface) {
            // The previous attempt never ended in this file
            $this->startEncounter($context, $parsedEvent);
        }
    }

    /**
     * The facts of the file so far; the collector starts over for the next file.
     */
    public function finish(): EncounterMechanicFacts
    {
        $facts = new EncounterMechanicFacts($this->observations);

        $this->encounterObservation = null;
        $this->observations         = [];

        return $facts;
    }

    private function startEncounter(NpcWorthContext $context, EncounterStartInterface&BaseEvent $encounterStart): void
    {
        $this->encounterObservation = new EncounterObservation(
            $encounterStart->getEncounterId(),
            $context->dungeonId,
            $context->keyLevel,
            $context->affixIds,
            $encounterStart->getTimestamp()->getTimestampMs(),
        );
    }

    private function endEncounter(EncounterObservation $encounterObservation, EncounterEndInterface&BaseEvent $encounterEnd): void
    {
        $this->encounterObservation = null;

        if ($encounterEnd->getEncounterId() !== $encounterObservation->encounterId) {
            return;
        }

        $encounterEndMs       = $encounterEnd->getTimestamp()->getTimestampMs();
        $this->observations[] = new EncounterObservationRow(
            $encounterObservation->affixIds,
            (string)json_encode($encounterObservation->toData($encounterEndMs)),
            $encounterObservation->dungeonId,
            $encounterEndMs - $encounterObservation->startMs,
            $encounterObservation->encounterId,
            $encounterObservation->keyLevel,
            $encounterEnd->getSuccess() === 1,
        );
    }

    private function extractCombatLogEvent(EncounterObservation $encounterObservation, CombatLogEvent $combatLogEvent): void
    {
        $timestampMs = $combatLogEvent->getTimestamp()->getTimestampMs();
        $genericData = $combatLogEvent->getGenericData();
        $sourceGuid  = $genericData->getSourceGuidRaw();
        $destGuid    = $genericData->getDestGuidRaw();

        $encounterObservation->seeUnit($sourceGuid, $genericData->getSourceFlags(), $timestampMs);
        $encounterObservation->seeUnit($destGuid, $genericData->getDestFlags(), $timestampMs);

        if ($combatLogEvent instanceof AdvancedCombatLogEvent) {
            $advancedData = $combatLogEvent->getAdvancedData();
            $infoGuid     = $advancedData->getInfoGuidRaw();
            if (str_starts_with($infoGuid, 'Player-')) {
                $encounterObservation->recordPlayerPosition(
                    $infoGuid,
                    $advancedData->getPositionX(),
                    $advancedData->getPositionY(),
                    $advancedData->getUiMapId(),
                    $timestampMs,
                );
            } elseif ($encounterObservation->isTracked($infoGuid)) {
                if (str_starts_with($advancedData->getOwnerGuidRaw(), 'Player-')) {
                    $encounterObservation->markPlayerOwned($infoGuid);
                } else {
                    if (!$encounterObservation->hasStartHealth($infoGuid)) {
                        $encounterObservation->recordStartHealth(
                            $infoGuid,
                            $advancedData->getCurrentHP() + $advancedData->getAbsorb() + ($infoGuid === $destGuid ? $this->getHitSize($combatLogEvent) : 0),
                            $advancedData->getMaxHP(),
                        );
                    }

                    $encounterObservation->recordHealth($infoGuid, $advancedData->getCurrentHP(), $advancedData->getMaxHP(), $timestampMs);
                }
            }
        } elseif (!$encounterObservation->hasStartHealth($destGuid) && $encounterObservation->isTracked($destGuid)) {
            $suffix = $combatLogEvent->getSuffix();
            if ($suffix instanceof MissedInterface && $suffix->getMissType() instanceof Absorb) {
                $encounterObservation->recordAbsorbedHit($destGuid, $suffix->getAmountMissed());
            }
        }

        $eventName = $combatLogEvent->getEventName();
        if (isset(self::DAMAGE_EVENTS[$eventName])) {
            if ($encounterObservation->isTracked($destGuid) &&
                $encounterObservation->isPlayerSource($sourceGuid, $genericData->getSourceFlags())) {
                $encounterObservation->recordPlayerDamage($destGuid, $timestampMs);
            }
        } elseif ($eventName === self::EVENT_SPELL_AURA_APPLIED) {
            $prefix = $combatLogEvent->getPrefix();
            if ($prefix instanceof Range &&
                $encounterObservation->isTracked($destGuid) &&
                !$encounterObservation->isPlayerSource($sourceGuid, $genericData->getSourceFlags())) {
                $encounterObservation->recordAuraApplied($destGuid, $prefix->getSpellId(), $timestampMs);
            }
        } elseif (isset(self::CAST_EVENTS[$eventName])) {
            $prefix = $combatLogEvent->getPrefix();
            if ($prefix instanceof Range && !isset($this->blockedSpellIds[$prefix->getSpellId()])) {
                $encounterObservation->recordCast($sourceGuid, $prefix->getSpellId(), $eventName === self::EVENT_SPELL_CAST_START, $timestampMs);
            }
        } elseif ($eventName === self::EVENT_SPELL_SUMMON) {
            $encounterObservation->recordSummon(
                $sourceGuid,
                EncounterObservation::isPlayerControlled($sourceGuid, $genericData->getSourceFlags()),
                $destGuid,
            );
        }
    }

    /**
     * What a damage event took off its target's health and absorb shield together.
     */
    private function getHitSize(CombatLogEvent $combatLogEvent): int
    {
        $suffix = $combatLogEvent->getSuffix();
        if (!$suffix instanceof DamageInterface) {
            return 0;
        }

        // Overkill is -1 for a non-lethal hit
        return $suffix->getAmount() - max(0, $suffix->getOverKill()) + $suffix->getAbsorbed();
    }
}
