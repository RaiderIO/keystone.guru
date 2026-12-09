<?php

namespace Tests\Unit\App\Logic\CombatLog\CombatEvents\Suffixes\Leech;

use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatEvents\Prefixes\SpellPeriodic;
use App\Logic\CombatLog\CombatEvents\Suffixes\Leech;
use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('Suffix')]
#[Group('Leech')]
final class LeechTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('parseEvent_givenSpellPeriodicLeechEvent_returnsAmountPowerTypeAndExtraAmount_dataProvider')]
    public function parseEvent_givenSpellPeriodicLeechEvent_returnsAmountPowerTypeAndExtraAmount(
        int    $combatLogVersion,
        string $rawEvent,
        int    $expectedSpellId,
        int    $expectedAmount,
        int    $expectedPowerType,
        int    $expectedExtraAmount,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

        // Assert
        Assert::assertInstanceOf(AdvancedCombatLogEvent::class, $parsedEvent);

        $prefix = $parsedEvent->getPrefix();
        Assert::assertInstanceOf(SpellPeriodic::class, $prefix);
        Assert::assertSame($expectedSpellId, $prefix->getSpellId());

        $suffix = $parsedEvent->getSuffix();
        Assert::assertSame(Leech::class, $suffix::class);
        Assert::assertInstanceOf(Leech::class, $suffix);
        Assert::assertSame($expectedAmount, $suffix->getAmount());
        Assert::assertSame($expectedPowerType, $suffix->getPowerType());
        Assert::assertSame($expectedExtraAmount, $suffix->getExtraAmount());
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    public static function parseEvent_givenSpellPeriodicLeechEvent_returnsAmountPowerTypeAndExtraAmount_dataProvider(): array
    {
        return [
            'SoD 1.15.5' => [
                'combatLogVersion'    => CombatLogVersion::CLASSIC_SOD_1_15_5,
                'rawEvent'            => '12/9/2024 19:10:41.2210  SPELL_PERIODIC_LEECH,Player-5827-02477156,"Shineqt-LivingFlame-EU",0x514,0x0,Creature-0-5208-531-679-15262-0001573C0B,"Obsidian Eradicator",0x10a48,0x0,3034,"Viper Sting",0x8,Creature-0-5208-531-679-15262-0001573C0B,0000000000000000,412300,459200,0,1250,0,0,0,0,24120,31500,0,-8540.21,2049.67,531,1.3086,63,254,0,127',
                'expectedSpellId'     => 3034,
                'expectedAmount'      => 254,
                'expectedPowerType'   => 0,
                'expectedExtraAmount' => 127,
            ],
            'Retail 11.0.5' => [
                'combatLogVersion'    => CombatLogVersion::RETAIL_11_0_5,
                'rawEvent'            => '11/9/2024 23:14:02.1231  SPELL_PERIODIC_LEECH,Creature-0-4251-2662-13168-214761-00002FDE4F,"Nightfall Ritualist",0xa48,0x1,Player-1084-0B0A5965,"Wolflocks-TarrenMill-EU",0x512,0x0,431309,"Ensnaring Shadows",0x20,Player-1084-0B0A5965,0000000000000000,6841220,7826760,24210,83049,18722,1180,0,0,0,184200,250000,0,1433.26,-245.27,2359,5.4636,615,12500,0,1875',
                'expectedSpellId'     => 431309,
                'expectedAmount'      => 12500,
                'expectedPowerType'   => 0,
                'expectedExtraAmount' => 1875,
            ],
        ];
    }
}
