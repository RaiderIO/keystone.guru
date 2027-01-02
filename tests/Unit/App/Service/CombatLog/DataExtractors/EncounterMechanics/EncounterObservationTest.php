<?php

namespace Tests\Unit\App\Service\CombatLog\DataExtractors\EncounterMechanics;

use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterObservation;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('CombatLog')]
#[Group('EncounterMechanics')]
final class EncounterObservationTest extends TestCase
{
    private const int START_MS = 1_000_000;

    private const int ADD_NPC_ID = 800_010;

    private const string FLAGS_HOSTILE = '0xa48';

    #[Test]
    public function toData_givenAUnitGoneWithoutAUnitDied_writesHowLongItWasSeen(): void
    {
        // Arrange
        $observation = $this->createObservation();
        $this->see($observation, 1, 10_000, 12_000, 14_250);

        // Act
        $add = $this->getAdd($observation, 60_000);

        // Assert
        $this->assertSame([4_250], $add['vanished_after_ms']);
        $this->assertSame([], $add['lifetimes_ms']);
        $this->assertSame(0, $add['deaths']);
    }

    #[Test]
    public function toData_givenAUnitWithAUnitDied_writesItsLifetimeOnly(): void
    {
        // Arrange - an aura fading off the corpse is a later sighting
        $observation = $this->createObservation();
        $this->see($observation, 1, 10_000, 14_000);
        $observation->recordDeath($this->guid(1), self::START_MS + 14_000);
        $this->see($observation, 1, 15_000);

        // Act
        $add = $this->getAdd($observation, 60_000);

        // Assert
        $this->assertSame([4_000], $add['lifetimes_ms']);
        $this->assertSame([], $add['vanished_after_ms']);
    }

    #[Test]
    public function toData_givenUnitsStillUpWhenTheEncounterEnds_leavesThemOut(): void
    {
        // Arrange - the first was last seen just within the margin before the end, the second just outside it
        $observation = $this->createObservation();
        $this->see($observation, 1, 10_000, 60_000 - EncounterObservation::STILL_UP_AT_END_MS + 1);
        $this->see($observation, 2, 10_000, 60_000 - EncounterObservation::STILL_UP_AT_END_MS);

        // Act
        $add = $this->getAdd($observation, 60_000);

        // Assert
        $this->assertSame([50_000 - EncounterObservation::STILL_UP_AT_END_MS], $add['vanished_after_ms']);
    }

    #[Test]
    public function toData_givenAUnitSeenAtOneMomentOnly_leavesItOut(): void
    {
        // Arrange
        $observation = $this->createObservation();
        $this->see($observation, 1, 10_000, 10_000);
        $this->see($observation, 2, 10_000, 13_000);

        // Act
        $add = $this->getAdd($observation, 60_000);

        // Assert
        $this->assertSame(2, $add['count']);
        $this->assertSame([3_000], $add['vanished_after_ms']);
    }

    #[Test]
    public function toData_givenMoreVanishedUnitsThanTheCap_keepsTheFirst(): void
    {
        // Arrange
        $observation = $this->createObservation();
        for ($spawn = 1; $spawn <= EncounterObservation::MAX_LIFETIMES_PER_NPC + 1; $spawn++) {
            $this->see($observation, $spawn, $spawn * 100, $spawn * 200);
        }

        // Act
        $add = $this->getAdd($observation, 60_000);

        // Assert
        $this->assertSame(
            range(100, EncounterObservation::MAX_LIFETIMES_PER_NPC * 100, 100),
            $add['vanished_after_ms'],
        );
    }

    private function createObservation(): EncounterObservation
    {
        return new EncounterObservation(8_001, 1, 16, null, self::START_MS);
    }

    private function see(EncounterObservation $observation, int $spawn, int ...$offsetsMs): void
    {
        foreach ($offsetsMs as $offsetMs) {
            $observation->seeUnit($this->guid($spawn), self::FLAGS_HOSTILE, self::START_MS + $offsetMs);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getAdd(EncounterObservation $observation, int $encounterEndOffsetMs): array
    {
        return $observation->toData(self::START_MS + $encounterEndOffsetMs)['npcs'][self::ADD_NPC_ID];
    }

    private function guid(int $spawn): string
    {
        return sprintf('Creature-0-1-2-3-%d-%010d', self::ADD_NPC_ID, $spawn);
    }
}
