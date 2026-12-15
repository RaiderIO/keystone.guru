<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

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
 * @phpstan-type RemovalRow array{attributed_spell_id: int, blocked: bool, dungeon_id: int, kind: 'removal', lifetime_ms: int, npc_id: int|null, properties: list<string>, removed_spell_id: int, signature: string, ts: int}
 * @phpstan-type LaterCounterRow array{dungeon_id: int, kind: 'later_counter', property: string, removal: int, ts: int}
 * @phpstan-type AbandonedCastRow array{debuff_spell_ids: list<int>, dungeon_id: int, kind: 'abandoned_cast', npc_id: int, property: string, spell_id: int}
 * @phpstan-type CandidateRow array<string, mixed>
 * @phpstan-type SpellCounterFactsArray array{candidates: list<RemovalRow|LaterCounterRow|AbandonedCastRow>, extractor: string}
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
     * @param SpellCounterFactsArray $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a later counter does not point at an earlier removal
     */
    public static function fromArray(array $facts): self
    {
        $candidates = [];
        foreach ($facts['candidates'] as $index => $row) {
            if ($row['kind'] === self::KIND_LATER_COUNTER && ($candidates[$row['removal']]['kind'] ?? null) !== self::KIND_REMOVAL) {
                throw new UnexpectedValueException(sprintf('candidates row %d is malformed', $index));
            }

            $candidates[] = self::canonical($row);
        }

        return new self($candidates);
    }

    /**
     * @return array{candidates: list<array<string, mixed>>, extractor: string}
     */
    public function toArray(): array
    {
        return [
            'candidates' => array_map(self::canonical(...), $this->candidates),
            'extractor'  => self::EXTRACTOR,
        ];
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
