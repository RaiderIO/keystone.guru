<?php

namespace App\Console\Commands\CombatLog;

use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\SpellProperty;
use App\Models\GameServerRegion;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCounter;
use App\Models\Spell\SpellImmunity;
use App\Models\Spell\SpellMissType;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellPropertyObservationRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use LogicException;

class DetectStaleCombatLogDataCommand extends Command
{
    protected $signature = 'combatlog:detectstaledata';

    protected $description = 'Removes everything recorded for blocked spells, stale NPC characteristics and spell properties that have no recent observation, and prunes old observation rows.';

    /** @var Collection<int, int>|null */
    private ?Collection $currentSeasonDungeonIds = null;

    /**
     * Distinct `observed_on` dates (as 'Y-m-d' strings) present across both observation tables,
     * sorted descending. Index 0 is the most recent data-day, index 1 the one before it, etc.
     *
     * @var Collection<int, string>|null
     */
    private ?Collection $dataDates = null;

    public function __construct(
        private readonly SeasonServiceInterface                                   $seasonService,
        private readonly CombatLogActivityEventServiceInterface                   $activityEventService,
        private readonly CombatLogNpcCharacteristicObservationRepositoryInterface $npcCharacteristicObservationRepository,
        private readonly CombatLogSpellPropertyObservationRepositoryInterface     $spellPropertyObservationRepository,
        private readonly CombatLogNpcEventRepositoryInterface                     $npcEventRepository,
        private readonly CombatLogSpellEventRepositoryInterface                   $spellEventRepository,
        private readonly NpcCharacteristicRepositoryInterface                     $npcCharacteristicRepository,
        private readonly NpcSpellRepositoryInterface                              $npcSpellRepository,
        private readonly SpellRepositoryInterface                                 $spellRepository,
        private readonly SpellDungeonRepositoryInterface                          $spellDungeonRepository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info(sprintf(
            'combatlog:detectstaledata — window=%dd retention=%dd',
            $this->observationWindowDays(),
            $this->observationRetentionDays(),
        ));

        $this->removeBlockedSpellData();
        $this->removeStaleNpcCharacteristics();
        $this->removeStaleSpellProperties();
        $this->pruneOldObservations();

        return self::SUCCESS;
    }

    private function observationWindowDays(): int
    {
        return config('keystoneguru.combat_log_staleness.observation_window_days');
    }

    /**
     * The number of distinct data-days of observation history to retain.
     *
     * Clamped to `observation_window_days + 2` at minimum: the staleness sweep reads observations
     * back to `dataDates[observation_window_days]`, so retaining any less would prune the very rows
     * it needs and make every fact look stale. Observation rows are combat-log-derived and cannot be
     * restored from a seeder, so a misconfigured value must not be able to destroy them.
     */
    private function observationRetentionDays(): int
    {
        $configured = (int)config('keystoneguru.combat_log_staleness.observation_retention_days');

        return max($configured, $this->observationWindowDays() + 2);
    }

    /**
     * @return Collection<int, int>|null
     */
    private function getCurrentSeasonDungeonIds(): ?Collection
    {
        if ($this->currentSeasonDungeonIds !== null) {
            return $this->currentSeasonDungeonIds;
        }

        // getCurrentSeason() answers with the previous season while the current expansion has none yet. Hardly anyone
        // still plays that one, so everything in it would look stale - and these rows cannot be restored.
        $currentSeason = $this->seasonService->getSeasonAt(Carbon::now(), GameServerRegion::getDefaultRegion());
        if ($currentSeason === null) {
            return null;
        }

        return $this->currentSeasonDungeonIds = $currentSeason->seasonDungeons()->pluck('dungeon_id');
    }

    /**
     * @return Collection<int, string>
     */
    private function getDataDates(): Collection
    {
        if ($this->dataDates !== null) {
            return $this->dataDates;
        }

        $npcDates = $this->npcCharacteristicObservationRepository->getObservedOnDates()
            ->map(fn(Carbon $date) => $date->toDateString());

        $spellDates = $this->spellPropertyObservationRepository->getObservedOnDates()
            ->map(fn(Carbon $date) => $date->toDateString());

        return $this->dataDates = $npcDates->merge($spellDates)
            ->unique()
            ->sortDesc()
            ->values();
    }

