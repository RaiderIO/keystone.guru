<?php

namespace App\Service\CombatLog\Filters\DungeonRoute;

use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\Interfaces\CombatLogParserInterface;
use App\Service\CombatLog\ResultEvents\BaseResultEvent;
use App\Service\CombatLog\ResultEvents\SpellCast;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell as SpellPrefix;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\CastSuccess;

/**
 * Captures SPELL_CAST_SUCCESS events for all spells marked selectable in the DB and emits SpellCast result events.
 */
class SpellFilter implements CombatLogParserInterface
{
    /** @var Collection<int, int> */
    private readonly Collection $spellsToTrack;

    /**
     * @param Collection<int, BaseResultEvent> $resultEvents
     */
    public function __construct(
        private readonly Collection $resultEvents,
        SpellRepositoryInterface    $spellRepository,
    ) {
        $this->spellsToTrack = $spellRepository->getAllSelectableIds();
    }

    public function parse(BaseEvent $combatLogEvent, int $lineNr): bool
    {
        if (!($combatLogEvent instanceof AdvancedCombatLogEvent)) {
            return false;
        }

        if (!($combatLogEvent->getPrefix() instanceof SpellPrefix) || !($combatLogEvent->getSuffix() instanceof CastSuccess)) {
            return false;
        }

        /** @var SpellPrefix $prefix */
        $prefix = $combatLogEvent->getPrefix();

        $isValidSpell = $this->spellsToTrack->search($prefix->getSpellId()) !== false;
        if ($isValidSpell) {
            $this->resultEvents->push(new SpellCast($combatLogEvent));
        }

        return $isValidSpell;
    }
}
