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
 *
 * @phpstan-type TrackedUnit array{
 *     npcId: int,
 *     engagedMs: int|null,
 *     lastMs: int,
 *     maxHp: int,
 *     damageTaken: int,
 *     diedMs: int|null,
 *     killed: bool,
 *     pull: int|null,
 * }
 * @phpstan-type SpellCounts array{
 *     casts_started: int,
 *     casts_interrupted: int,
 *     casts_completed: int,
 *     debuffs_applied: int,
 *     dispelled: int,
 *     purged: int,
 *     healing: int,
 * }
 * @phpstan-type NpcTotals array{
 *     dungeonId: int,
 *     keyLevel: int|null,
 *     affixGroupId: int|null,
 *     seen: int,
 *     summoned: int,
 *     damageDone: int,
 *     playerDeaths: int,
 *     spells: array<int, SpellCounts>,
 * }
 * @phpstan-type OpenPull array{
 *     dungeonId: int,
 *     keyLevel: int|null,
 *     affixGroupId: int|null,
 *     encounterId: int|null,
 *     startMs: int,
 *     lastMs: int,
 *     alive: int,
 *     npcs: array<int, array{engaged: int, killed: int}>,
 *     killedMaxHp: int,
 *     playerDeaths: int,
 * }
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

    private const array EMPTY_SPELL_COUNTS = [
        'casts_started'     => 0,
        'casts_interrupted' => 0,
        'casts_completed'   => 0,
        'debuffs_applied'   => 0,
        'dispelled'         => 0,
        'purged'            => 0,
        'healing'           => 0,
    ];

    /** @var array<string, int> GUID => one of the CLASS_* constants; friendly creatures stay out, they may turn hostile */
    private array $guidClasses = [];

    /** @var array<string, TrackedUnit> */
    private array $units = [];

    /** @var array<int, NpcTotals> */
    private array $npcs = [];

    /** @var array<string, int> "<player GUID>|<spell id>" => the NPC id that last applied the debuff to that player */
    private array $debuffAppliers = [];

    /** @var array<int, int> spell id => the NPC id that last applied the debuff to anyone */
    private array $debuffAppliersBySpell = [];

    /** @var array<string, int> player GUID => the NPC id whose hit overkilled them, until they die */
    private array $killingBlows = [];

    /** @var array<string, int> player GUID => spec id */
    private array $partySpecIds = [];

    /** @var OpenPull|null */
    private ?array $pull = null;

    private int $pullIndex = 0;

    /** @var list<OpenPull> */
    private array $closedPulls = [];

    private ?int $encounterId = null;

    public function __construct(
        private int  $dungeonId,
        private ?int $keyLevel,
        private ?int $affixGroupId,
    ) {
    }

    public function setContext(int $dungeonId, ?int $keyLevel, ?int $affixGroupId): void
    {
        $this->dungeonId    = $dungeonId;
        $this->keyLevel     = $keyLevel;
        $this->affixGroupId = $affixGroupId;
    }

    /**
     * A pull still open when the encounter starts, with trash from an earlier pack in it, belongs to the encounter.
     */
    public function startEncounter(int $encounterId, int $timestampMs): void
    {
        $this->encounterId = $encounterId;
        if ($this->pull !== null && $this->pull['encounterId'] === null && !$this->pullHasEnded($timestampMs)) {
            $this->pull['encounterId'] = $encounterId;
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
        $this->trackNpc($npcId)['seen']++;
        $this->units[$guid] = [
            'npcId'       => $npcId,
            'engagedMs'   => null,
            'lastMs'      => 0,
            'maxHp'       => 0,
            'damageTaken' => 0,
            'diedMs'      => null,
            'killed'      => false,
            'pull'        => null,
        ];

        return $this->guidClasses[$guid] = self::CLASS_NPC;
    }

    public function recordMaxHp(string $guid, int $maxHp): void
    {
        if (isset($this->units[$guid]) && $maxHp > $this->units[$guid]['maxHp']) {
            $this->units[$guid]['maxHp'] = $maxHp;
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
            $this->npcs[$this->units[$destGuid]['npcId']]['summoned']++;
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
            $this->engage($destGuid, $timestampMs, $amount);
        } elseif ($sourceClass === self::CLASS_NPC && $destClass === self::CLASS_PLAYER_SIDE) {
            if ($this->engage($sourceGuid, $timestampMs, 0) && str_starts_with($destGuid, 'Player-')) {
                $npcId = $this->units[$sourceGuid]['npcId'];
                $this->npcs[$npcId]['damageDone'] += $amount;
                if ($overkilled) {
                    $this->killingBlows[$destGuid] = $npcId;
                }
            }
        }
    }

    public function recordCast(string $sourceGuid, int $spellId, bool $isCastStart): void
    {
        $this->spellCounts($this->units[$sourceGuid]['npcId'], $spellId)[$isCastStart ? 'casts_started' : 'casts_completed']++;
    }

    public function recordInterrupt(string $destGuid, int $interruptedSpellId): void
    {
        $this->spellCounts($this->units[$destGuid]['npcId'], $interruptedSpellId)['casts_interrupted']++;
    }

    public function recordDebuffApplied(string $sourceGuid, string $playerGuid, int $spellId): void
    {
        $npcId = $this->units[$sourceGuid]['npcId'];
        $this->spellCounts($npcId, $spellId)['debuffs_applied']++;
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
            $this->spellCounts($npcId, $removedSpellId)['dispelled']++;
        }
    }

    /**
     * A player-side dispel, soothe or spellsteal of a buff on an NPC unit.
     */
    public function recordPurge(string $destGuid, int $removedSpellId): void
    {
        $this->spellCounts($this->units[$destGuid]['npcId'], $removedSpellId)['purged']++;
    }

    public function recordHealing(string $sourceGuid, string $destGuid, int $spellId, int $effectiveHealing): void
    {
        if ($sourceGuid !== $destGuid && $effectiveHealing > 0) {
            $this->spellCounts($this->units[$sourceGuid]['npcId'], $spellId)['healing'] += $effectiveHealing;
        }
    }

    public function recordNpcDeath(string $guid, int $timestampMs): void
    {
        if (!isset($this->units[$guid]) || $this->units[$guid]['diedMs'] !== null) {
            return;
        }

        $unit           = &$this->units[$guid];
        $unit['diedMs'] = $timestampMs;
        if ($unit['engagedMs'] === null) {
            return;
        }

        $unit['killed'] = true;
        if ($this->pull !== null && $unit['pull'] === $this->pullIndex) {
            $this->pull['alive']--;
            $this->pull['npcs'][$unit['npcId']]['killed']++;
            $this->pull['killedMaxHp'] += $unit['maxHp'];
            $this->pull['lastMs'] = max($this->pull['lastMs'], $timestampMs);
        }
    }

    public function recordPlayerDeath(string $playerGuid, int $timestampMs): void
    {
        $killerNpcId = $this->killingBlows[$playerGuid] ?? null;
        unset($this->killingBlows[$playerGuid]);

        if ($killerNpcId !== null) {
            $this->npcs[$killerNpcId]['playerDeaths']++;
        }

        if ($this->pull !== null && !$this->pullHasEnded($timestampMs)) {
            $this->pull['playerDeaths']++;
        }
    }

    /**
     * @param  int                                                                        $runIndex the run's position in the file, from 0
     * @return array{npcs: list<array<string, mixed>>, pulls: list<array<string, mixed>>}
     */
    public function finish(string $runKey, string $combatLogPath, int $runIndex): array
    {
        if ($this->pull !== null) {
            $this->closePull();
        }

        $unitTotals = [];
        foreach ($this->units as $unit) {
            if ($unit['engagedMs'] === null) {
                continue;
            }

            $totals = $unitTotals[$unit['npcId']] ?? [
                'engaged'           => 0,
                'killed'            => 0,
                'maxHp'             => 0,
                'killedMaxHp'       => 0,
                'engagedMs'         => 0,
                'damageTaken'       => 0,
                'killedDamageTaken' => 0,
            ];

            $totals['engaged']++;
            $totals['maxHp'] += $unit['maxHp'];
            $totals['engagedMs'] += ($unit['diedMs'] ?? $unit['lastMs']) - $unit['engagedMs'];
            $totals['damageTaken'] += $unit['damageTaken'];
            if ($unit['killed']) {
                $totals['killed']++;
                $totals['killedMaxHp'] += $unit['maxHp'];
                $totals['killedDamageTaken'] += $unit['damageTaken'];
            }

            $unitTotals[$unit['npcId']] = $totals;
        }

        $npcRows = [];
        foreach ($this->npcs as $npcId => $npc) {
            $totals    = $unitTotals[$npcId] ?? null;
            $npcRows[] = [
                'dungeon_id'          => $npc['dungeonId'],
                'npc_id'              => $npcId,
                'run_key'             => $runKey,
                'combat_log_path'     => $combatLogPath,
                'run_index'           => $runIndex,
                'key_level'           => $npc['keyLevel'],
                'affix_group_id'      => $npc['affixGroupId'],
                'units_seen'          => $npc['seen'],
                'units_summoned'      => $npc['summoned'],
                'units_engaged'       => $totals['engaged'] ?? 0,
                'units_killed'        => $totals['killed'] ?? 0,
                'max_hp'              => $totals['maxHp'] ?? 0,
                'killed_max_hp'       => $totals['killedMaxHp'] ?? 0,
                'engaged_ms'          => $totals['engagedMs'] ?? 0,
                'damage_taken'        => $totals['damageTaken'] ?? 0,
                'killed_damage_taken' => $totals['killedDamageTaken'] ?? 0,
                'damage_done'         => $npc['damageDone'],
                'player_deaths'       => $npc['playerDeaths'],
                'spells'              => json_encode((object)$npc['spells']),
            ];
        }

        $partySpecIds = array_values($this->partySpecIds);
        sort($partySpecIds);
        $partySpecIdsJson = json_encode($partySpecIds);

        $pullRows = [];
        foreach ($this->closedPulls as $pullIndex => $pull) {
            $pullRows[] = [
                'dungeon_id'      => $pull['dungeonId'],
                'run_key'         => $runKey,
                'combat_log_path' => $combatLogPath,
                'run_index'       => $runIndex,
                'pull_index'      => $pullIndex,
                'key_level'       => $pull['keyLevel'],
                'affix_group_id'  => $pull['affixGroupId'],
                'encounter_id'    => $pull['encounterId'],
                'duration_ms'     => $pull['lastMs'] - $pull['startMs'],
                'npcs'            => json_encode((object)$pull['npcs']),
                'killed_max_hp'   => $pull['killedMaxHp'],
                'player_deaths'   => $pull['playerDeaths'],
                'party_spec_ids'  => $partySpecIdsJson,
            ];
        }

        return ['npcs' => $npcRows, 'pulls' => $pullRows];
    }

    /**
     * @param  int  $damageTaken the player-side damage the unit took in this event
     * @return bool false when the unit already died, which leaves the event out
     */
    private function engage(string $guid, int $timestampMs, int $damageTaken): bool
    {
        $unit = &$this->units[$guid];
        if ($unit['diedMs'] !== null) {
            return false;
        }

        if ($this->pull !== null && $this->pullHasEnded($timestampMs)) {
            $this->closePull();
        }

        if ($this->pull === null) {
            $this->pullIndex++;
            $this->pull = [
                'dungeonId'    => $this->dungeonId,
                'keyLevel'     => $this->keyLevel,
                'affixGroupId' => $this->affixGroupId,
                'encounterId'  => $this->encounterId,
                'startMs'      => $timestampMs,
                'lastMs'       => $timestampMs,
                'alive'        => 0,
                'npcs'         => [],
                'killedMaxHp'  => 0,
                'playerDeaths' => 0,
            ];
        }

        if ($unit['pull'] !== $this->pullIndex) {
            $unit['pull'] = $this->pullIndex;
            $this->pull['alive']++;
            $this->pull['npcs'][$unit['npcId']] ??= ['engaged' => 0, 'killed' => 0];
            $this->pull['npcs'][$unit['npcId']]['engaged']++;
        }

        if ($unit['engagedMs'] === null) {
            $unit['engagedMs'] = $timestampMs;
        }

        $unit['lastMs'] = $timestampMs;
        $unit['damageTaken'] += $damageTaken;
        $this->pull['lastMs'] = $timestampMs;

        return true;
    }

    private function pullHasEnded(int $timestampMs): bool
    {
        return $this->pull === null || $this->pull['alive'] <= 0 || $timestampMs - $this->pull['lastMs'] > self::PULL_IDLE_TIMEOUT_MS;
    }

    private function closePull(): void
    {
        if ($this->pull !== null) {
            $this->closedPulls[] = $this->pull;
            $this->pull          = null;
        }
    }

    /**
     * @return NpcTotals
     */
    private function &trackNpc(int $npcId): array
    {
        $this->npcs[$npcId] ??= [
            'dungeonId'    => $this->dungeonId,
            'keyLevel'     => $this->keyLevel,
            'affixGroupId' => $this->affixGroupId,
            'seen'         => 0,
            'summoned'     => 0,
            'damageDone'   => 0,
            'playerDeaths' => 0,
            'spells'       => [],
        ];

        return $this->npcs[$npcId];
    }

    /**
     * @return SpellCounts
     */
    private function &spellCounts(int $npcId, int $spellId): array
    {
        $this->npcs[$npcId]['spells'][$spellId] ??= self::EMPTY_SPELL_COUNTS;

        return $this->npcs[$npcId]['spells'][$spellId];
    }
}
