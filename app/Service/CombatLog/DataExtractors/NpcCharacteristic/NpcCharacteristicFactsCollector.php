<?php

namespace App\Service\CombatLog\DataExtractors\NpcCharacteristic;

use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Prefixes\Spell;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\AuraApplied\AuraAppliedInterface;
use Wotuu\WowCombatLog\Guid\Creature;

/**
 * The NpcCharacteristic facts of one combat log file, line by line, from plain data alone: every spell whose aura
 * landed on a real (not pet, not vehicle) NPC.
 */
final class NpcCharacteristicFactsCollector
{
    /** @var array<string, array{npc_id: int, spell_id: int}> */
    private array $auraSightings = [];

    public function extract(BaseEvent $parsedEvent): void
    {
        if (!($parsedEvent instanceof CombatLogEvent)) {
            return;
        }

        $prefix = $parsedEvent->getPrefix();
        if (!($prefix instanceof Spell)) {
            return;
        }

        if (!($parsedEvent->getSuffix() instanceof AuraAppliedInterface)) {
            return;
        }

        $destGuid = $parsedEvent->getGenericData()->getDestGuid();
        if (!($destGuid instanceof Creature) ||
            $destGuid->getUnitType() !== Creature::CREATURE_UNIT_TYPE_CREATURE) {
            return;
        }

        $this->auraSightings[sprintf('%d-%d', $destGuid->getId(), $prefix->getSpellId())] ??= [
            'npc_id'   => $destGuid->getId(),
            'spell_id' => $prefix->getSpellId(),
        ];
    }

    /**
     * The facts so far; the collector starts over for the next file.
     */
    public function finish(): NpcCharacteristicFacts
    {
        $facts = new NpcCharacteristicFacts(array_values($this->auraSightings));

        $this->auraSightings = [];

        return $facts;
    }
}
