<?php

namespace App\Service\CombatLog\Filters;

use App\Models\Spell\KnownSpell;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\CombatLog\Interfaces\CombatLogParserInterface;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell as SpellPrefix;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\Guid\Guid;
use Wotuu\WowCombatLog\Guid\Player;
use Wotuu\WowCombatLog\SpecialEvents\EncounterEnd\EncounterEndInterface;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;

/**
 * Checks if we need to keep a combat log event based on whether a unit has been defeated or not. Every way a combat
 * log shows a unit defeated is decided here, for every consumer.
 */
class UnitDefeatedFilter implements CombatLogParserInterface
{
    private const int NPC_ID_GUID_PART = 5;

    /** @var float[] The percentage (between 0 and 1) when certain enemies are considered defeated */
    public const array DEFEATED_PERCENTAGE = [
        // Grim Batol: Valiona is defeated at 50%
        40320 => 0.51,

        // Siege of Boralus: Viq'Goth flails around, disappears in the deep at 1 hp and leaves a chest
        128652 => 0.01,

        // Mists of Tirna Scithe: Tirnenn Villager is defeated at like 20%?
        164929 => 0.20,
        // Mistveil Defenders just despawn when defeated
        163058 => 0.01,
        171772 => 0.01,

        // Uldaman: Lost Dwarves, they kinda stop fighting when they reach below 10%
        184580 => 0.1,
        184581 => 0.1,
        184582 => 0.1,

        // Uldaman: Chrono-Lord Deios goes "ENOUGH" at 1hp, makes himself immune and teleports away
        184125 => 0.01,

        // Brackenhide Hollow: Decatriarch Wratheye is defeated at 5%
        186121 => 0.05,

        // DOTI: Galakrond's Fall: Iridikron gets zapped at 85%
        198933 => 0.85,

        // City of Threads: Xeph'itik is defeated at 50%
        219984 => 0.51,

        // Darkflame Cleft: The Darkness is defeated at 45%
        208747 => 0.46,

        // Mogu'shan Palace: Trial of the King
        61442 => 0.01,
        61444 => 0.01,
        61445 => 0.01,

        // Shado-Pan Monastery:
        // Shado-pan Desciples become friendly at 1hp
        58198 => 0.01,
        // Flying Snow becomes friendly at 1hp
        56473 => 0.01,
        // Fragrant Lotus becomes friendly at 1hp
        56472 => 0.01,
        // Master Snowdrift becomes friendly at 1hp
        56541 => 0.01,
        // Corrupted Taran Zhu despawns and becomes friendly Taran Zhu at 1hp
        56884 => 0.01,

        // Scholomance
        // Lilian Voss
        58722 => 0.01,

        // Tazavesh: Streets of Wonder
        // Achillite is never defeated, but starts pumping out lightning balls at 1hp instead
        176555 => 0.01,

        // The Dawnbreaker
        // Rasha'nan is defeated at 60%
        213937 => 0.61,

        // Eco-Dome Al'Dani
        // Soul-Scribe becomes unattackable at 1hp
        234935 => 0.01,

        // Windrunner Spire
        // Emberdawn becomes unattackable at less than 5%
        231606 => 0.05,

        // Maisara Caverns
        // Muro'jin and Nekraxx do die, but one can resurrect the other, so we consider them defeated at less than 2% hp
        247570 => 0.02,
        247572 => 0.02,

        // King's Rest
        // The Shadow of Zul, T'zala and King Dazar are ghosts that despawn when defeated instead of dying
        138489 => 0.01,
        136976 => 0.01,
        136160 => 0.01,
        // The Council of Tribes despawns the same way. Their encounter does end, so the EncounterEnd branch below
        // usually catches them - but that has not proven fool-proof, so this is a second, independent way to see it.
        // These are the npc_ids the current mapping carries; the 135470/135472/135475 set with the same three names
        // is not in it.
        269808 => 0.01,
        269810 => 0.01,
        269811 => 0.01,

        // Den of Nalorakk
        // Nalorakk turns friendly at 1hp instead of dying
        246404 => 0.01,

        // Altar of Fangs
        // Zul'jan turns friendly at 1hp instead of dying
        259447 => 0.01,
    ];

    /** @var array<int, float> */
    private readonly array $defeatedPercentages;

    /** @var list<int> */
    private readonly array $charmSpellIds;

