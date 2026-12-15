<?php

namespace App\Service\CombatLog\DataExtractors\CreateMissingNpc;

use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Summon;
use Wotuu\WowCombatLog\Guid\Creature;
use Wotuu\WowCombatLog\Guid\Guid;

/**
 * The CreateMissingNpc facts of one combat log file, line by line, from plain data alone: the first line whose
 * advanced info GUID is a creature, per creature, unless a SUMMON named that creature on an earlier line.
 */
final class CreateMissingNpcFactsCollector
{
    /** @var array<int, true> NPC ids already sighted or summoned in this file */
    private array $checkedNpcIds;

    /** @var list<array{dungeon_id: int, has_owner: bool, name: string|null, npc_id: int}> */
    private array $npcSightings = [];

    /**
     * @param list<int> $summonedNpcIds NPCs that are summoned without a SUMMON event
     */
    public function __construct(private readonly array $summonedNpcIds)
    {
        $this->checkedNpcIds = array_fill_keys($this->summonedNpcIds, true);
    }

    public function extract(int $dungeonId, BaseEvent $parsedEvent): void
    {
        if ($parsedEvent instanceof CombatLogEvent && $parsedEvent->getSuffix() instanceof Summon) {
            $guid = $parsedEvent->getGenericData()->getDestGuid();
            if ($guid instanceof Creature) {
                $this->checkedNpcIds[$guid->getId()] = true;
            }

            return;
        }

        if (!($parsedEvent instanceof AdvancedCombatLogEvent)) {
            return;
        }

        $advancedData = $parsedEvent->getAdvancedData();

        // A Player- info GUID can never be an NPC, so those lines skip Guid construction entirely
        if (!Guid::isCreatureGuidString($advancedData->getInfoGuidRaw())) {
            return;
        }

        $guid = $advancedData->getInfoGuid();
        if (!($guid instanceof Creature) || isset($this->checkedNpcIds[$guid->getId()])) {
            return;
        }

        $this->checkedNpcIds[$guid->getId()] = true;

        $genericData = $parsedEvent->getGenericData();
        if ($genericData->getSourceGuidRaw() === $guid->getGuid()) {
            $name = self::toValidUtf8($genericData->getSourceName());
        } elseif ($genericData->getDestGuidRaw() === $guid->getGuid()) {
            $name = self::toValidUtf8($genericData->getDestName());
        } else {
            $name = null;
        }

        $this->npcSightings[] = [
            'dungeon_id' => $dungeonId,
            'has_owner'  => $name !== null && $advancedData->getOwnerGuid() !== null,
            'name'       => $name,
            'npc_id'     => $guid->getId(),
        ];
    }

    /**
     * The facts so far; the collector starts over for the next file.
     */
    public function finish(): CreateMissingNpcFacts
    {
        $facts = new CreateMissingNpcFacts($this->npcSightings);

        $this->npcSightings  = [];
        $this->checkedNpcIds = array_fill_keys($this->summonedNpcIds, true);

        return $facts;
    }

    /**
     * Replaces every maximal invalid UTF-8 subsequence with U+FFFD, as Rust's String::from_utf8_lossy does; a utf8mb4
     * column rejects the raw bytes.
     */
    private static function toValidUtf8(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $substituteCharacter = mb_substitute_character();
        mb_substitute_character(0xFFFD);

        try {
            return mb_scrub($value, 'UTF-8');
        } finally {
            mb_substitute_character($substituteCharacter);
        }
    }
}
