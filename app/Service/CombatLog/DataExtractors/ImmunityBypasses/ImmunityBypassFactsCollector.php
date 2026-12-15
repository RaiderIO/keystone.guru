<?php

namespace App\Service\CombatLog\DataExtractors\ImmunityBypasses;

use InvalidArgumentException;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Range;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\SpellPeriodic;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraBase;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraRemoved\AuraRemovedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\CastSuccess;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Damage\DamageInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\DamageLanded\DamageLandedInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\DamageLandedSupport\DamageLandedSupportInterface;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\DamageSupport\DamageSupportInterface;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Guid;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeEnd;
use Wotuu\WowCombatLog\SpecialEvents\ChallengeModeStart;
use Wotuu\WowCombatLog\SpecialEvents\ZoneChange;

/**
 * Detects NPC abilities that land on a player *despite* an active immunity - the rare, genuinely useful inverse of
 * "this cooldown stops everything". Full immunities stopping a mechanic is assumed knowledge; a mechanic that goes
 * through one is what a route author needs to be warned about.
 *
 * A window is opened by the SPELL_AURA_APPLIED of a known immunity buff on a player and closed by its
 * SPELL_AURA_REMOVED. Any NPC-sourced harmful event landing on that same player inside the window - and covered by
 * what the immunity actually protects against, see {@see ImmunityDefinitionInterface} - is a bypass.
 *
 * A hit is only counted when it is unambiguously *inside* the window: detections are held as candidates and both ends
 * of the window are shrunk by EPSILON_MS, because the log orders same-tick lines arbitrarily and an aura application
 * or expiry sharing a tick with a hit cannot be told apart from the hit landing just outside the window.
 *
 * SPELL_MISSED is the immunity doing its job and is ignored by construction: only events that actually landed
 * (SPELL_DAMAGE, a harmful SPELL_AURA_APPLIED) are ever considered.
 *
 * File-scoped and from plain data alone: every timestamp is the log's own, in epoch milliseconds, and the immunities
 * are the reference's rows of {@see ImmunityDefinitions::toRows()}.
 *
 * @phpstan-import-type ImmunityDefinitionRow from ImmunityDefinitions
 */
final class ImmunityBypassFactsCollector
{
    /**
     * Slack at both ends of an immunity window. The same value the counter detector settled on: correlated lines land
     * in the same server tick (0-1 ms apart), so 100 ms discards the genuinely ambiguous boundary cases while leaving
     * the interior of even the shortest immunity (Anti-Magic Shell, 5 s) almost entirely usable.
     */
    public const int EPSILON_MS = 100;

    /**
     * How long a remembered NPC cast stays usable for provenance. Nothing that resolved longer ago than this is
     * still in flight, and the map must not grow without bound.
     */
    public const int CAST_PROVENANCE_MAX_AGE_MS = 15000;

    /** @var int How many resolutions of the same ability by the same caster are kept - enough to cover overlap. */
    private const int CAST_PROVENANCE_MAX_PER_ABILITY = 8;

    /** @var array<int, true> */
    private readonly array $blockedSpellIds;

    /** @var array<int, ImmunityDefinitionRow> Keyed by immunity buff spell id. */
    private readonly array $definitionsByBuffSpellId;

    /**
     * Immunity windows currently open, keyed by the player guid they belong to. A player can hold several at once
     * (Blessing of Protection layered under Divine Shield), and a hit is judged against each of them separately.
     *
     * @var array<string, list<array{definition: ImmunityDefinitionRow, buffSpellId: int, appliedAtMs: int, candidates: list<array{spellId: int, npcId: int, dungeonId: int, tsMs: int}>}>>
     */
    private array $activeImmunityWindows = [];