    /**
     * @param array<int, list<int>>|null $encounterNpcIds     encounter id => the ids of the NPCs that take part in it;
     *                                                        null loads them from the database once
     * @param array<int, float>|null     $defeatedPercentages {@see self::DEFEATED_PERCENTAGE} when null
     * @param list<int>|null             $charmSpellIds       {@see KnownSpell::CHARM_SPELLS} when null
     */
    public function __construct(
        private ?array $encounterNpcIds = null,
        ?array         $defeatedPercentages = null,
        ?array         $charmSpellIds = null,
    ) {
        $this->defeatedPercentages = $defeatedPercentages ?? self::DEFEATED_PERCENTAGE;
        $this->charmSpellIds       = $charmSpellIds ?? KnownSpell::CHARM_SPELLS;
    }

    public function parse(BaseEvent $combatLogEvent, int $lineNr): bool
    {
        return $this->isEncounterDefeated($combatLogEvent) || $this->getDefeatedUnitGuid($combatLogEvent) !== null;
    }

    public function isPlayerDeathEntry(BaseEvent $combatLogEvent): bool
    {
        if (!($combatLogEvent instanceof UnitDied)) {
            return false;
        }

        return $combatLogEvent->getGenericData()->getDestGuid() instanceof Player;
    }

    /**
     * Whether this event ends an encounter with its NPCs defeated; {@see getEncounterNpcIds()} lists them.
     */
    public function isEncounterDefeated(BaseEvent $combatLogEvent): bool
    {
        return $combatLogEvent instanceof EncounterEndInterface && $combatLogEvent->getSuccess() === 1;
    }

    /**
     * @return list<int> the ids of the NPCs that take part in the encounter
     */
    public function getEncounterNpcIds(int $encounterId): array
    {
        if ($this->encounterNpcIds === null) {
            $this->encounterNpcIds = [];
            foreach (app(NpcRepositoryInterface::class)->getEncounterIdsByNpcId() as $npcId => $npcEncounterId) {
                $this->encounterNpcIds[(int)$npcEncounterId][] = (int)$npcId;
            }
        }

        return $this->encounterNpcIds[$encounterId] ?? [];
    }

    /**
     * The raw GUID of the unit this event shows dying or being defeated: it died, was destroyed or killed by the party,
     * was charmed, or its health dropped to the share at which it is defeated. Null when the event shows none.
     */
    public function getDefeatedUnitGuid(BaseEvent $combatLogEvent): ?string
    {
        if ($combatLogEvent instanceof UnitDied) {
            return $combatLogEvent->getGenericData()->getDestGuidRaw();
        }

        if (!($combatLogEvent instanceof CombatLogEvent)) {
            return null;
        }

        if ($this->isCharmAuraApplied($combatLogEvent)) {
            return $combatLogEvent->getGenericData()->getDestGuidRaw();
        }

        if ($combatLogEvent instanceof AdvancedCombatLogEvent) {
            $advancedData = $combatLogEvent->getAdvancedData();
            $infoGuid     = $advancedData->getInfoGuidRaw();
            if ($this->isDefeatedAtHealth($infoGuid, $advancedData->getCurrentHP(), $advancedData->getMaxHP())) {
                return $infoGuid;
            }
        }

        return null;
    }

    private function isCharmAuraApplied(CombatLogEvent $combatLogEvent): bool
    {
        if (!($combatLogEvent->getSuffix() instanceof AuraAppliedInterface)) {
            return false;
        }
        $prefix = $combatLogEvent->getPrefix();
        if (!($prefix instanceof SpellPrefix)) {
            return false;
        }

        return in_array($prefix->getSpellId(), $this->charmSpellIds);
    }

    /**
     * Whether an NPC that is defeated before its health runs out (it despawns, teleports away or turns friendly)
     * has reached the health at which it is.
     */
    private function isDefeatedAtHealth(string $guid, int $currentHp, int $maxHp): bool
    {
        // Assume the enemy is immortal? (e.g., a boss that doesn't have a max HP)
        if ($maxHp === 0 || !Guid::isCreatureGuidString($guid)) {
            return false;
        }

        $defeatedPercentage = $this->defeatedPercentages[(int)(explode('-', $guid)[self::NPC_ID_GUID_PART] ?? 0)] ?? null;

        return $defeatedPercentage !== null && ($currentHp / $maxHp) <= $defeatedPercentage;
    }
}
