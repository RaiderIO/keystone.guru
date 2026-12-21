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
 */
final readonly class SpellCounterFacts
{
    public const string EXTRACTOR = 'spellcounter';

    public const string KIND_REMOVAL = 'removal';

    public const string KIND_LATER_COUNTER = 'later_counter';

    public const string KIND_ABANDONED_CAST = 'abandoned_cast';

    /**
     * @param list<SpellCounterCandidate> $candidates
     */
    public function __construct(public array $candidates = [])
    {
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a later counter does not point at an earlier removal
     */
    public static function fromArray(array $facts): self
    {
        $candidates = [];
        foreach ($facts['candidates'] as $index => $row) {
            if ($row['kind'] === self::KIND_LATER_COUNTER && !(($candidates[$row['removal']] ?? null) instanceof RemovalCandidate)) {
                throw new UnexpectedValueException(sprintf('candidates row %d is malformed', $index));
            }

            $candidates[] = match ($row['kind']) {
                self::KIND_REMOVAL       => RemovalCandidate::fromArray($row),
                self::KIND_LATER_COUNTER => LaterCounterCandidate::fromArray($row),
                default                  => AbandonedCastCandidate::fromArray($row),
            };
        }

        return new self($candidates);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'candidates' => array_map(static fn(SpellCounterCandidate $candidate) => $candidate->toArray(), $this->candidates),
            'extractor'  => self::EXTRACTOR,
        ];
    }
}
