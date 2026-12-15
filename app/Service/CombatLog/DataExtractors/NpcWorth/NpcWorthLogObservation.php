<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * What one combat log file shows about the cost of killing its hostile NPCs: per NPC id the units, their health, the
 * damage they took and dealt, the player deaths they caused and per spell the casts, interrupts, debuffs, dispels,
 * purges and healing; and per pull its duration, units, killed health and player deaths.
 *
 * A unit is engaged once it and a player-side unit (a player, or a pet or guardian a player controls) damaged each
 * other. A pull starts at the first engagement and takes in every unit engaged while it is open; it closes once all
 * of its units died or none of them was engaged for {@see self::PULL_IDLE_TIMEOUT_MS}, so pulls that overlap are one.
 */
final class NpcWorthLogObservation
{
    public const int CLASS_NONE        = 0;
    public const int CLASS_NPC         = 1;
    public const int CLASS_PLAYER_SIDE = 2;

    /** Not tuned against logs yet: long enough for a caster out of line of sight, short enough to split walk-ups */
    public const int PULL_IDLE_TIMEOUT_MS = 10_000;

    private const int UNIT_FLAG_REACTION_NEUTRAL = 0x20;
    private const int UNIT_FLAG_REACTION_HOSTILE = 0x40;
    private const int UNIT_FLAG_CONTROL_PLAYER   = 0x100;

    private const int NPC_ID_GUID_PART = 5;

    /** @var array<string, int> GUID => one of the CLASS_* constants; friendly creatures stay out, they may turn hostile */
    private array $guidClasses = [];

    /** @var array<string, TrackedUnit> GUID => unit */
    private array $units = [];

    /** @var array<int, NpcTotals> NPC id => totals */
    private array $npcs = [];

    /** @var array<string, int> "<player GUID>|<spell id>" => the NPC id that last applied the debuff to that player */
    private array $debuffAppliers = [];

    /** @var array<int, int> spell id => the NPC id that last applied the debuff to anyone */
    private array $debuffAppliersBySpell = [];

    /** @var array<string, int> player GUID => the NPC id whose hit overkilled them, until they die */
    private array $killingBlows = [];

    /** @var array<string, int> player GUID => spec id */
    private array $partySpecIds = [];

    private ?Pull $pull = null;

    private int $pullIndex = 0;

    /** @var list<Pull> */
    private array $closedPulls = [];

    private ?int $encounterId = null;

    /**
     * @param list<int>|null $affixIds
     */
    public function __construct(
        private int    $dungeonId,
        private ?int   $keyLevel,
        private ?array $affixIds,
    ) {
    }

    /**
     * @param list<int>|null $affixIds
     */
    public function setContext(int $dungeonId, ?int $keyLevel, ?array $affixIds): void
    {
        $this->dungeonId = $dungeonId;
        $this->keyLevel  = $keyLevel;
        $this->affixIds  = $affixIds;
    }

    /**
     * A pull still open when the encounter starts, with trash from an earlier pack in it, belongs to the encounter.
     */
    public function startEncounter(int $encounterId, int $timestampMs): void
    {
        $this->encounterId = $encounterId;
        if ($this->pull !== null && $this->pull->encounterId === null && !$this->pullHasEnded($timestampMs)) {
            $this->pull->encounterId = $encounterId;
        }
    }

    public function endEncounter(): void
    {
        $this->encounterId = null;
    }

    public function setPartySpecId(string $playerGuid, int $specId): void
    {
        if ($specId > 0) {
            $this->partySpecIds[$playerGuid] = $specId;
        }
    }

    /**
     * Whether a GUID is a tracked hostile or neutral NPC unit, player-side, or neither. Starts tracking an NPC unit
     * the first time it shows up.
     */
    public function classify(string $guid, string $flags): int
    {
        if (isset($this->guidClasses[$guid])) {
            return $this->guidClasses[$guid];
        }

        if (str_starts_with($guid, 'Player-') || str_starts_with($guid, 'Pet-')) {
            return $this->guidClasses[$guid] = self::CLASS_PLAYER_SIDE;
        }

        if (!str_starts_with($guid, 'Creature-') && !str_starts_with($guid, 'Vehicle-')) {
            return $this->guidClasses[$guid] = self::CLASS_NONE;
        }

        $unitFlags = (int)hexdec(substr($flags, 2));
        if (($unitFlags & self::UNIT_FLAG_CONTROL_PLAYER) !== 0) {
            return $this->guidClasses[$guid] = self::CLASS_PLAYER_SIDE;
        }

        if (($unitFlags & (self::UNIT_FLAG_REACTION_HOSTILE | self::UNIT_FLAG_REACTION_NEUTRAL)) === 0) {
            return self::CLASS_NONE;
        }

        $npcId = (int)(explode('-', $guid)[self::NPC_ID_GUID_PART] ?? 0);
        $this->trackNpc($npcId)->seen++;
        $this->units[$guid] = new TrackedUnit($npcId);

        return $this->guidClasses[$guid] = self::CLASS_NPC;
    }

