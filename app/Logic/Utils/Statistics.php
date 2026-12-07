<?php

namespace App\Logic\Utils;

use InvalidArgumentException;

class Statistics
{
    /**
     * The middle value of the list, or the mean of the two middle values when the count is even. The list does not
     * need to be sorted.
     *
     * @param array<int|float> $values
     *
     * @throws InvalidArgumentException When the list is empty: it has no median.
     */
    public static function median(array $values): float
    {
        if ($values === []) {
            throw new InvalidArgumentException('Unable to take the median of an empty list');
        }

        sort($values);
        $count  = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1 ? (float)$values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }
}
