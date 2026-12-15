<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Repositories\Interfaces\CombatLog\CombatLogEncounterObservationRepositoryInterface;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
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
        private readonly SpellRepositorySwooleInterface                   $spellRepository,
        private readonly WalkGraphFactsPersister                          $walkGraphFactsPersister,
        private readonly CombatLogEncounterObservationRepositoryInterface $combatLogEncounterObservationRepository,
        private readonly NpcWorthFactsPersister                           $npcWorthFactsPersister,
    ) {
    }

    public function createExtractors(): Collection
    {
        $spellPropertyObservationBuffer = new SpellPropertyObservationBuffer();

        $factsSubprocess = (bool)config('keystoneguru.combat_log_facts_subprocess.enabled');

        // The subprocess extractor takes the place of every extractor it ports, at the first one's position
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect(array_values(array_filter([
            new CreateMissingNpcDataExtractor(),
            new SpellDataExtractor($this->spellRepository, $spellPropertyObservationBuffer),
            new NpcCharacteristicDataExtractor($this->spellRepository),
            new SpellCounterDataExtractor($this->spellRepository, $spellPropertyObservationBuffer),
            new ImmunityBypassDataExtractor($spellPropertyObservationBuffer),
            $factsSubprocess ?
                app(FactSetSubprocessDataExtractor::class) :
                new WalkGraphDataExtractor($this->walkGraphFactsPersister),
            new EncounterMechanicDataExtractor($this->combatLogEncounterObservationRepository),
            $factsSubprocess ? null : new NpcWorthDataExtractor($this->npcWorthFactsPersister),
            new SpellPropertyObservationFlushDataExtractor($spellPropertyObservationBuffer),
        ])));

        return $extractors;
    }
}