    /**
     * The date beyond which a fact with no fresher observation is considered stale, or null when
     * there isn't yet enough observation history to say anything is stale.
     */
    private function getStalenessCutoff(): ?string
    {
        return $this->getDataDates()->get($this->observationWindowDays());
    }

    /**
     * The date beyond which observation rows are pruned, or null when there isn't yet enough
     * observation history to prune anything.
     *
     * `observation_retention_days` counts the data-days that are *kept*, and `pruneOldObservations()`
     * deletes everything strictly older than this cutoff - so retaining N data-days means cutting at
     * `dataDates[N - 1]`, hence the `- 1`. Before #4356 this was `dataDates[observation_window_days + 1]`,
     * i.e. 5 retained data-days at the default window of 3.
     */
    private function getPruneCutoff(): ?string
    {
        return $this->getDataDates()->get($this->observationRetentionDays() - 1);
    }

    /**
     * Deletes every combat-log-derived row recorded for a spell on KnownSpell::COMBAT_LOG_BLOCKED_SPELLS, without
     * writing removal events - the spell should never have shown up in the feed at all. Not scoped to the current
     * season: a blocked spell is wrong in every dungeon.
     */
    private function removeBlockedSpellData(): void
    {
        $blockedSpellIds = KnownSpell::combatLogBlockedSpellIds();

        $npcSpellCount         = $this->npcSpellRepository->deleteBySpellIds($blockedSpellIds);
        $spellDungeonCount     = $this->spellDungeonRepository->deleteBySpellIds($blockedSpellIds);
        $npcEventCount         = $this->npcEventRepository->deleteSpellAssignedBySpellIds($blockedSpellIds);
        $spellEventCount       = $this->spellEventRepository->deleteBySpellIds($blockedSpellIds);
        $spellObservationCount = $this->spellPropertyObservationRepository->deleteBySpellIds($blockedSpellIds);

        $this->info(sprintf(
            'combatlog:detectstaledata — blocked spells removed npc_spells=%d spell_dungeons=%d npc_events=%d spell_events=%d spell_observations=%d',
            $npcSpellCount,
            $spellDungeonCount,
            $npcEventCount,
            $spellEventCount,
            $spellObservationCount,
        ));
    }

    private function removeStaleNpcCharacteristics(): void
    {
        $currentSeasonDungeonIds = $this->getCurrentSeasonDungeonIds();
        if ($currentSeasonDungeonIds === null) {
            $this->warn('No current season found - skipping NPC characteristic stale detection.');

            return;
        }

        $cutoff = $this->getStalenessCutoff();
        if ($cutoff === null) {
            $this->info('combatlog:detectstaledata — not enough observation history yet - skipping NPC characteristic stale detection.');

            return;
        }

        $total = $this->npcCharacteristicRepository->countInDungeons($currentSeasonDungeonIds);

        $removedCount = 0;

        $this->npcCharacteristicRepository->chunkInDungeons($currentSeasonDungeonIds, 200, function (Collection $chunk) use ($cutoff, &$removedCount): void {
            $freshKeys = $this->npcCharacteristicObservationRepository
                ->getFactsObservedSince($chunk->pluck('npc_id')->unique(), $cutoff)
                ->map(fn(CombatLogNpcCharacteristicObservation $obs) => sprintf('%d_%d', $obs->npc_id, $obs->characteristic_id))
                ->flip()
                ->all();

            foreach ($chunk as $npcCharacteristic) {
                $key = sprintf('%d_%d', $npcCharacteristic->npc_id, $npcCharacteristic->characteristic_id);
                if (array_key_exists($key, $freshKeys)) {
                    continue;
                }

                // An admin changing the NPC's id since the chunk was read moves the row and its observations to
                // the new id, about which nothing was judged here
                $deletedCount = $this->npcCharacteristicRepository->deleteByIdAndNpcId($npcCharacteristic->id, $npcCharacteristic->npc_id);
                if ($deletedCount === 0) {
                    continue;
                }

                $removedCount++;

                $this->activityEventService->recordNpcCharacteristicRemoved(
                    $npcCharacteristic->npc_id,
                    $npcCharacteristic->characteristic_id,
                    Carbon::parse($cutoff),
                );
            }
        });

        $this->info(sprintf('combatlog:detectstaledata — npc_characteristics scanned=%d removed=%d', $total, $removedCount));
    }

