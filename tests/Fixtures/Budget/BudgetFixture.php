<?php

namespace Tests\Fixtures\Budget;

use App\Models\Expansion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Attributes\SlowTest;
use Tests\TestCase;
use Tests\Tier\Tier;

/**
 * Run by TestUsageExtensionTest only: the suites take files that end in Test.php.
 */
final class BudgetFixture extends TestCase
{
    #[Test]
    #[TestWith([1])]
    #[TestWith([2])]
    public function light(int $number): void
    {
        $this->assertGreaterThan(0, $number);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function full(): void
    {
        Expansion::query()->count();
        Expansion::query()->count();

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function fails(): void
    {
        $this->fail('On purpose');
    }

    #[SlowTest('Compares the whole mapping')]
    public function statesAReason(): void
    {
    }

    #[SlowTest(' ')]
    public function statesNoReason(): void
    {
    }
}
