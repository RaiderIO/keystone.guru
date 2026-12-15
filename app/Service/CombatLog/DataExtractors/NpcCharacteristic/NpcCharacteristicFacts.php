<?php

namespace App\Service\CombatLog\DataExtractors\NpcCharacteristic;

use JsonException;
use UnexpectedValueException;

/**
 * The NpcCharacteristic facts of one combat log file: `aura_sightings`, every (NPC, spell) pair whose spell a
 * SPELL_AURA_APPLIED put on a real NPC, in the order the file first produced it.
 *
 * Which spells prove a characteristic, whether the NPC exists or already has it, and the observation date are decided
 * when the facts are applied.
 *
 * @phpstan-type AuraSightingRow array{npc_id: int, spell_id: int}
 */
final readonly class NpcCharacteristicFacts
{
    public const string EXTRACTOR = 'npccharacteristic';

    /**
     * @param list<AuraSightingRow> $auraSightings
     */
    public function __construct(public array $auraSightings = [])
    {
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not NpcCharacteristic facts
     */
    public static function fromArray(array $facts): self
    {
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $rows = $facts['aura_sightings'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException(sprintf('Not %s facts: aura_sightings is not a list', self::EXTRACTOR));
        }

        $auraSightings = [];
        /** @var array<string, true> $seen */
        $seen = [];
        foreach ($rows as $index => $row) {
            $npcId   = is_array($row) ? ($row['npc_id'] ?? null) : null;
            $spellId = is_array($row) ? ($row['spell_id'] ?? null) : null;
            if (!is_int($npcId) || !is_int($spellId) || $npcId < 0 || $spellId < 0) {
                throw new UnexpectedValueException(sprintf('aura_sightings row %d is malformed', $index));
            }

            $key = sprintf('%d-%d', $npcId, $spellId);
            if (isset($seen[$key])) {
                throw new UnexpectedValueException(sprintf('aura_sightings row %d repeats an earlier row', $index));
            }

            $seen[$key]      = true;
            $auraSightings[] = ['npc_id' => $npcId, 'spell_id' => $spellId];
        }

        return new self($auraSightings);
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
            'aura_sightings' => array_map(static fn(array $row) => [
                'npc_id'   => $row['npc_id'],
                'spell_id' => $row['spell_id'],
            ], $this->auraSightings),
            'extractor' => self::EXTRACTOR,
        ], JSON_THROW_ON_ERROR);
    }
}
