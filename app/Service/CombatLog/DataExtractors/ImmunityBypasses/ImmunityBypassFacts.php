<?php

namespace App\Service\CombatLog\DataExtractors\ImmunityBypasses;

use JsonException;
use UnexpectedValueException;

/**
 * The ImmunityBypass facts of one combat log file: `bypasses`, every (spell, property) pair an NPC ability landed
 * through an immunity with, in the order the file first confirmed it, with the NPC and dungeon of that first
 * confirmation.
 *
 * Whether the database already has the spell, its category and the property are decided when the facts are applied.
 *
 * @phpstan-type BypassRow array{dungeon_id: int, npc_id: int, property: string, spell_id: int}
 */
final readonly class ImmunityBypassFacts
{
    public const string EXTRACTOR = 'immunitybypass';

    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_LINE_TERMINATORS;

    private const array KEYS = ['dungeon_id', 'npc_id', 'property', 'spell_id'];

    /**
     * @param list<BypassRow> $bypasses
     */
    public function __construct(public array $bypasses = [])
    {
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not ImmunityBypass facts
     */
    public static function fromArray(array $facts): self
    {
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $rows = $facts['bypasses'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException(sprintf('Not %s facts: bypasses is not a list', self::EXTRACTOR));
        }

        $properties = ImmunityDefinitions::all()
            ->mapWithKeys(static fn(ImmunityDefinitionInterface $definition) => [$definition->getProperty()->value => true])
            ->all();

        $bypasses = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new UnexpectedValueException(sprintf('bypasses row %d is malformed', $index));
            }

            $bypass = [];
            foreach (self::KEYS as $key) {
                $value = $row[$key] ?? null;
                $valid = $key === 'property' ? is_string($value) && isset($properties[$value]) : is_int($value);
                if (!$valid) {
                    throw new UnexpectedValueException(sprintf('bypasses row %d is malformed', $index));
                }

                $bypass[$key] = $value;
            }

            $bypasses[] = $bypass;
        }

        /** @var list<BypassRow> $bypasses */
        return new self($bypasses);
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
            'bypasses' => array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'npc_id'     => $row['npc_id'],
                'property'   => $row['property'],
                'spell_id'   => $row['spell_id'],
            ], $this->bypasses),
            'extractor' => self::EXTRACTOR,
        ], self::JSON_FLAGS);
    }
}
