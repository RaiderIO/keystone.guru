<?php

namespace App\Service\CombatLog\Filters;

use App\Service\CombatLog\Filters\Logging\BaseCombatFilterLoggingInterface;
use App\Service\CombatLog\Interfaces\CombatLogParserInterface;
use App\Service\CombatLog\ResultEvents\BaseResultEvent;
use App\Service\CombatLog\ResultEvents\EnemyEngaged;
use App\Service\CombatLog\ResultEvents\EnemyKilled;
use App\Service\CombatLog\ResultEvents\PlayerDied;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\Advanced\AdvancedDataInterface;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Summon;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Guid;
use Wotuu\WowCombatLog\Guid\Player;
use Wotuu\WowCombatLog\SpecialEvents\EncounterEnd\EncounterEndInterface;
use Wotuu\WowCombatLog\SpecialEvents\UnitDied;

/**
 * Processes raw combat log events into EnemyEngaged/EnemyKilled/PlayerDied result events by tracking which enemies
 * are in combat (via accurateEnemySightings) and detecting their deaths, defeats, or charm-based removals.
 *
 * @property Collection<int, BaseResultEvent> $resultEvents
 */
abstract class BaseCombatFilter implements CombatLogParserInterface
{
    /** @var array<int, int> Some enemies are summoned that we DO want to track in the route */
    private const array SUMMONED_NPC_ID_WHITELIST = [
        // Vexamus, Algeth'ar Academy is a boss that gets summoned
        194181,
    ];

    /** @var Collection<int, int> A list of valid NPC IDs, any NPCs not in this list will be discarded. */
    private Collection $validNpcIds;

    /** @var Collection<string, CombatLogEvent> List of GUID => CombatLogEvent for all enemies that we are currently in combat with. */
    private readonly Collection $accurateEnemySightings;

    /** @var Collection<string, CombatLogEvent> List of GUID => CombatLogEvent for all player's last known positions. */
    private readonly Collection $lastKnownPlayerPositions;

    /** @var Collection<int, string> List of GUIDs for all enemies that have been summoned. Summoned enemies are ignored by default. */
    private readonly Collection $summonedEnemies;

    /** @var Collection<int, string> List of GUIDs for all enemies that we have killed since the start. */
    private readonly Collection $killedEnemies;

    private readonly UnitDefeatedFilter $unitDefeatedFilter;

    private readonly BaseCombatFilterLoggingInterface $log;

    /**
     * @param Collection<int, BaseResultEvent> $resultEvents
     */
    public function __construct(private readonly Collection $resultEvents)
    {
        $this->validNpcIds              = collect();
        $this->accurateEnemySightings   = collect();
        $this->lastKnownPlayerPositions = collect();
        $this->summonedEnemies          = collect();
        $this->killedEnemies            = collect();

        $this->unitDefeatedFilter = new UnitDefeatedFilter();

        /** @var BaseCombatFilterLoggingInterface $log */
        $log       = App::make(BaseCombatFilterLoggingInterface::class);
        $this->log = $log;
    }

    /**
     * @param Collection<int, int> $validNpcIds
     */
    public function setValidNpcIds(Collection $validNpcIds): void
    {
        $this->validNpcIds = $validNpcIds;
    }

    /**
     * The enemies engaged so far that have not died, by GUID, each with the event it was first seen in combat in -
     * the same event its EnemyEngaged result event carries once it does die. Summoned enemies are left out: their
     * deaths are ignored, so they would never leave this list.
     *
     * @return Collection<string, AdvancedCombatLogEvent>
     */
    public function getEngagedEnemies(): Collection
    {
        $summonedEnemyGuids = $this->summonedEnemies->flip();

        /** @var Collection<string, AdvancedCombatLogEvent> $engagedEnemies */
        $engagedEnemies = $this->accurateEnemySightings->filter(
            static fn(CombatLogEvent $combatLogEvent, string $guid): bool => $combatLogEvent instanceof AdvancedCombatLogEvent &&
                !$summonedEnemyGuids->has($guid),
        );

        return $engagedEnemies;
    }

