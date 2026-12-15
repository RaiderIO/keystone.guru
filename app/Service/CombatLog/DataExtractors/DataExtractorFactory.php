<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\EncounterMechanicFactsPersister;
use App\Service\CombatLog\FactSet\FactSetCreateMissingNpcDataExtractor;
use App\Service\CombatLog\FactSet\FactSetImmunityBypassDataExtractor;
use App\Service\CombatLog\FactSet\FactSetNpcCharacteristicDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSpellCounterDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSpellDataDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\NpcCharacteristicFactsPersister;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use App\Service\CombatLog\FactSet\WalkGraphFactsPersister;
use Illuminate\Support\Collection;

class DataExtractorFactory implements DataExtractorFactoryInterface
{
    /**
     * The Swoole spell repository is process-persistent (bound with app()->instance() in
     * OctaneServiceProvider), so its memoized spell catalogs survive across jobs in a long-lived queue
     * worker - that is what makes extractor construction cheap after the first job (#4058).
     */
    public function __construct(
        private readonly SpellRepositorySwooleInterface  $spellRepository,
        private readonly WalkGraphFactsPersister         $walkGraphFactsPersister,
        private readonly EncounterMechanicFactsPersister $encounterMechanicFactsPersister,
        private readonly NpcWorthFactsPersister          $npcWorthFactsPersister,
        private readonly CreateMissingNpcFactsPersister  $createMissingNpcFactsPersister,
        private readonly SpellDataFactsPersister         $spellDataFactsPersister,
    ) {
    }

    public function createExtractors(): Collection
    {
        $spellPropertyObservationBuffer = new SpellPropertyObservationBuffer();

        $factSetExtractor = config('keystoneguru.combat_log_facts_subprocess.enabled') ? app(FactSetSubprocessDataExtractor::class) : null;

        // The subprocess extractor takes the place of the extractors it ports, at WalkGraph's position; the NPCs it
        // creates are created at CreateMissingNpc's, and its spell data is applied at SpellData's
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect(array_values(array_filter([
            $factSetExtractor === null ?
                new CreateMissingNpcDataExtractor($this->createMissingNpcFactsPersister) :
                new FactSetCreateMissingNpcDataExtractor($factSetExtractor),
            $factSetExtractor === null ?
                new SpellDataExtractor($this->spellDataFactsPersister, $spellPropertyObservationBuffer) :
                new FactSetSpellDataDataExtractor($factSetExtractor, $spellPropertyObservationBuffer),
            $factSetExtractor === null ?
                new NpcCharacteristicDataExtractor($this->spellRepository) :
                new FactSetNpcCharacteristicDataExtractor($factSetExtractor, $this->spellRepository, app(NpcCharacteristicFactsPersister::class)),
            $factSetExtractor === null ?
                new SpellCounterDataExtractor($spellPropertyObservationBuffer) :
                new FactSetSpellCounterDataExtractor($factSetExtractor, $spellPropertyObservationBuffer),
            $factSetExtractor === null ?
                new ImmunityBypassDataExtractor($spellPropertyObservationBuffer) :
                new FactSetImmunityBypassDataExtractor($factSetExtractor, $spellPropertyObservationBuffer),
            $factSetExtractor ?? new WalkGraphDataExtractor($this->walkGraphFactsPersister),
            $factSetExtractor === null ? new EncounterMechanicDataExtractor($this->encounterMechanicFactsPersister) : null,
            $factSetExtractor === null ? new NpcWorthDataExtractor($this->npcWorthFactsPersister) : null,
            new SpellPropertyObservationFlushDataExtractor($spellPropertyObservationBuffer),
        ])));

        return $extractors;
    }
}
