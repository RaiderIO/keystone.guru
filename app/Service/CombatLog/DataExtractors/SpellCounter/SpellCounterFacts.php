<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

use App\Service\CombatLog\DataExtractors\SpellCounters\SpellCounterDefinitions;
use JsonException;
use UnexpectedValueException;

/**
 * The SpellCounter facts of one combat log file: `candidates`, in the order the lines produced them. Each kind is a
 * counter the persister records unless the spell catalog vetoes it:
 *
 * - `removal`: an NPC debuff fell off a player, with the counters that player triggered just before it, newest first
 *   (the first one whose dispel type it can strip counts, unless the debuff ran its natural duration);
 * - `later_counter`: a counter triggered just after a `removal` (by index into the list) that no earlier counter
 *   explained;
 * - `abandoned_cast`: an NPC gave up a cast after a counter, with the debuffs that landed on it meanwhile (any
 *   loss-of-control one explains it instead).
 *
 * The first counter per (spell, property) that passes keeps its NPC and dungeon.
 *
 * @phpstan-type RemovalRow array{attributed_spell_id: int, blocked: bool, dungeon_id: int, kind: string, lifetime_ms: int, npc_id: int|null, properties: list<string>, removed_spell_id: int, signature: string, ts: int}
 * @phpstan-type LaterCounterRow array{dungeon_id: int, kind: string, property: string, removal: int, ts: int}
 * @phpstan-type AbandonedCastRow array{debuff_spell_ids: list<int>, dungeon_id: int, kind: string, npc_id: int, property: string, spell_id: int}
 * @phpstan-type CandidateRow array<string, mixed>
 */
final readonly class SpellCounterFacts
{
    public const string EXTRACTOR = 'spellcounter';

    public const string KIND_REMOVAL = 'removal';

    public const string KIND_LATER_COUNTER = 'later_counter';

    public const string KIND_ABANDONED_CAST = 'abandoned_cast';

    /**
     * @param list<CandidateRow> $candidates
     */
    public function __construct(public array $candidates = [])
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

        $rows = $facts['candidates'] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException(sprintf('Not %s facts: candidates is not a list', self::EXTRACTOR));
        }

        $counterProperties = SpellCounterDefinitions::all()
            ->mapWithKeys(static fn($definition) => [$definition->getProperty()->value => true])
            ->all();
        $isProperty = static fn(mixed $value): bool => is_string($value) && isset($counterProperties[$value]);
        $isList     = static fn(mixed $value, callable $isItem): bool => is_array($value) && array_is_list($value) && count(array_filter($value, $isItem)) === count($value);

        $candidates = [];
        foreach ($rows as $index => $row) {
            $valid = is_array($row) && is_int($row['dungeon_id'] ?? null) && match ($row['kind'] ?? null) {
                self::KIND_REMOVAL => is_int($row['attributed_spell_id'] ?? null) &&
                    is_bool($row['blocked'] ?? null) &&
                    is_int($row['lifetime_ms'] ?? null) &&
                    array_key_exists('npc_id', $row) && ($row['npc_id'] === null || is_int($row['npc_id'])) &&
                    $isList($row['properties'] ?? null, $isProperty) &&
                    is_int($row['removed_spell_id'] ?? null) &&
                    in_array($row['signature'] ?? null, ['A', 'B'], true) &&
                    is_int($row['ts'] ?? null),
                self::KIND_LATER_COUNTER => $isProperty($row['property'] ?? null) &&
                    is_int($row['removal'] ?? null) &&
                    ($candidates[$row['removal']]['kind'] ?? null) === self::KIND_REMOVAL &&
                    is_int($row['ts'] ?? null),
                self::KIND_ABANDONED_CAST => $isList($row['debuff_spell_ids'] ?? null, is_int(...)) &&
                    is_int($row['npc_id'] ?? null) &&
                    $isProperty($row['property'] ?? null) &&
                    is_int($row['spell_id'] ?? null),
                default => false,
            };
            if (!$valid) {
                throw new UnexpectedValueException(sprintf('candidates row %d is malformed', $index));
            }

            $candidates[] = self::canonical($row);
        }

        return new self($candidates);
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
            'candidates' => array_map(self::canonical(...), $this->candidates),
            'extractor'  => self::EXTRACTOR,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<mixed>         $row
     * @return array<string, mixed>
     */
    private static function canonical(array $row): array
    {
        return match ($row['kind']) {
            self::KIND_REMOVAL => [
                'attributed_spell_id' => $row['attributed_spell_id'],
                'blocked'             => $row['blocked'],
                'dungeon_id'          => $row['dungeon_id'],
                'kind'                => $row['kind'],
                'lifetime_ms'         => $row['lifetime_ms'],
                'npc_id'              => $row['npc_id'],
                'properties'          => $row['properties'],
                'removed_spell_id'    => $row['removed_spell_id'],
                'signature'           => $row['signature'],
                'ts'                  => $row['ts'],
            ],
            self::KIND_LATER_COUNTER => [
                'dungeon_id' => $row['dungeon_id'],
                'kind'       => $row['kind'],
                'property'   => $row['property'],
                'removal'    => $row['removal'],
                'ts'         => $row['ts'],
            ],
            default => [
                'debuff_spell_ids' => $row['debuff_spell_ids'],
                'dungeon_id'       => $row['dungeon_id'],
                'kind'             => $row['kind'],
                'npc_id'           => $row['npc_id'],
                'property'         => $row['property'],
                'spell_id'         => $row['spell_id'],
            ],
        };
    }
}