    public function parse(BaseEvent $combatLogEvent, int $lineNr): bool
    {
        // If a unit has died/is defeated
        if ($this->unitDefeatedFilter->parse($combatLogEvent, $lineNr)) {
            if ($this->unitDefeatedFilter->isPlayerDeathEntry($combatLogEvent)) {
                /**
                 * @var UnitDied $combatLogEvent
                 * @var Player   $playerGuid
                 */
                $playerGuid = $combatLogEvent->getGenericData()->getDestGuid();
                $this->resultEvents->push(
                    new PlayerDied(
                        $combatLogEvent,
                        $playerGuid,
                        $this->lastKnownPlayerPositions->get($playerGuid->getGuid()),
                    ),
                );
                $this->log->parsePlayerDeath(lineNr: $lineNr, playerGuid: $playerGuid);

                return true;
            }

            if ($this->unitDefeatedFilter->isEncounterDefeated($combatLogEvent)) {
                /** @var EncounterEndInterface&BaseEvent $combatLogEvent */
                return $this->killEncounterEnemies($combatLogEvent, $lineNr);
            }

            $destGuid = Guid::createFromGuidString((string)$this->unitDefeatedFilter->getDefeatedUnitGuid($combatLogEvent));
            if (!($destGuid instanceof Creature)) {
                $this->log->parseInvalidCombatLogEvent(lineNr: $lineNr);

                return false;
            }

            $this->log->parseUnitDied(lineNr: $lineNr, guid: $destGuid->getGuid());

            return $this->killEnemy($combatLogEvent, $destGuid, $lineNr);
        }

        // Keep player position data up-to-date
        if ($this->isPlayerCombatLogEntry($combatLogEvent)) {
            /** @var AdvancedCombatLogEvent $combatLogEvent */
            $sourceGuid = $combatLogEvent->getGenericData()->getSourceGuid();
            if ($sourceGuid !== null) {
                $this->lastKnownPlayerPositions->put($sourceGuid->getGuid(), $combatLogEvent);
            }
        }

        if ($combatLogEvent instanceof CombatLogEvent) {
            if ($combatLogEvent->getSuffix() instanceof Summon) {
                $destGuid = $combatLogEvent->getGenericData()->getDestGuid();
                if ($destGuid instanceof Creature && in_array($destGuid->getId(), self::SUMMONED_NPC_ID_WHITELIST)) {
                    $this->log->parseUnitSummonedInWhitelist(lineNr: $lineNr, guid: $destGuid->getGuid());
                } elseif ($destGuid !== null) {
                    // Specially handle summoned enemies
                    $this->summonedEnemies->push($destGuid->getGuid());
                    $this->log->parseUnitSummoned(lineNr: $lineNr, guid: $destGuid->getGuid());

                    return false;
                }
            }
        }

        // Ignore all irrelevant non-combat events going forward
        if ($this->isEnemyCombatLogEntry($combatLogEvent)) {
            /** @var AdvancedCombatLogEvent $combatLogEvent */
            // Check if this combat event is relevant and if it has a new NPC that we're interested in
            $newEnemyGuid = $this->hasAdvancedDataNewGuid($combatLogEvent->getAdvancedData());
            if ($newEnemyGuid !== null) {
                // If it does, we want to keep this event
                $this->accurateEnemySightings->put($newEnemyGuid, $combatLogEvent);
                $this->log->parseUnitAddedToCurrentPull(lineNr: $lineNr, newEnemyGuid: $newEnemyGuid);

                return true;
            }
        }

        return false;
    }

    /**
     * A defeated encounter takes every engaged enemy of its NPCs with it.
     */
    private function killEncounterEnemies(EncounterEndInterface&BaseEvent $encounterEnd, int $lineNr): bool
    {
        $npcIds = $this->unitDefeatedFilter->getEncounterNpcIds($encounterEnd->getEncounterId());
        if ($npcIds === []) {
            $this->log->parseEncounterEndNoNpc(lineNr: $lineNr);

            return false;
        }

        $npcIdLookup = array_flip($npcIds);
        /** @var Collection<int, Creature> $bossGuids */
        $bossGuids = $this->accurateEnemySightings->keys()
            ->map(static fn(string $guid) => Guid::createFromGuidString($guid))
            ->filter(static fn(?Guid $guid) => $guid instanceof Creature && isset($npcIdLookup[$guid->getId()]));
        if ($bossGuids->isEmpty()) {
            $this->log->parseEncounterEndNpcNotInCombat(lineNr: $lineNr, npcId: $npcIds[0]);

            return false;
        }

        $killed = false;
        foreach ($bossGuids as $bossGuid) {
            $this->log->parseEncounterEndBossFoundAndKilled(lineNr: $lineNr, bossGuid: $bossGuid->getGuid());
            $killed = $this->killEnemy($encounterEnd, $bossGuid, $lineNr) || $killed;
        }

        return $killed;
    }

