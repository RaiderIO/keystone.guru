<?php

namespace App\Logic\Structs;

/**
 * A range of key levels, both ends included.
 */
readonly class KeyLevelRange
{
    public function __construct(
        public int $min,
        public int $max,
    ) {
    }

    public function getLabel(): string
    {
        return $this->min === $this->max ? sprintf('+%d', $this->min) : sprintf('+%d – +%d', $this->min, $this->max);
    }

    public function equals(?KeyLevelRange $other): bool
    {
        return $other !== null && $this->min === $other->min && $this->max === $other->max;
    }

    public function contains(int $keyLevel): bool
    {
        return $keyLevel >= $this->min && $keyLevel <= $this->max;
    }

    /**
     * The levels in both ranges, null when there are none.
     */
    public function intersect(KeyLevelRange $other): ?KeyLevelRange
    {
        $min = max($this->min, $other->min);
        $max = min($this->max, $other->max);

        return $min <= $max ? new KeyLevelRange($min, $max) : null;
    }

    /**
     * What is left of this range once $other is taken out of it: nothing when $other covers it, two ranges when
     * $other lies strictly inside it, otherwise one.
     *
     * @return list<KeyLevelRange> Lowest levels first
     */
    public function subtract(KeyLevelRange $other): array
    {
        if ($other->max < $this->min || $other->min > $this->max) {
            return [$this];
        }

        $result = [];

        if ($other->min > $this->min) {
            $result[] = new KeyLevelRange($this->min, $other->min - 1);
        }

        if ($other->max < $this->max) {
            $result[] = new KeyLevelRange($other->max + 1, $this->max);
        }

        return $result;
    }
}
