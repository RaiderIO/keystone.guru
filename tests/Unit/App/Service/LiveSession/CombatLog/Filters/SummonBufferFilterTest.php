<?php

namespace Tests\Unit\App\Service\LiveSession\CombatLog\Filters;

use App\Service\LiveSession\CombatLog\Filters\SummonBufferFilter;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatEvents\CombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Suffix;
use Wotuu\WowCombatLog\CombatEvents\Suffixes\Summon;

#[Group('LiveSession')]
#[Group('SummonBufferFilter')]
final class SummonBufferFilterTest extends PublicTestCase
{
    #[Test]
    public function shouldKeep_givenSummonEvent_returnsTrue(): void
    {
        // Arrange
        $filter = new SummonBufferFilter();
        $event  = $this->createStub(CombatLogEvent::class);
        $event->method('getSuffix')->willReturn($this->createStub(Summon::class));

        // Act & Assert
        $this->assertTrue($filter->shouldKeep($event));
    }

    #[Test]
    public function shouldKeep_givenNonSummonSuffix_returnsFalse(): void
    {
        // Arrange
        $filter = new SummonBufferFilter();
        $event  = $this->createStub(CombatLogEvent::class);
        $event->method('getSuffix')->willReturn($this->createStub(Suffix::class));

        // Act & Assert
        $this->assertFalse($filter->shouldKeep($event));
    }

    #[Test]
    public function shouldKeep_givenNonCombatLogEvent_returnsFalse(): void
    {
        // Arrange
        $filter = new SummonBufferFilter();
        $event  = $this->createStub(BaseEvent::class);

        // Act & Assert
        $this->assertFalse($filter->shouldKeep($event));
    }
}
