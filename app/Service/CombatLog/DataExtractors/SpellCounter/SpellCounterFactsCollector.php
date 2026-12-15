<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitionInterface;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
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
 * The SpellCounter candidates of one combat log file, line by line, from plain data alone: the "spell counter" tricks
 * - a player using a counter ability (Rogue Vanish, Night Elf Shadowmeld, Hunter Feign Death, Mage Invisibility,
 * Rogue Cloak of Shadows) to make an incoming NPC ability fizzle.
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
 * Every window is measured in log time. What the spell catalog decides - a debuff that ran its natural duration, a
 * loss-of-control debuff that explains an abandoned cast, a dispel type a counter cannot strip - is left to
 * {@see \App\Service\CombatLog\FactSet\SpellCounterFactsPersister}, so the facts are every candidate, in the order the
 * lines produced them.
 *
 * @phpstan-type DefinitionRow array{drops_threat: bool, property: string, trigger_aura_spell_ids: list<int>, trigger_cast_spell_ids: list<int>}
 * @phpstan-import-type CandidateRow from SpellCounterFacts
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

    /**
     * Removals older than this are not matched to a later counter trigger. The persister prunes the removals it waits
     * on by EPSILON_MS itself; this only bounds the list, for logs whose timestamps never step back this far.
     */
    public const int REMOVAL_CANDIDATE_MAX_AGE_MS = 5000;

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

    /** @var array<string, array{spellId: int, npcId: int, startedAt: int, debuffSpellIds: array<int, true>}> caster guid => its in-flight cast */
    private array $pendingNpcCasts = [];

    /** @var list<array{ts: int, playerGuid: string, definition: DefinitionRow}> */
    private array $recentCounterCasts = [];

    /**
     * Debuff removals seen *before* the counter cast that caused them - the backward half of the two-sided window.
     *
     * @var list<array{ts: int, playerGuid: string, candidate: int}>
     */
    private array $recentDebuffRemovals = [];

    /** @var list<CandidateRow> */
    private array $candidates = [];

    /**
     * @param list<int> $blockedSpellIds spells never recorded as countered
     */
    public function __construct(
        array                                                       $blockedSpellIds,
        private readonly ?SpellCounterDataExtractorLoggingInterface $log = null,
    ) {
        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);

        $byTriggerSpellId     = [];
        $byTriggerAuraSpellId = [];
        foreach (self::definitions() as $definition) {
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
     * The facts so far; the collector starts over for the next file. Candidates survive a run boundary within the
     * file, the correlation state does not.
     */
    public function finish(): SpellCounterFacts
    {
        $facts = new SpellCounterFacts($this->candidates);

        $this->candidates = [];
        $this->resetCorrelationState();

        return $facts;
    }

    /**
     * The counter definitions as plain data, in {@see SpellCounterDefinitions::all()} order. The Rust port holds the
     * same list; `rust/ingest/tests/fixtures/spellcounter_definitions.json` pins both to it.
     *
     * @return list<DefinitionRow>
     */
    public static function definitions(): array
    {
        return array_values(SpellCounterDefinitions::all()
            ->map(static fn(SpellCounterDefinitionInterface $definition) => [
                'drops_threat'           => $definition->dropsThreat(),
                'property'               => $definition->getProperty()->value,
                'trigger_aura_spell_ids' => array_values(array_map(intval(...), $definition->getTriggerAuraSpellIds())),
                'trigger_cast_spell_ids' => array_values(array_map(intval(...), $definition->getTriggerCastSpellIds())),
            ])
            ->all());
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
            'spellId'        => $spellId,
            'npcId'          => $casterNpcId,
            'startedAt'      => $timestamp,
            'debuffSpellIds' => [],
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
     * A cast that never resolved is a candidate when a counter cast happened while it was in flight; a
     * loss-of-control debuff among the ones that landed on the caster meanwhile vetoes it at apply.
     *
     * @param array{spellId: int, npcId: int, startedAt: int, debuffSpellIds: array<int, true>} $pendingCast
     */
    private function resolveAbandonedCast(int $dungeonId, string $casterGuid, array $pendingCast, int $timestamp): void
    {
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

            if (!isset($this->blockedSpellIds[$pendingCast['spellId']])) {
                $this->candidates[] = [
                    'debuff_spell_ids' => array_keys($pendingCast['debuffSpellIds']),
                    'dungeon_id'       => $dungeonId,
                    'kind'             => SpellCounterFacts::KIND_ABANDONED_CAST,
                    'npc_id'           => $pendingCast['npcId'],
                    'property'         => $counterCast['definition']['property'],
                    'spell_id'         => $pendingCast['spellId'],
                ];
            }

            return;
        }

        $this->log?->extractDataAbandonedCastHasNoCounterInWindow($casterGuid, $pendingCast['spellId']);
    }

    /**
     * A counter trigger closes the backward half of the two-sided window: every debuff removal seen just before it
     * is a candidate again, for this counter.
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
            if ($debuffRemoval['playerGuid'] !== $playerGuid || abs($timestamp - $debuffRemoval['ts']) > self::EPSILON_MS) {
                continue;
            }

            $this->candidates[] = [
                'dungeon_id' => $dungeonId,
                'kind'       => SpellCounterFacts::KIND_LATER_COUNTER,
                'property'   => $definition['property'],
                'removal'    => $debuffRemoval['candidate'],
                'ts'         => $timestamp,
            ];
        }
    }

    private function handleDebuffApplied(?Guid $sourceGuid, ?Guid $destGuid, int $spellId, string $spellName, int $timestamp): void
    {
        // A debuff landing on an NPC mid-cast may explain it abandoning that cast, if its mechanic is loss of control
        $destNpcGuid = $this->npcCreatureGuid($destGuid);
        if ($destNpcGuid !== null) {
            if (isset($this->pendingNpcCasts[$destNpcGuid])) {
                $this->pendingNpcCasts[$destNpcGuid]['debuffSpellIds'][$spellId] = true;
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

    /**
     * A removal is a candidate for each counter triggered just before it (newest first), and stays one for a counter
     * triggered just after it.
     */
    private function handleDebuffRemoved(int $dungeonId, string $playerGuid, int $spellId, int $timestamp): void
    {
        $activeDebuffKey = $this->activeDebuffKey($playerGuid, $spellId);

        $activeDebuff = $this->activeDebuffs[$activeDebuffKey] ?? null;
        if ($activeDebuff === null) {
            return;
        }

        unset($this->activeDebuffs[$activeDebuffKey]);

        $properties = [];
        foreach (array_reverse($this->recentCounterCasts) as $counterCast) {
            if ($counterCast['playerGuid'] === $playerGuid && abs($timestamp - $counterCast['ts']) <= self::EPSILON_MS) {
                $properties[] = $counterCast['definition']['property'];
            }
        }

        // Signature A attributes the fact to the NPC's cast, signature B to the debuff itself
        $attributedSpellId  = $activeDebuff['linkedNpcCastSpellId'] ?? $spellId;
        $this->candidates[] = [
            'attributed_spell_id' => $attributedSpellId,
            'blocked'             => isset($this->blockedSpellIds[$attributedSpellId]),
            'dungeon_id'          => $dungeonId,
            'kind'                => SpellCounterFacts::KIND_REMOVAL,
            'lifetime_ms'         => $timestamp - $activeDebuff['appliedAt'],
            'npc_id'              => $activeDebuff['npcId'],
            'properties'          => $properties,
            'removed_spell_id'    => $spellId,
            'signature'           => $activeDebuff['linkedNpcCastSpellId'] === null ? 'B' : 'A',
            'ts'                  => $timestamp,
        ];

        $this->recentDebuffRemovals[] = [
            'ts'         => $timestamp,
            'playerGuid' => $playerGuid,
            'candidate'  => count($this->candidates) - 1,
        ];
        $this->recentDebuffRemovals = $this->pruneByAge($this->recentDebuffRemovals, $timestamp, self::REMOVAL_CANDIDATE_MAX_AGE_MS);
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
