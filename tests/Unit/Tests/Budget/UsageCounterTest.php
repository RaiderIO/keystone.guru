<?php

namespace Tests\Unit\Tests\Budget;

use App\Models\Expansion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Budget\UsageCounter;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('TestBudget')]
#[Group(Tier::FULL)]
final class UsageCounterTest extends TestCase
{
    #[Test]
    public function watch_givenFakedEventsAndAPurgedConnection_countsEveryQuery(): void
    {
        // Arrange
        $before = UsageCounter::queries();
        Event::fake();

        // Act
        Expansion::query()->count();
        DB::purge();
        Expansion::query()->count();

        // Assert
        $this->assertSame(2, UsageCounter::queries() - $before);
    }
}
