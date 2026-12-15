<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Range;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBase;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraRefresh;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraRemoved\AuraRemovedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\CastFailed;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\CastStart;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\CastSuccess;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Interrupt;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Guid;
use Wotuu\WowCombatLog\Guid\Player;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeEnd;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

/**
 * The SpellCounter facts of one combat log file, line by line, from plain data alone: the "spell counter" tricks - a
 * player using a counter ability (Rogue Vanish, Night Elf Shadowmeld, Hunter Feign Death, Mage Invisibility, Rogue
 * Cloak of Shadows) to make an incoming NPC ability fizzle.
 *
 * A counter is triggered by its own SPELL_CAST_SUCCESS, by a player buff SPELL_AURA_APPLIED, or by both - see
 * SpellCounterDefinitionInterface::getTriggerAuraSpellIds(). Three signatures are recognized from there:
 * - A: an NPC targeting debuff (applied with a nil source guid, linked back to the NPC's SPELL_CAST_START) is dropped
 *   within EPSILON_MS of a counter trigger. The fact attaches to the NPC's *cast* spell id.
 * - B: an NPC-sourced debuff (a channel, or - for Cloak of Shadows - a stripped magic debuff) on the counter-caster is
 *   removed within EPSILON_MS of the counter trigger, well before its natural duration. The fact attaches to the
 *   debuff's own spell id.
 * - C: an NPC SPELL_CAST_START never reaches SPELL_CAST_SUCCESS and the same caster starts a fresh cast shortly after
 *   a counter trigger, with no other explanation (no fail, no interrupt, no death, no loss-of-control debuff on the
 *   caster). Only counters that drop threat can produce this signature.
 *
 * Every window is measured in log time.
 *
 * @phpstan-import-type DefinitionRow from SpellCounterReference
 */
final class SpellCounterFactsCollector
{
    /**
     * Two-sided window between a counter cast and the debuff removal it caused. The server handles both in the same
     * tick, so every verified true positive correlates within 0-1 ms; a churning AoE debuff whose natural removal
     * landed 392 ms from an unrelated Vanish was the only observed false positive, so 100 ms keeps ample slack
     * without admitting coincidences.
     */
    public const int EPSILON_MS = 100;

    /** @var int Window in which a nil-source debuff is linked back to a temporally adjacent NPC SPELL_CAST_START. */
    public const int CAST_START_LINK_WINDOW_MS = 500;

    /** @var int Maximum gap between a counter cast and the CAST_START that supersedes an abandoned cast. */
    public const int C_SUPERSEDE_WINDOW_MS = 3000;

    /** @var int Pending NPC casts older than this are considered stale and are evicted without resolving. */
    public const int PENDING_CAST_MAX_AGE_MS = 15000;

    /** @var int Debuffs older than this are pruned; no counter is attributed to them. */
    public const int ACTIVE_DEBUFF_MAX_AGE_MS = 300000;

    /** @var array<int, true> */
    private readonly array $blockedSpellIds;

    /** @var array<int, DefinitionRow> keyed by trigger cast spell id */
    private readonly array $definitionsByTriggerSpellId;

    /** @var array<int, DefinitionRow> keyed by trigger player buff aura spell id */
    private readonly array $definitionsByTriggerAuraSpellId;

    /** @var array<string, array{appliedAt: int, npcId: int|null, linkedNpcCastSpellId: int|null}> player guid-spell id => debuff */
    private array $activeDebuffs = [];

    /** @var list<array{ts: int, npcId: int, spellId: int, spellName: string}> */
    private array $recentNpcCastStarts = [];

    /** @var array<string, array{spellId: int, npcId: int, startedAt: int, disturbed: bool}> caster guid => its in-flight cast */
    private array $pendingNpcCasts = [];

    /** @var list<array{ts: int, playerGuid: string, definition: DefinitionRow}> */
    private array $recentCounterCasts = [];