    /**
     * When each NPC ability recently *resolved*, keyed by caster guid + spell id, as epoch milliseconds. A hit whose
     * ability resolved before the immunity went up was already in flight and is not a bypass - see the check in
     * recordBypassCandidates. Several timestamps are kept per key because a re-cast must not hide the earlier,
     * still-in-flight one.
     *
     * Ordered oldest-first: PHP preserves insertion order and every remember re-inserts its key at the back, so the
     * front is always the least recently touched entry and expiry is a walk from there rather than a rebuild of the
     * whole map - see expireProvenance. This is the hottest structure here: it is written on every NPC
     * SPELL_CAST_SUCCESS.
     *
     * @var array<string, array<int, int>>
     */
    private array $recentNpcCastSuccesses = [];

    /** @var array<string, array{dungeon_id: int, npc_id: int, property: string, spell_id: int}> */
    private array $bypasses = [];

    /**
     * @param list<int>                   $blockedSpellIds     spells whose bypasses are left out
     * @param list<ImmunityDefinitionRow> $immunityDefinitions the immunities whose bypasses are detected
     *
     * @throws InvalidArgumentException without immunity definitions
     */
    public function __construct(array $blockedSpellIds, array $immunityDefinitions)
    {
        if ($immunityDefinitions === []) {
            throw new InvalidArgumentException('No immunity definitions');
        }

        $this->blockedSpellIds = array_fill_keys($blockedSpellIds, true);

        $definitionsByBuffSpellId = [];
        foreach ($immunityDefinitions as $definition) {
            foreach ($definition['buff_spell_ids'] as $buffSpellId) {
                $definitionsByBuffSpellId[$buffSpellId] = $definition;
            }
        }

        $this->definitionsByBuffSpellId = $definitionsByBuffSpellId;
    }

