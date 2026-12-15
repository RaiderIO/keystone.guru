<?php

namespace App\Service\CombatLog\DataExtractors\NpcCharacteristic;

use UnexpectedValueException;

/**
 * The NpcCharacteristic facts of one combat log file: `aura_sightings`, every (NPC, spell) pair whose spell a
 * SPELL_AURA_APPLIED put on a real NPC, in the order the file first produced it.
 *
 * Which spells prove a characteristic, whether the NPC exists or already has it, and the observation date are decided
 * when the facts are applied.
 */
final readonly class NpcCharacteristicFacts
{
    public const string EXTRACTOR = 'npccharacteristic';

    /**
     * @param list<AuraSighting> $auraSightings
     */
    public function __construct(public array $auraSightings = [])
    {
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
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
            $auraSightings[] = AuraSighting::fromArray($row);
        }

        return new self($auraSightings);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'aura_sightings' => array_map(static fn(AuraSighting $auraSighting) => $auraSighting->toArray(), $this->auraSightings),
            'extractor'      => self::EXTRACTOR,
        ];
    }
}
