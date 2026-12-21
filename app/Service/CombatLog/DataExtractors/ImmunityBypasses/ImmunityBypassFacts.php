<?php

namespace App\Service\CombatLog\DataExtractors\ImmunityBypasses;

use UnexpectedValueException;

/**
 * The ImmunityBypass facts of one combat log file: `bypasses`, every (spell, property) pair an NPC ability landed
 * through an immunity with, in the order the file first confirmed it, with the NPC and dungeon of that first
 * confirmation.
 *
 * Whether the database already has the spell, its category and the property are decided when the facts are applied.
 */
final readonly class ImmunityBypassFacts
{
    public const string EXTRACTOR = 'immunitybypass';

    /**
     * @param list<ImmunityBypass> $bypasses
     */
    public function __construct(public array $bypasses = [])
    {
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a bypass carries a property no immunity definition has
     */
    public static function fromArray(array $facts): self
    {
        $properties = ImmunityDefinitions::all()
            ->mapWithKeys(static fn(ImmunityDefinitionInterface $definition) => [$definition->getProperty()->value => true])
            ->all();

        $bypasses = [];
        foreach ($facts['bypasses'] as $index => $row) {
            if (!isset($properties[$row['property']])) {
                throw new UnexpectedValueException(sprintf('bypasses row %d is malformed', $index));
            }

            $bypasses[] = ImmunityBypass::fromArray($row);
        }

        return new self($bypasses);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'bypasses'  => array_map(static fn(ImmunityBypass $bypass) => $bypass->toArray(), $this->bypasses),
            'extractor' => self::EXTRACTOR,
        ];
    }
}
