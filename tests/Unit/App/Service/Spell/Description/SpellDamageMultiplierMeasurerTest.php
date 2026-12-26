<?php

namespace Tests\Unit\App\Service\Spell\Description;

use App\Service\Spell\Description\Dtos\SpellDamageMeasurement;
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
            self::damage(12, '10,545'),
            self::damage(4.25, '3,735'),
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
            ['coefficient' => 12.0, 'shown' => 116379.0, 'isHealing' => false],
            ['coefficient' => 4.25, 'shown' => 41218.0, 'isHealing' => false],
        ], $measurement->amounts);
    }

    #[Test]
    #[DataProvider('wowheadWritesDifferentlyProvider')]
    public function measure_givenWowheadWritesTheSameTextDifferently_returnsMultiplier(string $tooltip): void
    {
        // Arrange
        $values = [
            self::damage(10, ''),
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
            self::damage(10, ''),
            self::damage(5, ''),
            new SpellDescriptionValue(SpellDescriptionValueKind::Duration, '8 sec'),
        ];

        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure('Inflicts %1$s Fire damage and %2$s Frost damage for %3$s.', $values, $tooltip);

        // Assert
        $this->assertSame($expectedOutcome, $measurement->outcome);
        $this->assertNull($measurement->multiplier);
    }

    /**
     * Spiny Shield (1238581).
     */
    #[Test]
    public function measure_givenAbsorbThatScalesDifferentlyFromTheDamage_returnsAMultiplierForEach(): void
    {
        // Arrange
        $values  = [self::healing(100), self::damage(0.5, '')];
        $tooltip = "Spiny Shield   Instant       The caster's prickly exoskeleton absorbs 500090 damage and inflicts 4849 Nature damage back on attackers.  (2s cooldown)";

        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure("The caster's prickly exoskeleton absorbs %1\$s damage and inflicts %2\$s Nature damage back on attackers.", $values, $tooltip);

        // Assert
        $this->assertSame(SpellDamageMeasurementOutcome::Measured, $measurement->outcome);
        $this->assertSame(96980.0, $measurement->multiplier);
        $this->assertSame(50009.0, $measurement->healingMultiplier);
    }

    #[Test]
    public function measure_givenHealingThatScalesLikeTheDamage_returnsOneMultiplier(): void
    {
        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure('Inflicts %1$s Fire damage and heals for %2$s.', [self::damage(10, ''), self::healing(5)], 'Inflicts 96,982 Fire damage and heals for 48,491.');

        // Assert
        $this->assertSame(96982.0, $measurement->multiplier);
        $this->assertNull($measurement->healingMultiplier);
    }

    /**
     * @param array<int, SpellDescriptionValue> $values
     */
    #[Test]
    #[DataProvider('uncertainHealingProvider')]
    public function measure_givenHealingThatIsNotCertain_returnsNoMultiplier(array $values, string $tooltip): void
    {
        // Act
        $measurement = new SpellDamageMultiplierMeasurer()->measure('Inflicts %1$s Fire damage, heals for %2$s and absorbs %3$s damage.', $values, $tooltip);

        // Assert
        $this->assertSame(SpellDamageMeasurementOutcome::Disagreed, $measurement->outcome);
        $this->assertNull($measurement->multiplier);
        $this->assertNull($measurement->healingMultiplier);
    }

    /**
     * @return array<string, array{0: array<int, SpellDescriptionValue>, 1: string}>
     */
    public static function uncertainHealingProvider(): array
    {
        $values = [self::damage(10, ''), self::healing(10), self::healing(20)];

        return [
            'two amounts of healing disagree' => [$values, 'Inflicts 96,982 Fire damage, heals for 50,009 and absorbs 50,009 damage.'],
            'healing is a bare coefficient'   => [$values, 'Inflicts 96,982 Fire damage, heals for 10 and absorbs 20 damage.'],
        ];
    }

    #[Test]
    #[DataProvider('storedMultipliersProvider')]
    public function givesShownAmounts_givenDamageAndAbsorb_returnsWhetherBothMultipliersAreRight(float $multiplier, ?float $healingMultiplier, bool $expected): void
    {
        // Arrange
        $measurement = new SpellDamageMeasurement(SpellDamageMeasurementOutcome::Measured, 96980.0, [
            ['coefficient' => 100.0, 'shown' => 500090.0, 'isHealing' => true],
            ['coefficient' => 0.5, 'shown' => 4849.0, 'isHealing' => false],
        ], 50009.0);

        // Act
        $result = new SpellDamageMultiplierMeasurer()->givesShownAmounts($measurement, $multiplier, $healingMultiplier);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{0: float, 1: float|null, 2: bool}>
     */
    public static function storedMultipliersProvider(): array
    {
        return [
            'both right'          => [96980.0, 50009.0, true],
            'healing out of date' => [96980.0, 26218.0, false],
            'damage out of date'  => [50845.0, 50009.0, false],
            'no healing yet'      => [96980.0, null, false],
        ];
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

    private static function healing(float $coefficient): SpellDescriptionValue
    {
        return new SpellDescriptionValue(SpellDescriptionValueKind::Healing, '', $coefficient);
    }

    private static function damage(float $coefficient, string $text): SpellDescriptionValue
    {
        return new SpellDescriptionValue(SpellDescriptionValueKind::Damage, $text, $coefficient);
    }
}