    public function recordMaxHp(string $guid, int $maxHp): void
    {
        $unit = $this->units[$guid] ?? null;
        if ($unit !== null && $maxHp > $unit->maxHp) {
            $unit->maxHp = $maxHp;
        }
    }

    /**
     * A summon by a player-side unit is player-side whatever its flags say; one by an NPC is counted as summoned.
     */
    public function recordSummon(int $sourceClass, string $destGuid, string $destFlags): void
    {
        if ($sourceClass === self::CLASS_PLAYER_SIDE) {
            $this->guidClasses[$destGuid] ??= self::CLASS_PLAYER_SIDE;
        } elseif ($sourceClass === self::CLASS_NPC && $this->classify($destGuid, $destFlags) === self::CLASS_NPC) {
            $this->npcs[$this->units[$destGuid]->npcId]->summoned++;
        }
    }

    /**
     * @param int $amount the damage that landed: amount minus overkill plus absorbed
     */
    public function recordDamage(
        string $sourceGuid,
        int    $sourceClass,
        string $destGuid,
        int    $destClass,
        int    $amount,
        bool   $overkilled,
        int    $timestampMs,
    ): void {
        if ($sourceClass === self::CLASS_PLAYER_SIDE && $destClass === self::CLASS_NPC) {
            $this->engage($this->units[$destGuid], $timestampMs, $amount);
        } elseif ($sourceClass === self::CLASS_NPC && $destClass === self::CLASS_PLAYER_SIDE) {
            $unit = $this->units[$sourceGuid];
            if ($this->engage($unit, $timestampMs, 0) && str_starts_with($destGuid, 'Player-')) {
                $this->npcs[$unit->npcId]->damageDone += $amount;
                if ($overkilled) {
                    $this->killingBlows[$destGuid] = $unit->npcId;
                }
            }
        }
    }

    public function recordCast(string $sourceGuid, int $spellId, bool $isCastStart): void
    {
        $spellCounts = $this->spellCounts($this->units[$sourceGuid]->npcId, $spellId);
        if ($isCastStart) {
            $spellCounts->castsStarted++;
        } else {
            $spellCounts->castsCompleted++;
        }
    }

    public function recordInterrupt(string $destGuid, int $interruptedSpellId): void
    {
        $this->spellCounts($this->units[$destGuid]->npcId, $interruptedSpellId)->castsInterrupted++;
    }

    public function recordDebuffApplied(string $sourceGuid, string $playerGuid, int $spellId): void
    {
        $npcId = $this->units[$sourceGuid]->npcId;
        $this->spellCounts($npcId, $spellId)->debuffsApplied++;
        $this->debuffAppliers[sprintf('%s|%d', $playerGuid, $spellId)] = $npcId;
        $this->debuffAppliersBySpell[$spellId]                         = $npcId;
    }

    /**
     * A player-side dispel of a debuff on a player-side unit, attributed to the NPC that applied the debuff.
     */
    public function recordDispel(string $destGuid, int $removedSpellId): void
    {
        $npcId = $this->debuffAppliers[sprintf('%s|%d', $destGuid, $removedSpellId)] ?? $this->debuffAppliersBySpell[$removedSpellId] ?? null;
        if ($npcId !== null) {
            $this->spellCounts($npcId, $removedSpellId)->dispelled++;
        }
    }

    /**
     * A player-side dispel, soothe or spellsteal of a buff on an NPC unit.
     */
    public function recordPurge(string $destGuid, int $removedSpellId): void
    {
        $this->spellCounts($this->units[$destGuid]->npcId, $removedSpellId)->purged++;
    }

    public function recordHealing(string $sourceGuid, string $destGuid, int $spellId, int $effectiveHealing): void
    {
        if ($sourceGuid !== $destGuid && $effectiveHealing > 0) {
            $this->spellCounts($this->units[$sourceGuid]->npcId, $spellId)->healing += $effectiveHealing;
        }
    }

    /**
     * Whether the GUID is a tracked NPC unit that died or was defeated, and so takes no further part.
     */
    public function isDefeated(string $guid): bool
    {
        return ($this->units[$guid] ?? null)?->hasDied() ?? false;
    }

