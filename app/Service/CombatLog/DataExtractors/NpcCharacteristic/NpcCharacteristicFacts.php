<?php

namespace App\Service\CombatLog\DataExtractors\NpcCharacteristic;

use UnexpectedValueException;

/**
 * The NpcCharacteristic facts of one combat log file: `aura_sightings`, every (NPC, spell) pair whose spell a
 * SPELL_AURA_APPLIED put on a real NPC, in the order the file first produced it.
 *
 * Which spells prove a characteristic, whether the NPC exists or already has it, and the observation date are decided
 * when the facts are applied.
 *
 * @phpstan-type AuraSightingRow array{npc_id: int, spell_id: int}
 * @phpstan-type NpcCharacteristicFactsArray array{aura_sightings: list<AuraSightingRow>, extractor: string}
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
     * @param NpcCharacteristicFactsArray $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a sighting repeats an earlier one
     */
    public static function fromArray(array $facts): self
    {
        $auraSightings = [];
        /** @var array<string, true> $seen */
        $seen = [];
        foreach ($facts['aura_sightings'] as $index => $row) {
            $key = sprintf('%d-%d', $row['npc_id'], $row['spell_id']);
            if (isset($seen[$key])) {
                throw new UnexpectedValueException(sprintf('aura_sightings row %d repeats an earlier row', $index));
            }

            $seen[$key]      = true;
            $auraSightings[] = ['npc_id' => $row['npc_id'], 'spell_id' => $row['spell_id']];
        }

        return new self($auraSightings);
    }

    /**
     * @return array{aura_sightings: list<AuraSightingRow>, extractor: string}
     */
    public function toArray(): array
    {
        return [
            'aura_sightings' => array_map(static fn(array $row) => [
                'npc_id'   => $row['npc_id'],
                'spell_id' => $row['spell_id'],
            ], $this->auraSightings),
            'extractor' => self::EXTRACTOR,
        ];
    }
}
