<?php

namespace Tests\Unit\App\Logic\CombatLog\CombatEvents\Suffixes\Drain;

use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatEvents\Prefixes\Spell;
use App\Logic\CombatLog\CombatEvents\Suffixes\Drain;
use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use Error;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('Suffix')]
#[Group('Drain')]
final class DrainTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('parseEvent_givenSpellDrainEvent_returnsAmountPowerTypeExtraAmountAndMaxPower_dataProvider')]
    public function parseEvent_givenSpellDrainEvent_returnsAmountPowerTypeExtraAmountAndMaxPower(
        int    $combatLogVersion,
        string $rawEvent,
        int    $expectedSpellId,
        int    $expectedAmount,
        int    $expectedPowerType,
        int    $expectedExtraAmount,
        ?int   $expectedMaxPower,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

        // Assert
        Assert::assertInstanceOf(AdvancedCombatLogEvent::class, $parsedEvent);

        $prefix = $parsedEvent->getPrefix();
        Assert::assertInstanceOf(Spell::class, $prefix);
        Assert::assertSame($expectedSpellId, $prefix->getSpellId());

        $suffix = $parsedEvent->getSuffix();
        Assert::assertSame(Drain::class, $suffix::class);
        Assert::assertInstanceOf(Drain::class, $suffix);
        Assert::assertSame($expectedAmount, self::readOrNull(static fn() => $suffix->getAmount()));
        Assert::assertSame($expectedPowerType, self::readOrNull(static fn() => $suffix->getPowerType()));
        Assert::assertSame($expectedExtraAmount, self::readOrNull(static fn() => $suffix->getExtraAmount()));
        Assert::assertSame($expectedMaxPower, self::readOrNull(static fn() => $suffix->getMaxPower()));
    }

    /**
     * @return array<string, array<string, int|string|null>>
     */
    public static function parseEvent_givenSpellDrainEvent_returnsAmountPowerTypeExtraAmountAndMaxPower_dataProvider(): array
    {
        return [
            'SoD 1.15.5, periodic with maxPower' => [
                'combatLogVersion'    => CombatLogVersion::CLASSIC_SOD_1_15_5,
                'rawEvent'            => '12/9/2024 19:11:03.4410  SPELL_PERIODIC_DRAIN,Player-5827-02477156,"Shineqt-LivingFlame-EU",0x514,0x0,Creature-0-5208-531-679-15262-0001573C0B,"Obsidian Eradicator",0x10a48,0x0,5138,"Drain Mana",0x20,Creature-0-5208-531-679-15262-0001573C0B,0000000000000000,412300,459200,0,1250,0,0,0,0,24120,31500,0,-8540.21,2049.67,531,1.3086,63,412,0,206,31500',
                'expectedSpellId'     => 5138,
                'expectedAmount'      => 412,
                'expectedPowerType'   => 0,
                'expectedExtraAmount' => 206,
                'expectedMaxPower'    => 31500,
            ],
            'SoD 1.15.5, periodic without maxPower' => [
                'combatLogVersion'    => CombatLogVersion::CLASSIC_SOD_1_15_5,
                'rawEvent'            => '12/9/2024 19:11:03.4410  SPELL_PERIODIC_DRAIN,Player-5827-02477156,"Shineqt-LivingFlame-EU",0x514,0x0,Creature-0-5208-531-679-15262-0001573C0B,"Obsidian Eradicator",0x10a48,0x0,5138,"Drain Mana",0x20,Creature-0-5208-531-679-15262-0001573C0B,0000000000000000,412300,459200,0,1250,0,0,0,0,24120,31500,0,-8540.21,2049.67,531,1.3086,63,412,0,206',
                'expectedSpellId'     => 5138,
                'expectedAmount'      => 412,
                'expectedPowerType'   => 0,
                'expectedExtraAmount' => 206,
                'expectedMaxPower'    => null,
            ],
            'Retail 11.0.5' => [
                'combatLogVersion'    => CombatLogVersion::RETAIL_11_0_5,
                'rawEvent'            => '11/9/2024 23:14:05.2210  SPELL_DRAIN,Creature-0-4251-2662-13168-214761-00002FDE4F,"Nightfall Ritualist",0xa48,0x1,Player-1084-0B0A5965,"Wolflocks-TarrenMill-EU",0x512,0x0,431309,"Ensnaring Shadows",0x20,Player-1084-0B0A5965,0000000000000000,6841220,7826760,24210,83049,18722,1180,0,0,0,184200,250000,0,1433.26,-245.27,2359,5.4636,615,15800,0,7900,250000',
                'expectedSpellId'     => 431309,
                'expectedAmount'      => 15800,
                'expectedPowerType'   => 0,
                'expectedExtraAmount' => 7900,
                'expectedMaxPower'    => 250000,
            ],
        ];
    }

    /**
     * Reading a typed property the parser never set throws an Error; read it as null instead so the
     * assertion on that field fails rather than the test erroring.
     */
    private static function readOrNull(callable $getter): mixed
    {
        try {
            return $getter();
        } catch (Error) {
            return null;
        }
    }
}
