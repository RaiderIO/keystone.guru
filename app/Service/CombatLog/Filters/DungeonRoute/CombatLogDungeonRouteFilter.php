<?php

namespace App\Service\CombatLog\Filters\DungeonRoute;

use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\Filters\BaseCombatFilter;
use App\Service\CombatLog\Filters\BaseCombatLogFilter;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;

/**
 * Collects all information required to create a dungeon route.
 */
class CombatLogDungeonRouteFilter extends BaseCombatLogFilter
{
    private readonly SpecialEventsFilter $specialEventsFilter;

    private readonly CombatFilter $combatFilter;

    private readonly SpellFilter $spellFilter;

    public function __construct(SpellRepositoryInterface $spellRepository)
    {
        parent::__construct();

        $this->specialEventsFilter = new SpecialEventsFilter($this->resultEvents);
        $this->combatFilter        = new CombatFilter($this->resultEvents);
        $this->spellFilter         = new SpellFilter($this->resultEvents, $spellRepository);

        $this->addFilter($this->specialEventsFilter);
        $this->addFilter($this->combatFilter);
        $this->addFilter($this->spellFilter);
    }

    /**
     * @param Collection<int, int> $validNpcIds
     */
    public function setValidNpcIds(Collection $validNpcIds): self
    {
        $this->combatFilter->setValidNpcIds($validNpcIds);

        return $this;
    }

    /**
     * @return Collection<string, AdvancedCombatLogEvent>
     *
     * @see BaseCombatFilter::getEngagedEnemies()
     */
    public function getEngagedEnemies(): Collection
    {
        return $this->combatFilter->getEngagedEnemies();
    }
}
