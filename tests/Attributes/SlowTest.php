<?php

namespace Tests\Attributes;

/**
 * Lets a test go over the limits of Tests\Budget\BudgetReport. Counts only with a reason, for the reader who wonders
 * why the test cannot be smaller.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class SlowTest
{
    public function __construct(public string $reason = '')
    {
    }
}
