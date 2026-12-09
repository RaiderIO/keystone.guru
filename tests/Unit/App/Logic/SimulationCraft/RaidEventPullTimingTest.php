<?php

namespace Tests\Unit\App\Logic\SimulationCraft;

use App\Logic\SimulationCraft\RaidEventPullTiming;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('SimulationCraft')]
final class RaidEventPullTimingTest extends TestCase
{
    #[Test]
    public function getCooldownMs_givenTimeTriggerWithCooldown_returnsCooldown(): void
    {
        // Arrange
        $timing = RaidEventPullTiming::atTime(5000, 30000);

        // Act
        $result = $timing->getCooldownMs();

        // Assert
        $this->assertSame(30000, $result);
    }

    #[Test]
    public function getCooldownMs_givenTimeTriggerWithoutCooldown_returnsNull(): void
    {
        // Arrange
        $timing = RaidEventPullTiming::atTime(5000, null);

        // Act
        $result = $timing->getCooldownMs();

        // Assert
        $this->assertNull($result);
        $this->assertTrue($timing->isOnce());
    }

    #[Test]
    public function getCooldownMs_givenZeroCooldown_returnsZero(): void
    {
        // Arrange
        $timing = RaidEventPullTiming::atTime(0, 0);

        // Act
        $result = $timing->getCooldownMs();

        // Assert
        $this->assertSame(0, $result);
        $this->assertFalse($timing->isOnce());
    }

    #[Test]
    public function getCooldownMs_givenHealthTrigger_returnsCooldown(): void
    {
        // Arrange
        $timing = RaidEventPullTiming::atHealth(50.0, 'Boss', 20000);

        // Act
        $result = $timing->getCooldownMs();

        // Assert
        $this->assertSame(20000, $result);
    }
}