    /**
     * Debuff removals seen *before* the counter cast that caused them - the backward half of the two-sided window.
     *
     * @var list<array{ts: int, playerGuid: string, attributedSpellId: int, removedSpellId: int, npcId: int|null, signature: string}>
     */
    private array $recentDebuffRemovals = [];

    /** @var array<string, array{dungeon_id: int, npc_id: int|null, property: string, spell_id: int}> */
    private array $counters = [];

    /**
     * @param list<int> $blockedSpellIds spells never recorded as countered
     */
    public function __construct(
        private readonly SpellCounterReference                      $reference,
        array                                                       $blockedSpellIds,
        private readonly ?SpellCounterDataExtractorLoggingInterface $log = null,
    ) {
        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);

        $byTriggerSpellId     = [];
        $byTriggerAuraSpellId = [];
        foreach ($reference->definitions as $definition) {
            foreach ($definition['trigger_cast_spell_ids'] as $spellId) {
                $byTriggerSpellId[$spellId] = $definition;
            }

            foreach ($definition['trigger_aura_spell_ids'] as $spellId) {
                $byTriggerAuraSpellId[$spellId] = $definition;
            }
        }

        $this->definitionsByTriggerSpellId     = $byTriggerSpellId;
        $this->definitionsByTriggerAuraSpellId = $byTriggerAuraSpellId;
    }

    public function extract(int $dungeonId, BaseEvent $parsedEvent): void
    {
        // A new run invalidates every in-flight correlation
        if ($parsedEvent instanceof ChallengeModeStart ||
            $parsedEvent instanceof ChallengeModeEnd ||
            $parsedEvent instanceof ZoneChange) {
            $this->resetCorrelationState();

            return;
        }

        // UnitDestroyed and PartyKill extend UnitDied - a dead caster explains its abandoned cast
        if ($parsedEvent instanceof UnitDied) {
            $destGuid = $parsedEvent->getGenericData()->getDestGuid();
            if ($destGuid !== null) {
                unset($this->pendingNpcCasts[$destGuid->getGuid()]);
            }

            return;
        }

        if (!($parsedEvent instanceof CombatLogEvent)) {
            return;
        }

        // Range carries the spell id/name and is the ancestor of the Spell, SpellPeriodic and SpellBuilding prefixes
        $prefix = $parsedEvent->getPrefix();
        if (!($prefix instanceof Range)) {
            return;
        }

        $suffix      = $parsedEvent->getSuffix();
        $genericData = $parsedEvent->getGenericData();

        // Both guids are fetched inside each dispatch arm, not above it - most lines reaching here match no arm
        if ($suffix instanceof CastStart) {
            $sourceGuid = $genericData->getSourceGuid();
            if ($sourceGuid instanceof Creature && $this->npcCreatureGuid($sourceGuid) !== null) {
                $this->handleNpcCastStart($dungeonId, $sourceGuid->getGuid(), $sourceGuid->getId(), $prefix->getSpellId(), $prefix->getSpellName(), $this->timestampMs($parsedEvent));
            }
        } elseif ($suffix instanceof CastSuccess) {
            $sourceGuid = $genericData->getSourceGuid();
            if ($sourceGuid instanceof Player) {
                $this->handleCounterTrigger($dungeonId, $this->definitionsByTriggerSpellId, $sourceGuid->getGuid(), $prefix->getSpellId(), $this->timestampMs($parsedEvent));
            } else {
                $sourceNpcGuid = $this->npcCreatureGuid($sourceGuid);
                if ($sourceNpcGuid !== null) {
                    // The cast resolved - it needs no further explanation
                    unset($this->pendingNpcCasts[$sourceNpcGuid]);
                }
            }
        } elseif ($suffix instanceof CastFailed) {
            $sourceNpcGuid = $this->npcCreatureGuid($genericData->getSourceGuid());
            if ($sourceNpcGuid !== null) {
                unset($this->pendingNpcCasts[$sourceNpcGuid]);
            }
        } elseif ($suffix instanceof Interrupt) {
            // The interrupted caster is the *destination* of a SPELL_INTERRUPT
            $destNpcGuid = $this->npcCreatureGuid($genericData->getDestGuid());
            if ($destNpcGuid !== null) {
                unset($this->pendingNpcCasts[$destNpcGuid]);
            }
        } elseif ($suffix instanceof AuraAppliedInterface) {
            if ($suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF) {
                $this->handleDebuffApplied($genericData->getSourceGuid(), $genericData->getDestGuid(), $prefix->getSpellId(), $prefix->getSpellName(), $this->timestampMs($parsedEvent));
            } else {
                $destGuid = $genericData->getDestGuid();
                if ($destGuid instanceof Player) {
                    $this->handleCounterTrigger($dungeonId, $this->definitionsByTriggerAuraSpellId, $destGuid->getGuid(), $prefix->getSpellId(), $this->timestampMs($parsedEvent));
                }
            }
        } elseif ($suffix instanceof AuraRemovedInterface) {
            if ($suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF) {
                $destGuid = $genericData->getDestGuid();
                if ($destGuid instanceof Player) {
                    $this->handleDebuffRemoved($dungeonId, $destGuid->getGuid(), $prefix->getSpellId(), $this->timestampMs($parsedEvent));
                }
            }
        } elseif ($suffix instanceof AuraRefresh) {
            // A refresh restarts the debuff's duration - without this, a genuinely countered removal after a
            // refresh would be rejected by the natural-expiry guard for outliving its single-application duration
            if ($suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF) {
                $destGuid = $genericData->getDestGuid();
                if ($destGuid instanceof Player) {
                    $activeDebuffKey = $this->activeDebuffKey($destGuid->getGuid(), $prefix->getSpellId());
                    if (isset($this->activeDebuffs[$activeDebuffKey])) {
                        $this->activeDebuffs[$activeDebuffKey]['appliedAt'] = $this->timestampMs($parsedEvent);
                    }
                }
            }
        }
    }

    /**
     * The facts so far; the collector starts over for the next file. Detections survive a run boundary within the
     * file, the correlation state does not.
     */
    public function finish(): SpellCounterFacts
    {
        $facts = new SpellCounterFacts(array_values($this->counters));

        $this->counters = [];
        $this->resetCorrelationState();

        return $facts;
    }

    /**
     * Signature C: resolve the previous, unresolved cast of this caster before recording the new one.
     */
    private function handleNpcCastStart(int $dungeonId, string $casterGuid, int $casterNpcId, int $spellId, string $spellName, int $timestamp): void
    {
        $pendingCast = $this->pendingNpcCasts[$casterGuid] ?? null;
        if ($pendingCast !== null) {
            $this->resolveAbandonedCast($dungeonId, $casterGuid, $pendingCast, $timestamp);
        }

        $this->pendingNpcCasts[$casterGuid] = [
            'spellId'   => $spellId,
            'npcId'     => $casterNpcId,
            'startedAt' => $timestamp,
            'disturbed' => false,
        ];
        $this->pendingNpcCasts = array_filter(
            $this->pendingNpcCasts,
            static fn(array $pendingCast) => $timestamp - $pendingCast['startedAt'] <= self::PENDING_CAST_MAX_AGE_MS,
        );

        $this->recentNpcCastStarts[] = [
            'ts'        => $timestamp,
            'npcId'     => $casterNpcId,
            'spellId'   => $spellId,
            'spellName' => $spellName,
        ];
        $this->recentNpcCastStarts = $this->pruneByAge($this->recentNpcCastStarts, $timestamp, self::CAST_START_LINK_WINDOW_MS);
    }

    /**
     * A cast that never resolved counts as countered only when nothing else explains it and a counter cast happened
     * while it was in flight.
     *
     * @param array{spellId: int, npcId: int, startedAt: int, disturbed: bool} $pendingCast
     */
    private function resolveAbandonedCast(int $dungeonId, string $casterGuid, array $pendingCast, int $timestamp): void
    {
        if ($pendingCast['disturbed']) {
            $this->log?->extractDataAbandonedCastWasDisturbed($casterGuid, $pendingCast['spellId']);

            return;
        }

        $ageMs = $timestamp - $pendingCast['startedAt'];
        if ($ageMs > self::PENDING_CAST_MAX_AGE_MS) {
            $this->log?->extractDataAbandonedCastTooOld($casterGuid, $pendingCast['spellId'], $ageMs);

            return;
        }

        foreach (array_reverse($this->recentCounterCasts) as $counterCast) {
            // A counter that does not drop threat gives the NPC no reason to give up on its cast
            if (!$counterCast['definition']['drops_threat']) {
                continue;
            }

            // The counter must have happened while the cast was in flight - a hair before it started is allowed
            // because same-instant ordering in the combat log is arbitrary
            if ($counterCast['ts'] - $pendingCast['startedAt'] < -self::EPSILON_MS) {
                continue;
            }

            $supersedeGapMs = $timestamp - $counterCast['ts'];
            if ($supersedeGapMs < 0 || $supersedeGapMs > self::C_SUPERSEDE_WINDOW_MS) {
                continue;
            }

            $this->recordCounter($dungeonId, 'C', $pendingCast['spellId'], $counterCast['definition'], $counterCast['playerGuid'], $pendingCast['npcId']);

            return;
        }

        $this->log?->extractDataAbandonedCastHasNoCounterInWindow($casterGuid, $pendingCast['spellId']);
    }

    /**
     * A counter trigger - its own cast, or the buff aura marking the moment it takes effect - closes the backward
     * half of the two-sided window: debuff removals seen just before it are attributed retroactively.
     *
     * @param array<int, DefinitionRow> $definitionsBySpellId
     */
    private function handleCounterTrigger(int $dungeonId, array $definitionsBySpellId, string $playerGuid, int $spellId, int $timestamp): void
    {
        $definition = $definitionsBySpellId[$spellId] ?? null;
        if ($definition === null) {
            return;
        }

        $this->recentCounterCasts[] = [
            'ts'         => $timestamp,
            'playerGuid' => $playerGuid,
            'definition' => $definition,
        ];
        $this->recentCounterCasts = $this->pruneByAge($this->recentCounterCasts, $timestamp, self::C_SUPERSEDE_WINDOW_MS);

        foreach ($this->recentDebuffRemovals as $debuffRemoval) {
            if ($debuffRemoval['playerGuid'] !== $playerGuid) {
                continue;
            }

            if (abs($timestamp - $debuffRemoval['ts']) > self::EPSILON_MS) {
                continue;
            }

            if (!$this->isStrippableDebuff($definition, $debuffRemoval['removedSpellId'])) {
                continue;
            }

            $this->recordCounter($dungeonId, $debuffRemoval['signature'], $debuffRemoval['attributedSpellId'], $definition, $playerGuid, $debuffRemoval['npcId']);
        }
    }

    private function handleDebuffApplied(?Guid $sourceGuid, ?Guid $destGuid, int $spellId, string $spellName, int $timestamp): void
    {
        // A loss-of-control debuff landing on an NPC mid-cast is a possible explanation for it abandoning that cast.
        // Plain damage/utility debuffs land on trash near-constantly and are not disqualifying.
        $destNpcGuid = $this->npcCreatureGuid($destGuid);
        if ($destNpcGuid !== null) {
            if (isset($this->pendingNpcCasts[$destNpcGuid]) && ($this->reference->spells[$spellId]['cast_disturbing'] ?? false)) {
                $this->pendingNpcCasts[$destNpcGuid]['disturbed'] = true;
            }

            return;
        }

        if (!($destGuid instanceof Player)) {
            return;
        }

        // Only NPC-inflicted debuffs are interesting - a nil source is how targeting debuffs are logged
        if ($sourceGuid !== null && $this->npcCreatureGuid($sourceGuid) === null) {
            return;
        }

        $linkedNpcCast = $sourceGuid === null ? $this->findLinkedNpcCast($spellName, $timestamp) : null;

        $this->activeDebuffs[$this->activeDebuffKey($destGuid->getGuid(), $spellId)] = [
            'appliedAt'            => $timestamp,
            'npcId'                => $sourceGuid instanceof Creature ? $sourceGuid->getId() : ($linkedNpcCast['npcId'] ?? null),
            'linkedNpcCastSpellId' => $linkedNpcCast['spellId'] ?? null,
        ];
        $this->activeDebuffs = array_filter(
            $this->activeDebuffs,
            static fn(array $activeDebuff) => $timestamp - $activeDebuff['appliedAt'] <= self::ACTIVE_DEBUFF_MAX_AGE_MS,
        );
    }

    private function handleDebuffRemoved(int $dungeonId, string $playerGuid, int $spellId, int $timestamp): void
    {
        $activeDebuffKey = $this->activeDebuffKey($playerGuid, $spellId);

        $activeDebuff = $this->activeDebuffs[$activeDebuffKey] ?? null;
        if ($activeDebuff === null) {
            return;
        }

        unset($this->activeDebuffs[$activeDebuffKey]);

        // Signature A attributes the fact to the NPC's cast, signature B to the debuff itself
        $attributedSpellId = $activeDebuff['linkedNpcCastSpellId'] ?? $spellId;
        $signature         = $activeDebuff['linkedNpcCastSpellId'] === null ? 'B' : 'A';
        $observedLifetime  = $timestamp - $activeDebuff['appliedAt'];

        // The duration is that of the debuff that was actually removed, not of the cast it is attributed to
        $duration = $this->reference->spells[$spellId]['duration_ms'] ?? null;
        if ($duration !== null && $observedLifetime >= $duration - self::EPSILON_MS) {
            $this->log?->extractDataDebuffExpiredNaturally($spellId, $observedLifetime, $duration);

            return;
        }

        foreach (array_reverse($this->recentCounterCasts) as $counterCast) {
            if ($counterCast['playerGuid'] !== $playerGuid) {
                continue;
            }

            if (abs($timestamp - $counterCast['ts']) > self::EPSILON_MS) {
                continue;
            }

            if (!$this->isStrippableDebuff($counterCast['definition'], $spellId)) {
                continue;
            }

            $this->recordCounter($dungeonId, $signature, $attributedSpellId, $counterCast['definition'], $playerGuid, $activeDebuff['npcId']);

            return;
        }

        // No counter cast yet - it may still arrive within EPSILON_MS
        $this->recentDebuffRemovals[] = [
            'ts'                => $timestamp,
            'playerGuid'        => $playerGuid,
            'attributedSpellId' => $attributedSpellId,
            'removedSpellId'    => $spellId,
            'npcId'             => $activeDebuff['npcId'],
            'signature'         => $signature,
        ];
        $this->recentDebuffRemovals = array_values(array_filter(
            $this->recentDebuffRemovals,
            static fn(array $debuffRemoval) => $timestamp - $debuffRemoval['ts'] <= self::EPSILON_MS,
        ));
    }

    /**
     * @param DefinitionRow $definition
     */
    private function recordCounter(int $dungeonId, string $signature, int $spellId, array $definition, string $playerGuid, ?int $npcId): void
    {
        if (isset($this->blockedSpellIds[$spellId])) {
            return;
        }

        $property = $definition['property'];
        $dedupKey = sprintf('%d-%s', $spellId, $property);

        if (isset($this->counters[$dedupKey])) {
            $this->log?->extractDataCounterAlreadyQueued($spellId, $property);

            return;
        }

        $this->counters[$dedupKey] = [
            'dungeon_id' => $dungeonId,
            'npc_id'     => $npcId,
            'property'   => $property,
            'spell_id'   => $spellId,
        ];

        $this->log?->extractDataDetectedSpellCounter($signature, $spellId, $property, $playerGuid);
    }

    /**
     * A targeting debuff is logged with a nil source guid - it is linked back to the NPC cast that applied it by
     * temporal adjacency, preferring an exact spell name match.
     *
     * @return array{spellId: int, npcId: int}|null
     */
    private function findLinkedNpcCast(string $spellName, int $timestamp): ?array
    {
        $fallback = null;

        foreach (array_reverse($this->recentNpcCastStarts) as $npcCastStart) {
            if (abs($timestamp - $npcCastStart['ts']) > self::CAST_START_LINK_WINDOW_MS) {
                continue;
            }

            if ($npcCastStart['spellName'] === $spellName) {
                return ['spellId' => $npcCastStart['spellId'], 'npcId' => $npcCastStart['npcId']];
            }

            $fallback ??= ['spellId' => $npcCastStart['spellId'], 'npcId' => $npcCastStart['npcId']];
        }

        return $fallback;
    }

    /**
     * Whether the removal of this debuff can be attributed to the given counter. Counters that drop threat make the
     * NPC give up on the player whatever it had applied, so nothing rules them out; Cloak of Shadows can only strip
     * magic, so a poison or disease falling off in its window is provably not its doing.
     *
     * Only a dispel type that positively contradicts the counter rejects - an unresolved one (`n_a`, `unknown`, or
     * the empty string a combat-log-created spell carries until its Wowhead data is fetched) passes. Being
     * permissive here mirrors the loss-of-control veto: the spells this extractor discovers are precisely the ones
     * with no fetched data yet, and the observation staleness window self-corrects rare misattributions.
     *
     * @param DefinitionRow $definition
     */
    private function isStrippableDebuff(array $definition, int $removedSpellId): bool
    {
        if ($definition['unstrippable_dispel_types'] === []) {
            return true;
        }

        $dispelType = $this->reference->spells[$removedSpellId]['dispel_type'] ?? null;
        if ($dispelType === null || !in_array($dispelType, $definition['unstrippable_dispel_types'], true)) {
            return true;
        }

        $this->log?->extractDataDebuffNotStrippableByCounter($removedSpellId, $definition['property'], $dispelType);

        return false;
    }

    /**
     * @return string|null The guid string when this is an actual creature - not a pet, vehicle or game object
     */
    private function npcCreatureGuid(?Guid $guid): ?string
    {
        return $guid instanceof Creature && $guid->getUnitType() === Creature::CREATURE_UNIT_TYPE_CREATURE
            ? $guid->getGuid()
            : null;
    }

    private function activeDebuffKey(string $destPlayerGuid, int $spellId): string
    {
        return sprintf('%s-%d', $destPlayerGuid, $spellId);
    }

    private function timestampMs(CombatLogEvent $parsedEvent): int
    {
        return $parsedEvent->getTimestamp()->getTimestampMs();
    }

    /**
     * Drops entries older than $maxAgeMs from the head of a chronologically appended list.
     *
     * @template TItem of array{ts: int}
     *
     * @param  list<TItem> $items
     * @return list<TItem>
     */
    private function pruneByAge(array $items, int $timestamp, int $maxAgeMs): array
    {
        $drop  = 0;
        $count = count($items);
        while ($drop < $count && $timestamp - $items[$drop]['ts'] > $maxAgeMs) {
            $drop++;
        }

        return $drop === 0 ? $items : array_slice($items, $drop);
    }

    private function resetCorrelationState(): void
    {
        $this->activeDebuffs        = [];
        $this->recentNpcCastStarts  = [];
        $this->pendingNpcCasts      = [];
        $this->recentCounterCasts   = [];
        $this->recentDebuffRemovals = [];
    }
}
