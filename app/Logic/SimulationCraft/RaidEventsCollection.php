<?php

namespace App\Logic\SimulationCraft;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\MountableArea;
use App\Models\Npc\NpcEncounterMechanic;
use App\Models\SimulationCraft\SimulationCraftRaidBuffs;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Illuminate\Support\Collection;

class RaidEventsCollection implements RaidEventOutputInterface, RaidEventsCollectionInterface
{
    /** SimC clamps dungeon_route_simple_dps_members to 2 when the simulated profile is a damage dealer */
    private const int MAX_SIMPLE_DPS_MEMBERS = 2;

    /** SimC warns and leaves enemy health unscaled for its simplified party members above this keystone_pct_hp */
    private const int MAX_KEYSTONE_PCT_HP = 40;

    /** @var Collection<int, RaidEventPull> */
    private Collection $raidEventPulls;

    private int $simpleDpsMembers = 0;

    /**
     * @param Collection<int, NpcEncounterMechanic>|null $dungeonEncounterMechanics Every boss mechanic of the route's
     *                                                                              dungeon, or null to apply none
     */
    public function __construct(
        private readonly CoordinatesServiceInterface      $coordinatesService,
        private readonly KillZonePathServiceInterface     $killZonePathService,
        private readonly SimulationCraftRaidEventsOptions $options,
        private readonly ?Collection                      $dungeonEncounterMechanics = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function calculateRaidEvents(): RaidEventsCollectionInterface
    {
        $this->raidEventPulls = collect();

        $pathsToKillZones = $this->killZonePathService->findPathsToKillZones($this->options->dungeonRoute);

        if ($this->options->use_mounts) {
            // Load mountable areas for each floor, required later
            /** @var Collection<int, Collection<int, MountableArea>> $mountableAreasCache */
            $mountableAreasCache = collect();
            foreach ($pathsToKillZones as $path) {
                foreach ($path as $pathStep) {
                    $floor = $pathStep->latLng->getFloor();
                    if ($floor === null) {
                        continue;
                    }

                    $floor->setRelation(
                        'mountableAreas',
                        $mountableAreasCache->get(
                            $floor->id,
                            fn() => $floor->mountableAreas($this->options->dungeonRoute->mappingVersion)->get(),
                        ),
                    );
                }
            }
        }

        // An npc that appears in several pulls is hydrated as a separate Npc instance per pull, so
        // without this every one of them fetches its own npc_healths rows (#4586)
        $this->options->dungeonRoute->loadMissing(['killZones.enemies.npc.npcHealths', 'specializations', 'classes']);

        $this->simpleDpsMembers = $this->calculateSimpleDpsMembers();

        $previousKillZone = null;
        // A pull that is left out breaks the chain all the same. The first exported pull has no fight to start during
        $isChainUnbroken = false;
        foreach ($this->options->dungeonRoute->killZones as $killZone) {
            $isChainUnbroken = $isChainUnbroken && $killZone->isEffectivelyChained($this->options->dungeonRoute->killZones);

            // Skip empty pulls
            if ($killZone->getEnemies()->count() === 0) {
                continue;
            }

            $raidEventPull = new RaidEventPull($this->coordinatesService, $this->options, $this->dungeonEncounterMechanics)
                ->calculateRaidEventPullEnemies(
                    $killZone,
                    $pathsToKillZones[$killZone->id] ?? [],
                    $previousKillZone,
                    $this->raidEventPulls->count() + 1,
                    $isChainUnbroken,
                );

            // A pull of nothing but NPCs fighting on the party's side is as empty as a pull without enemies
            if (!$raidEventPull->hasEnemies()) {
                continue;
            }

            $this->raidEventPulls->push($raidEventPull);
            $previousKillZone = $killZone;
            $isChainUnbroken  = true;
        }

        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function getRaidEventPulls(): Collection
    {
        return $this->raidEventPulls;
    }

    /**
     * The amount of simplified damage dealers SimulationCraft adds next to the simulated player, taken from the route's
     * party. 0 simulates the player alone with the options' health percentage as its share of the damage.
     */
    public function getSimpleDpsMembers(): int
    {
        return $this->simpleDpsMembers;
    }

    /**
     * {@inheritDoc}
     */
    public function toString(): string
    {
        $result = sprintf(
            '
            fight_style=DungeonRoute
            override.arcane_intellect=%d
            override.power_word_fortitude=%d
            override.mark_of_the_wild=%d
            override.battle_shout=%d
            override.mystic_touch=%d
            override.chaos_brand=%d
            override.skyfury=%d
            override.hunters_mark=%d
            override.bleeding=0
            %s
            enemy="%s"
            enemy_health=999999
            keystone_level=%d
            raid_events=/invulnerable,cooldown=5160,duration=5160,retarget=1
        ',
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::ArcaneIntellect) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::PowerWordFortitude) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::MarkOfTheWild) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::BattleShout) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::MysticTouch) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::ChaosBrand) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::Skyfury) ? 1 : 0,
            $this->options->hasRaidBuff(SimulationCraftRaidBuffs::HuntersMark) ? 1 : 0,
            $this->getPartyOptions(),
            $this->options->dungeonRoute->title,
            $this->options->key_level,
        );

        $pullStrings = [];
        foreach ($this->raidEventPulls as $raidEventPull) {
            $pullStrings[] = $raidEventPull->toString();
        }

        $result .= implode(PHP_EOL, $pullStrings);

        // Trims all individual lines: https://stackoverflow.com/a/1655181/771270
        return preg_replace('/^\s+|\s+$/m', '', $result) ?? $result;
    }

    /**
     * SimulationCraft scales the enemy health, which holds the player's share, up by 27% of the full health per
     * simplified damage dealer, and only simulates them all together with single_actor_batch off.
     */
    private function getPartyOptions(): string
    {
        if ($this->simpleDpsMembers === 0) {
            return 'single_actor_batch=1';
        }

        return implode(PHP_EOL, [
            'single_actor_batch=0',
            sprintf('dungeon_route_simple_dps_members=%d', $this->simpleDpsMembers),
            sprintf('keystone_pct_hp=%d', (int)$this->options->hp_percent),
        ]);
    }

    /**
     * The simulated player is taken to be one of the party's damage dealers; SimC models the other ones.
     */
    private function calculateSimpleDpsMembers(): int
    {
        $hpPercent = (int)$this->options->hp_percent;
        if ($hpPercent < 1 || $hpPercent > self::MAX_KEYSTONE_PCT_HP) {
            return 0;
        }

        $dungeonRoute = $this->options->dungeonRoute;

        $specializedMembersByClassId = $dungeonRoute->specializations->countBy('character_class_id');

        $damageDealers = $dungeonRoute->specializations
            ->filter(static fn(CharacterClassSpecialization $specialization): bool => $specialization->isDamageDealer())
            ->count();
        // A class without a chosen specialization is only known to deal damage when it has nothing else to play
        $damageDealers += $dungeonRoute->classes
            ->filter(static fn(CharacterClass $characterClass): bool => $characterClass->isDamageDealerOnly())
            ->countBy('id')
            ->map(static fn(int $members, int $classId): int => max(0, $members - $specializedMembersByClassId->get($classId, 0)))
            ->sum();

        return max(0, min(self::MAX_SIMPLE_DPS_MEMBERS, $damageDealers - 1));
    }
}