    public function extract(int $dungeonId, BaseEvent $parsedEvent): void
    {
        // A new run invalidates every open window - but not the candidates gathered inside them, which are as good as
        // a window that expired on its own
        if ($parsedEvent instanceof ChallengeModeStart ||
            $parsedEvent instanceof ChallengeModeEnd ||
            $parsedEvent instanceof ZoneChange) {
            $this->closeAllImmunityWindows();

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
        $timestampMs = $parsedEvent->getTimestamp()->getTimestampMs();

        // Remembered unconditionally: provenance is needed for casts that resolved *before* a window even opened.
        // sourceGuid is only parsed once the raw prefix confirms it could even be a creature.
        if ($suffix instanceof CastSuccess) {
            if (Guid::isCreatureGuidString($genericData->getSourceGuidRaw())) {
                $sourceGuid = $genericData->getSourceGuid();
                if ($this->isNpcCreature($sourceGuid)) {
                    $this->rememberNpcCastSuccess($sourceGuid->getGuid(), $prefix->getSpellId(), $timestampMs);
                }
            }

            return;
        }

        // Every consumer below only ever needs the dest guid's string, not the parsed object - a raw-string prefix
        // test answers "is this a player" without constructing one.
        $destGuidRaw = $genericData->getDestGuidRaw();
        if (!Guid::isPlayerGuidString($destGuidRaw)) {
            return;
        }

        if ($suffix instanceof AuraAppliedInterface && $suffix->getAuraType() === AuraBase::AURA_TYPE_BUFF) {
            $this->openImmunityWindow($destGuidRaw, $prefix->getSpellId(), $timestampMs);

            return;
        }

        if ($suffix instanceof AuraRemovedInterface && $suffix->getAuraType() === AuraBase::AURA_TYPE_BUFF) {
            $this->closeImmunityWindow($destGuidRaw, $prefix->getSpellId(), $timestampMs);

            return;
        }

        // Everything below only matters while an immunity is up, which is almost never - keep the hot path cheap
        if ($this->activeImmunityWindows === []) {
            return;
        }

        // Only actual creatures - not pets, vehicles or game objects, and never another player
        if (!Guid::isCreatureGuidString($genericData->getSourceGuidRaw())) {
            return;
        }

        $sourceGuid = $genericData->getSourceGuid();
        if (!$this->isNpcCreature($sourceGuid)) {
            return;
        }

        if ($suffix instanceof DamageInterface && $this->isFirsthandDamage($suffix)) {
            // A pre-existing damage over time effect ticking through an immunity is the documented partial case, not a
            // property of the ability - a DoT applied *during* the window is caught by the harmful aura branch instead.
            if ($prefix instanceof SpellPeriodic || $suffix->getAmount() <= 0) {
                return;
            }

            $this->recordBypassCandidates($destGuidRaw, $prefix->getSpellId(), $sourceGuid, $suffix->getSchool(), true, $dungeonId, $timestampMs);
        } elseif ($suffix instanceof AuraAppliedInterface && $suffix->getAuraType() === AuraBase::AURA_TYPE_DEBUFF) {
            $this->recordBypassCandidates($destGuidRaw, $prefix->getSpellId(), $sourceGuid, $this->parseSchoolMask($prefix->getSpellSchool()), false, $dungeonId, $timestampMs);
        }
    }

    /**
     * The facts so far, with every window still open closed as if it had run its full course; the collector starts
     * over for the next file.
     */
    public function finish(): ImmunityBypassFacts
    {
        $this->closeAllImmunityWindows();

        $facts = new ImmunityBypassFacts(array_values($this->bypasses));

        $this->bypasses               = [];
        $this->recentNpcCastSuccesses = [];

        return $facts;
    }

    private function openImmunityWindow(string $playerGuid, int $buffSpellId, int $timestampMs): void
    {
        $definition = $this->definitionsByBuffSpellId[$buffSpellId] ?? null;
        if ($definition === null) {
            return;
        }

        $windows = $this->activeImmunityWindows[$playerGuid] ?? [];

        // A re-application replaces the previous window of the same immunity - its candidates are flushed as if it had
        // expired, since the removal that must have happened in between was never logged
        foreach ($windows as $index => $window) {
            if ($window['buffSpellId'] === $buffSpellId) {
                $this->flushWindowCandidates($window, null);
                unset($windows[$index]);
            }
        }

        $windows[] = [
            'definition'  => $definition,
            'buffSpellId' => $buffSpellId,
            'appliedAtMs' => $timestampMs,
            'candidates'  => [],
        ];

        $this->activeImmunityWindows[$playerGuid] = array_values($windows);
    }

    private function closeImmunityWindow(string $playerGuid, int $buffSpellId, int $timestampMs): void
    {
        if (!isset($this->definitionsByBuffSpellId[$buffSpellId])) {
            return;
        }

        $windows = $this->activeImmunityWindows[$playerGuid] ?? [];

        foreach ($windows as $index => $window) {
            if ($window['buffSpellId'] !== $buffSpellId) {
                continue;
            }

            $this->flushWindowCandidates($window, $timestampMs);
            unset($windows[$index]);
        }

        if (empty($windows)) {
            unset($this->activeImmunityWindows[$playerGuid]);
        } else {
            $this->activeImmunityWindows[$playerGuid] = array_values($windows);
        }
    }

    /**
     * Closes every window still open, flushing their candidates as if the window had run its full course. Used at a
     * run boundary and at the end of the combat log, where no removal will ever arrive.
     */
    private function closeAllImmunityWindows(): void
    {
        foreach ($this->activeImmunityWindows as $windows) {
            foreach ($windows as $window) {
                $this->flushWindowCandidates($window, null);
            }
        }

        $this->activeImmunityWindows = [];
    }

    /**
     * Records this landed event against every open window of this player it is a genuine bypass of.
     */
    private function recordBypassCandidates(
        string   $playerGuid,
        int      $spellId,
        Creature $sourceGuid,
        int      $schoolMask,
        bool     $isDamage,
        int      $dungeonId,
        int      $timestampMs,
    ): void {
        $windows = $this->activeImmunityWindows[$playerGuid] ?? null;
        if ($windows === null) {
            return;
        }

        $resolvedAtsMs = $this->recentNpcCastSuccessesFor($sourceGuid->getGuid(), $spellId, $timestampMs);

        foreach ($windows as $index => $window) {
            $definition  = $window['definition'];
            $windowAgeMs = $timestampMs - $window['appliedAtMs'];

            // maxDurationMs is a hard ceiling, not only a fallback for a missing removal line: if a talent extends the
            // real duration past it and the SPELL_AURA_REMOVED simply hasn't been processed yet (or never arrives),
            // this force-closes the window here regardless. That trade is deliberate - it can only cause a genuine
            // late-window bypass to be missed, never a false "bypasses immunity" claim, which matches the conservative
            // design of this whole extractor. Where the removal was never logged, this is also where that expiry
            // fell, known exactly, so the trailing epsilon applies just as it does to a logged removal
            if ($windowAgeMs > $definition['max_duration_ms']) {
                $this->flushWindowCandidates($window, $window['appliedAtMs'] + $definition['max_duration_ms']);
                unset($windows[$index]);

                continue;
            }

            if ($windowAgeMs < self::EPSILON_MS) {
                continue;
            }

            // The ability resolved before the immunity went up - what landed was already in flight, which the
            // immunity was never going to stop. *Any* still-recent cast before the window disqualifies the hit, not
            // just the newest one: a re-cast inside the window cannot be told apart from the earlier projectile
            // finally landing. Abilities with no cast line at all (persistent ground effects, beams) have no
            // provenance and are judged on the window alone
            if ($this->resolvedBeforeWindow($resolvedAtsMs, $window['appliedAtMs'])) {
                continue;
            }

            if ($isDamage ? !$definition['blocks_damage'] : !$definition['blocks_harmful_auras']) {
                continue;
            }

            // Damage of a school the immunity never covered is expected behaviour, not a bypass
            if (($schoolMask & $definition['protected_schools_mask']) === 0) {
                continue;
            }

            $window['candidates'][] = [
                'spellId' => $spellId,
                'npcId'   => $sourceGuid->getId(),
                // Captured here, not at flush time: a ZoneChange flushes open windows *after* the dungeon has already
                // moved on to the new one
                'dungeonId' => $dungeonId,
                'tsMs'      => $timestampMs,
            ];
            $windows[$index] = $window;
        }

        if (empty($windows)) {
            unset($this->activeImmunityWindows[$playerGuid]);
        } else {
            $this->activeImmunityWindows[$playerGuid] = array_values($windows);
        }
    }

    /**
     * Confirms a closed window's candidates. Anything within EPSILON_MS of the removal is dropped: the log orders
     * same-tick lines arbitrarily, so a hit that close to the end could equally have landed after the immunity fell.
     *
     * @param array{definition: ImmunityDefinitionRow, buffSpellId: int, appliedAtMs: int, candidates: list<array{spellId: int, npcId: int, dungeonId: int, tsMs: int}>} $window
     */
    private function flushWindowCandidates(array $window, ?int $removedAtMs): void
    {
        $property = $window['definition']['property'];

        foreach ($window['candidates'] as $candidate) {
            if ($removedAtMs !== null && $removedAtMs - $candidate['tsMs'] < self::EPSILON_MS) {
                continue;
            }

            if (isset($this->blockedSpellIds[$candidate['spellId']])) {
                continue;
            }

            $this->bypasses[sprintf('%d-%s', $candidate['spellId'], $property)] ??= [
                'dungeon_id' => $candidate['dungeonId'],
                'npc_id'     => $candidate['npcId'],
                'property'   => $property,
                'spell_id'   => $candidate['spellId'],
            ];
        }
    }

    private function rememberNpcCastSuccess(string $casterGuid, int $spellId, int $timestampMs): void
    {
        $key = sprintf('%s-%d', $casterGuid, $spellId);

        $castAts = $this->recentNpcCastSuccesses[$key] ?? [];

        // Removed before being written back so the key moves to the back of the map: updating it in place would keep
        // it at its original position and break the oldest-first ordering expireProvenance relies on
        unset($this->recentNpcCastSuccesses[$key]);

        $castAts[] = $timestampMs;

        $this->recentNpcCastSuccesses[$key] = count($castAts) > self::CAST_PROVENANCE_MAX_PER_ABILITY
            ? array_slice($castAts, -self::CAST_PROVENANCE_MAX_PER_ABILITY)
            : $castAts;

        $this->expireProvenance($timestampMs);
    }

    /**
     * Drops every key whose most recent resolution is too old to explain anything that could still land, walking the
     * oldest-first map from the front and stopping at the first key that is still live.
     *
     * A key is evicted exactly once, by the event that expires it, where pruning by map size instead rebuilt the whole
     * map on every event once the live set sat near the threshold. Not quite constant per event: unset leaves a tombstone
     * behind and array_key_first skips the leading run of them, which costs a few hundred nanoseconds at realistic live
     * set sizes and is repaid whenever PHP compacts the array.
     *
     * Keys are dropped whole rather than filtered per timestamp, so a surviving key can still hold individually stale
     * timestamps; stripping those is the read path's job, see recentNpcCastSuccessesFor.
     *
     * Deliberately a while loop over array_key_first rather than a foreach: iterating the property by value holds a
     * second reference to it, so the first unset would separate and copy the whole hashtable - on every event.
     */
    private function expireProvenance(int $timestampMs): void
    {
        $cutoffMs = $timestampMs - self::CAST_PROVENANCE_MAX_AGE_MS;

        while ($this->recentNpcCastSuccesses !== []) {
            $oldestKey = array_key_first($this->recentNpcCastSuccesses);
            $castAts   = $this->recentNpcCastSuccesses[$oldestKey];

            // The last entry is the newest: timestamps are appended in log order, and array_slice keeps the tail
            $newestCastAt = end($castAts);
            if ($newestCastAt !== false && $newestCastAt >= $cutoffMs) {
                break;
            }

            unset($this->recentNpcCastSuccesses[$oldestKey]);
        }
    }

    /**
     * @return list<int> Every remembered resolution of this ability still recent enough to explain this event
     */
    private function recentNpcCastSuccessesFor(string $casterGuid, int $spellId, int $timestampMs): array
    {
        $castAts = $this->recentNpcCastSuccesses[sprintf('%s-%d', $casterGuid, $spellId)] ?? [];

        return array_values(array_filter($castAts, static function (int $castAtMs) use ($timestampMs): bool {
            $ageMs = $timestampMs - $castAtMs;

            // A negative age is a cast from the future - only reachable when combat logs are replayed out of order,
            // and never an explanation for this event
            return $ageMs >= 0 && $ageMs <= self::CAST_PROVENANCE_MAX_AGE_MS;
        }));
    }

    /**
     * @param list<int> $resolvedAtsMs
     */
    private function resolvedBeforeWindow(array $resolvedAtsMs, int $appliedAtMs): bool
    {
        foreach ($resolvedAtsMs as $resolvedAtMs) {
            if ($resolvedAtMs - $appliedAtMs < -self::EPSILON_MS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this guid is an actual creature - not a pet, vehicle, game object or player.
     *
     * @phpstan-assert-if-true Creature $guid
     */
    private function isNpcCreature(?Guid $guid): bool
    {
        return $guid instanceof Creature && $guid->getUnitType() === Creature::CREATURE_UNIT_TYPE_CREATURE;
    }

    /**
     * Whether this is the damage event itself rather than one of its echoes: the _LANDED and _SUPPORT variants
     * describe the same hit a second time (for support attribution) and must not be counted again.
     */
    private function isFirsthandDamage(DamageInterface $suffix): bool
    {
        return !($suffix instanceof DamageLandedInterface) &&
            !($suffix instanceof DamageSupportInterface) &&
            !($suffix instanceof DamageLandedSupportInterface);
    }

    /**
     * The prefix school is logged as a hex string ("0x20"), unlike the damage suffix school which is already a mask.
     */
    private function parseSchoolMask(string $spellSchool): int
    {
        return str_starts_with(strtolower($spellSchool), '0x')
            ? (int)hexdec(substr($spellSchool, 2))
            : (int)$spellSchool;
    }
}
