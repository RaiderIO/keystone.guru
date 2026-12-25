<?php

namespace Tests\Unit\App\Service\Spell\Description;

use App\Service\Spell\Description\Dtos\SpellDamageMeasurementOutcome;
use App\Service\Spell\Description\Dtos\SpellDescriptionValue;
use App\Service\Spell\Description\Dtos\SpellDescriptionValueKind;
use App\Service\Spell\Description\SpellDamageMultiplierMeasurer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Spell')]
#[Group('Wowhead')]
final class SpellDamageMultiplierMeasurerTest extends PublicTestCase
{
    /**
     * Triple Shot (1296220): Wowhead's text has a radius between the damage and the period that ours lacks.
     */
    #[Test]
    public function measure_givenTooltipWithNumberOursLacks_returnsMultiplierOfTheNumbersBetweenTheSameWords(): void
    {
        // Arrange
        $format = "Rav'i shoots globs of venom at 3 enemies that each inflict %1\$s Nature damage and an additional %2\$s Nature damage to enemies within  yd every %3\$s sec for %4\$s.";
        $values = [
            $this->damage(12, '10,545'),
            $this->damage(4.25, '3,735'),
            new SpellDescriptionValue(SpellDescriptionValueKind::Period, '1'),
            new SpellDescriptionValue(SpellDescriptionValueKind::Duration, '10 sec'),
        ];
        $tooltip = "Triple Shot   100 yd range 2 sec cast        Rav'i shoots globs of venom at 3 enemies that each inflict 116379 Nature damage and an additional 41218 Nature damage to enemies within 5 yd every 1 sec for 10 sec.";

        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure($format, $values, $tooltip);

        // Assert
        $this->assertSame(SpellDamageMeasurementOutcome::Measured, $measurement->outcome);
        $this->assertSame(96982.5, $measurement->multiplier);
        $this->assertSame([
            ['coefficient' => 12.0, 'shown' => 116379.0],
            ['coefficient' => 4.25, 'shown' => 41218.0],
        ], $measurement->amounts);
    }

    #[Test]
    #[DataProvider('wowheadWritesDifferentlyProvider')]
    public function measure_givenWowheadWritesTheSameTextDifferently_returnsMultiplier(string $tooltip): void
    {
        // Arrange
        $values = [
            $this->damage(10, ''),
            new SpellDescriptionValue(SpellDescriptionValueKind::Period, '0.25'),
        ];

        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure('Creates Raging Squalls, inflicting %1$s Frost damage every %2$s sec for .', $values, $tooltip);

        // Assert
        $this->assertSame(96982.0, $measurement->multiplier);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function wowheadWritesDifferentlyProvider(): array
    {
        return [
            'period rounded to one decimal' => ['Creates Raging Squalls, inflicting 96982 Frost damage every 0.3 sec for 30 sec.'],
            'link ends before the plural'   => ['Creates  Raging Squall s, inflicting 96982 Frost damage every 0.25 sec for 30 sec.'],
        ];
    }

    #[Test]
    #[DataProvider('notMeasurableProvider')]
    public function measure_givenTooltipThatIsNotCertain_returnsNoMultiplier(string $tooltip, SpellDamageMeasurementOutcome $expectedOutcome): void
    {
        // Arrange
        $values = [
            $this->damage(10, ''),
            $this->damage(5, ''),
            new SpellDescriptionValue(SpellDescriptionValueKind::Duration, '8 sec'),
        ];

        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure('Inflicts %1$s Fire damage and %2$s Frost damage for %3$s.', $values, $tooltip);

        // Assert
        $this->assertSame($expectedOutcome, $measurement->outcome);
        $this->assertNull($measurement->multiplier);
    }

    /**
     * @return array<string, array{0: string, 1: SpellDamageMeasurementOutcome}>
     */
    public static function notMeasurableProvider(): array
    {
        return [
            'other words'                 => ['Inflicts 96,982 Fire damage, then 48,491 Frost damage for 8 sec.', SpellDamageMeasurementOutcome::Unmatched],
            'our words twice'             => ['Inflicts 96,982 Fire damage and 48,491 Frost damage for 8 sec. Inflicts 10 Fire damage and 5 Frost damage for 8 sec.', SpellDamageMeasurementOutcome::Unmatched],
            'other duration'              => ['Inflicts 96,982 Fire damage and 48,491 Frost damage for 6 sec.', SpellDamageMeasurementOutcome::Disagreed],
            'damage scaled differently'   => ['Inflicts 96,982 Fire damage and 96,982 Frost damage for 8 sec.', SpellDamageMeasurementOutcome::Disagreed],
            'coefficients without a unit' => ['Inflicts 10 Fire damage and 5 Frost damage for 8 sec.', SpellDamageMeasurementOutcome::NotScaled],
        ];
    }

    private function damage(float $coefficient, string $text): SpellDescriptionValue
    {
        return new SpellDescriptionValue(SpellDescriptionValueKind::Damage, $text, $coefficient);
    }
}
