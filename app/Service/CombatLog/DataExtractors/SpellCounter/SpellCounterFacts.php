<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

use App\Models\CombatLog\SpellProperty;
use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
use JsonException;
use UnexpectedValueException;

/**
 * The SpellCounter facts of one combat log file: `counters`, every (spell, counter property) pair the file showed a
 * player countering, in the order the file first showed it, with the NPC (when known) and the dungeon of that first
 * detection. Whether the database has the spell, already holds the property, and may assign the spell to the NPC is
 * decided when the facts are applied.
 *
 * @phpstan-type CounterRow array{dungeon_id: int, npc_id: int|null, property: string, spell_id: int}
 */
final readonly class SpellCounterFacts
{
    public const string EXTRACTOR = 'spellcounter';

    /**
     * @param list<CounterRow> $counters
     */
    public function __construct(public array $counters = [])
    {
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not SpellCounter facts
     */
    public static function fromArray(array $facts): self
    {
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $rows = $facts['counters'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException(sprintf('Not %s facts: counters is not a list', self::EXTRACTOR));
        }

        $counterProperties = SpellCounterDefinitions::all()
            ->mapWithKeys(static fn($definition) => [$definition->getProperty()->value => true])
            ->all();

        $counters = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row) ||
                !is_int($row['dungeon_id'] ?? null) ||
                !(is_int($row['npc_id'] ?? null) || (array_key_exists('npc_id', $row) && $row['npc_id'] === null)) ||
                !is_string($row['property'] ?? null) ||
                SpellProperty::tryFrom($row['property']) === null ||
                !isset($counterProperties[$row['property']]) ||
                !is_int($row['spell_id'] ?? null)) {
                throw new UnexpectedValueException(sprintf('counters row %d is malformed', $index));
            }

            $counters[] = [
                'dungeon_id' => $row['dungeon_id'],
                'npc_id'     => $row['npc_id'],
                'property'   => $row['property'],
                'spell_id'   => $row['spell_id'],
            ];
        }

        return new self($counters);
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
            'counters' => array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'npc_id'     => $row['npc_id'],
                'property'   => $row['property'],
                'spell_id'   => $row['spell_id'],
            ], $this->counters),
            'extractor' => self::EXTRACTOR,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