    private function killEnemy(BaseEvent $combatLogEvent, Creature $destGuid, int $lineNr): bool
    {
        // And it's part of our current pull (it usually will be but doesn't have to be), and it also should not be killed already, AND also not summoned
        if (!$this->accurateEnemySightings->has($destGuid->getGuid())) {
            $this->log->parseEnemyWasNotPartOfCurrentPull(lineNr: $lineNr, guid: $destGuid->getGuid());

            return false;
        }

        if ($this->killedEnemies->search($destGuid->getGuid()) !== false) {
            $this->log->parseEnemyWasAlreadyKilled(lineNr: $lineNr, guid: $destGuid->getGuid());

            return false;
        }

        if ($this->summonedEnemies->search($destGuid->getGuid()) !== false) {
            $this->log->parseEnemyWasSummoned(lineNr: $lineNr, guid: $destGuid->getGuid());

            return false;
        }

        if ($this->validNpcIds->isNotEmpty() && $this->validNpcIds->search($destGuid->getId()) === false) {
            $this->log->parseInvalidNpcId(lineNr: $lineNr, guid: $destGuid->getGuid());

            return false;
        }

        $enemyEngagedEvent = $this->accurateEnemySightings->get($destGuid->getGuid());
        if ($enemyEngagedEvent === null) {
            $this->log->parseEnemyWasNotEngaged(lineNr: $lineNr, guid: $destGuid->getGuid());

            return false;
        }

        if ($enemyEngagedEvent instanceof AdvancedCombatLogEvent) {
            // Push a new result event - we successfully killed this enemy, and it gave count!
            $this->resultEvents->push(new EnemyEngaged($enemyEngagedEvent));
        }
        // Kill this enemy as well. We push as 2 separate events, so we can keep track of combat state
        $this->resultEvents->push(new EnemyKilled($combatLogEvent, $destGuid));

        // Speed up parsing by getting rid of the accurate enemy sighting - a killed enemy is not handled again
        $this->accurateEnemySightings->forget($destGuid->getGuid());

        // We have officially killed this enemy
        $this->killedEnemies->push($destGuid);

        $this->log->parseUnitInCurrentPullKilled(lineNr: $lineNr, guid: $destGuid->getGuid());

        return true;
    }

    private function isPlayerCombatLogEntry(BaseEvent $combatLogEvent): bool
    {
        // We skip all non-advanced combat log events, we need positional information of players.
        return $combatLogEvent instanceof AdvancedCombatLogEvent &&
            $combatLogEvent->getGenericData()->getSourceGuid() instanceof Player;
    }

    private function isEnemyCombatLogEntry(BaseEvent $combatLogEvent): bool
    {
        // We skip all non-advanced combat log events, we need positional information of NPCs.
        if (!($combatLogEvent instanceof AdvancedCombatLogEvent)) {
            return false;
        }

        $sourceGuid = $combatLogEvent->getGenericData()->getSourceGuid();

        // If it IS a pet/vehicle we want to accept the event. Vehicles in case players mount up on a creature and
        // blast enemies from above, for example. Grim Batol is one such example.
        $whitelistedUnitTypes = [
            Creature::CREATURE_UNIT_TYPE_PET,
            Creature::CREATURE_UNIT_TYPE_VEHICLE,
        ];

        $whitelistedNpcIds = [
            128652,
            // Siege of Boralus: Viq'Goth, he damages himself when you fire a cannonball. We want to track this.
        ];

        if ($sourceGuid instanceof Creature &&
            !in_array($sourceGuid->getId(), $whitelistedNpcIds) &&
            !in_array($sourceGuid->getUnitType(), $whitelistedUnitTypes)) {
            // Ignore creature-on-creature events, such as an enemy empowering another. But make an exception if
            // the target was a pet - creatures attacking a pet should still register
            $destGuid = $combatLogEvent->getGenericData()->getDestGuid();
            // If dest is null it may be a self buff - ignore these (we may not be in combat with them)
            if ($destGuid === null ||
                ($destGuid instanceof Creature && !in_array($destGuid->getUnitType(), $whitelistedUnitTypes))) {
                return false;
            }
        }

        return true;

        //        // We skip all non-advanced combat log events, we need positional information of NPCs.
        //        if (!($combatLogEvent instanceof AdvancedCombatLogEvent)) {
        //            return false;
        //        }
        //
        //        // The info GUID is the GUID for which the advanced data is valid for
        //        // So if the info GUID is for an enemy we're 100% interested in this info
        //        $infoGuid = $combatLogEvent->getAdvancedData()->getInfoGuid();
        //        // Ignore events that did not originate from
        //        return !($combatLogEvent->getGenericData()->getSourceGuid() instanceof Creature) &&
        //            $infoGuid instanceof Creature &&
        //            $infoGuid->getUnitType() !== Creature::CREATURE_UNIT_TYPE_PET;
    }

    private function hasAdvancedDataNewGuid(AdvancedDataInterface $advancedData): ?string
    {
        $guid = $advancedData->getInfoGuid();

        // We're not interested in events if they don't contain a creature
        if (!$guid instanceof Creature) {
            return null;
        }

        // Invalid NPC ID, ignore it since it can never be part of the route anyways
        if ($this->validNpcIds->isNotEmpty() && $this->validNpcIds->search($guid->getId()) === false) {
            return null;
        }

        // We already killed this enemy - don't aggro it again (we may have dots from this enemy on our players)
        if ($this->killedEnemies->search($guid->getGuid()) !== false) {
            return null;
        }

        if ($this->accurateEnemySightings->has($guid->getGuid()) === false) {
            return $guid->getGuid();
        }

        return null;
    }
}