    /**
     * The unit died or was defeated; anything it does afterwards is left out.
     */
    public function recordNpcDeath(string $guid, int $timestampMs): void
    {
        $unit = $this->units[$guid] ?? null;
        if ($unit === null || $unit->hasDied()) {
            return;
        }

        $unit->diedMs = $timestampMs;
        if (!$unit->isEngaged()) {
            return;
        }

        $unit->killed = true;
        if ($this->pull !== null && $unit->pullIndex === $this->pullIndex) {
            $this->pull->killUnit($unit, $timestampMs);
        }
    }

    /**
     * A defeated encounter defeats every engaged unit of its NPCs that is still alive.
     *
     * @param list<int> $npcIds
     */
    public function recordEncounterDefeated(array $npcIds, int $timestampMs): void
    {
        $npcIdLookup = array_flip($npcIds);
        foreach ($this->units as $guid => $unit) {
            if ($unit->isEngaged() && isset($npcIdLookup[$unit->npcId])) {
                $this->recordNpcDeath($guid, $timestampMs);
            }
        }
    }

    public function recordPlayerDeath(string $playerGuid, int $timestampMs): void
    {
        $killerNpcId = $this->killingBlows[$playerGuid] ?? null;
        unset($this->killingBlows[$playerGuid]);

        if ($killerNpcId !== null) {
            $this->npcs[$killerNpcId]->playerDeaths++;
        }

        if ($this->pull !== null && !$this->pullHasEnded($timestampMs)) {
            $this->pull->playerDeaths++;
        }
    }

    /**
     * @param int $runIndex the run's position in the file, from 0
     */
    public function finish(int $runIndex): NpcWorthRunRows
    {
        if ($this->pull !== null) {
            $this->closePull();
        }

        /** @var array<int, NpcUnitTotals> $unitTotals NPC id => totals */
        $unitTotals = [];
        foreach ($this->units as $unit) {
            if ($unit->isEngaged()) {
                ($unitTotals[$unit->npcId] ??= new NpcUnitTotals())->add($unit);
            }
        }

        $npcRows = [];
        foreach ($this->npcs as $npcId => $npc) {
            $npcRows[] = new NpcWorthObservationRow(
                $npc->dungeonId,
                $npcId,
                $runIndex,
                $npc->keyLevel,
                $npc->affixIds,
                $npc->seen,
                $npc->summoned,
                $unitTotals[$npcId] ?? new NpcUnitTotals(),
                $npc->damageDone,
                $npc->playerDeaths,
                $npc->spells,
            );
        }

        $partySpecIds = array_values($this->partySpecIds);
        sort($partySpecIds);

        $pullRows = [];
        foreach ($this->closedPulls as $pullIndex => $pull) {
            $pullRows[] = new PullObservationRow($runIndex, $pullIndex, $pull, $partySpecIds);
        }

        return new NpcWorthRunRows($npcRows, $pullRows);
    }

    /**
     * @param  int  $damageTaken the player-side damage the unit took in this event
     * @return bool false when the unit already died, which leaves the event out
     */
    private function engage(TrackedUnit $unit, int $timestampMs, int $damageTaken): bool
    {
        if ($unit->hasDied()) {
            return false;
        }

        if ($this->pull !== null && $this->pullHasEnded($timestampMs)) {
            $this->closePull();
        }

        if ($this->pull === null) {
            $this->pullIndex++;
            $this->pull = new Pull($this->dungeonId, $this->keyLevel, $this->affixIds, $this->encounterId, $timestampMs);
        }

        if ($unit->pullIndex !== $this->pullIndex) {
            $unit->pullIndex = $this->pullIndex;
            $this->pull->addUnit($unit);
        }

        $unit->engagedMs ??= $timestampMs;
        $unit->lastMs = $timestampMs;
        $unit->damageTaken += $damageTaken;
        $this->pull->lastMs = $timestampMs;

        return true;
    }

    private function pullHasEnded(int $timestampMs): bool
    {
        return $this->pull === null || $this->pull->alive <= 0 || $timestampMs - $this->pull->lastMs > self::PULL_IDLE_TIMEOUT_MS;
    }

    private function closePull(): void
    {
        if ($this->pull !== null) {
            $this->closedPulls[] = $this->pull;
            $this->pull          = null;
        }
    }

    private function trackNpc(int $npcId): NpcTotals
    {
        return $this->npcs[$npcId] ??= new NpcTotals($this->dungeonId, $this->keyLevel, $this->affixIds);
    }

    private function spellCounts(int $npcId, int $spellId): SpellCounts
    {
        return $this->npcs[$npcId]->spellCounts($spellId);
    }
}