    private function removeStaleSpellProperties(): void
    {
        $currentSeasonDungeonIds = $this->getCurrentSeasonDungeonIds();
        if ($currentSeasonDungeonIds === null) {
            $this->warn('No current season found - skipping spell property stale detection.');

            return;
        }

        $cutoff = $this->getStalenessCutoff();
        if ($cutoff === null) {
            $this->info('combatlog:detectstaledata — not enough observation history yet - skipping spell property stale detection.');

            return;
        }

        $removedCount = 0;

        foreach (SpellProperty::cases() as $property) {
            $removedCount += $this->removeStaleSpellProperty($property, $cutoff, $currentSeasonDungeonIds);
        }

        $this->info(sprintf('combatlog:detectstaledata — spell_properties total_removed=%d', $removedCount));
    }

    /**
     * @param Collection<int, int> $currentSeasonDungeonIds
     */
    private function removeStaleSpellProperty(SpellProperty $property, string $cutoff, Collection $currentSeasonDungeonIds): int
    {
        $total        = $this->spellRepository->countWithPropertyInDungeons($property, $currentSeasonDungeonIds);
        $removedCount = 0;

        $this->spellRepository->chunkWithPropertyInDungeons($property, $currentSeasonDungeonIds, 200, function (Collection $spells) use ($property, $cutoff, &$removedCount): void {
            $freshSpellIds = $this->spellPropertyObservationRepository
                ->getSpellIdsObservedSince($spells->pluck('id'), $property, $cutoff)
                ->flip()
                ->all();

            foreach ($spells as $spell) {
                if (!array_key_exists($spell->id, $freshSpellIds)) {
                    $this->clearSpellProperty($spell, $property);
                    $removedCount++;

                    $this->activityEventService->recordSpellPropertyRemoved($spell->id, $property, Carbon::parse($cutoff));
                }
            }
        });

        $this->info(sprintf('combatlog:detectstaledata — spell_property=%s scanned=%d removed=%d', $property->value, $total, $removedCount));

        return $removedCount;
    }

    private function clearSpellProperty(Spell $spell, SpellProperty $property): void
    {
        if ($property === SpellProperty::Aura) {
            $spell->aura = false;
        } elseif ($property === SpellProperty::Debuff) {
            $spell->debuff = false;
        } elseif ($property->isCounter()) {
            $spell->counters_mask &= ~$this->getCounterBit($property);
        } elseif ($property->isImmunityBypass()) {
            $spell->bypasses_immunities_mask &= ~$this->getImmunityBit($property);
        } else {
            $spell->miss_types_mask &= ~$this->getMissTypeBit($property);
        }

        $spell->save();
    }

    private function getMissTypeBit(SpellProperty $property): int
    {
        foreach (SpellMissType::slugsByBit() as $bit => $name) {
            if ($property->value === sprintf('miss_%s', $name)) {
                return $bit;
            }
        }

        throw new LogicException(sprintf('No miss type bit found for SpellProperty: %s', $property->value));
    }

    private function getCounterBit(SpellProperty $property): int
    {
        foreach (SpellCounter::slugsByBit() as $bit => $name) {
            if ($property->value === sprintf('counter_%s', $name)) {
                return $bit;
            }
        }

        throw new LogicException(sprintf('No counter bit found for SpellProperty: %s', $property->value));
    }

    private function getImmunityBit(SpellProperty $property): int
    {
        foreach (SpellImmunity::slugsByBit() as $bit => $name) {
            if ($property->value === sprintf('bypass_%s', $name)) {
                return $bit;
            }
        }

        throw new LogicException(sprintf('No immunity bit found for SpellProperty: %s', $property->value));
    }

    private function pruneOldObservations(): void
    {
        $pruneDate = $this->getPruneCutoff();
        if ($pruneDate === null) {
            $this->info('combatlog:detectstaledata — not enough observation history yet - skipping observation pruning.');

            return;
        }

        $npcCount   = $this->npcCharacteristicObservationRepository->deleteObservedBefore($pruneDate);
        $spellCount = $this->spellPropertyObservationRepository->deleteObservedBefore($pruneDate);

        $this->info(sprintf(
            'combatlog:detectstaledata — pruned npc_observations=%d spell_observations=%d cutoff=%s',
            $npcCount,
            $spellCount,
            $pruneDate,
        ));
    }
}
