<?php

namespace App\Service\Team\Dtos;

/**
 * What somebody asks the team's overview for: a lineup, a dungeon and a key level. It comes from an address or a cookie,
 * so any of them may be missing, out of date or made up.
 */
readonly class TeamOverviewChoice
{
    public function __construct(
        public ?string $lineup = null,
        public ?string $dungeon = null,
        public ?int    $level = null,
    ) {
    }

    /**
     * @param array<mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $level = self::toText($values['level'] ?? null);

        return new self(
            self::toText($values['lineup'] ?? null),
            self::toText($values['dungeon'] ?? null),
            $level !== null && ctype_digit($level) ? (int)$level : null,
        );
    }

    /**
     * @return array<string, string|int> Without what was not chosen
     */
    public function toArray(): array
    {
        return array_filter([
            'lineup'  => $this->lineup,
            'dungeon' => $this->dungeon,
            'level'   => $this->level,
        ], static fn(string|int|null $value): bool => $value !== null);
    }

    private static function toText(mixed $value): ?string
    {
        return is_scalar($value) && (string)$value !== '' ? (string)$value : null;
    }
}
