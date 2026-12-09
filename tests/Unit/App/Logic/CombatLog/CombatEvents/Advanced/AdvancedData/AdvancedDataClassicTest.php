<?php

namespace Tests\Unit\App\Logic\CombatLog\CombatEvents\Advanced\AdvancedData;

use App\Logic\CombatLog\CombatEvents\Advanced\Versions\V9\AdvancedDataV9;
use App\Logic\CombatLog\CombatEvents\Advanced\Versions\V9SoD\AdvancedDataV9SoD;
use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('AdvancedData')]
final class AdvancedDataClassicTest extends PublicTestCase
{
    /**
     * @param array<int, int> $expectedPowerType
     * @param array<int, int> $expectedCurrentPower
     * @param array<int, int> $expectedMaxPower
     * @param array<int, int> $expectedPowerCost
     */
    #[Test]
    #[DataProvider('parseEvent_givenClassicAdvancedEvent_returnsAdvancedDataV9_dataProvider')]
    public function parseEvent_givenClassicAdvancedEvent_returnsAdvancedDataV9(
        string  $rawEvent,
        string  $expectedInfoGuid,
        ?string $expectedOwnerGuid,
        int     $expectedCurrentHP,
        int     $expectedMaxHP,
        int     $expectedPower,
        int     $expectedArmor,
        int     $expectedAbsorb,
        array   $expectedPowerType,
        array   $expectedCurrentPower,
        array   $expectedMaxPower,
        array   $expectedPowerCost,
        float   $expectedPositionX,
        float   $expectedPositionY,
        int     $expectedUiMapId,
        float   $expectedFacing,
        int     $expectedLevel,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], CombatLogVersion::CLASSIC);

        // Assert
        Assert::assertInstanceOf(AdvancedCombatLogEvent::class, $parsedEvent);
        $advancedData = $parsedEvent->getAdvancedData();
        Assert::assertInstanceOf(AdvancedDataV9::class, $advancedData);
        Assert::assertSame($expectedInfoGuid, $advancedData->getInfoGuid()?->getGuid());
        Assert::assertSame($expectedOwnerGuid, $advancedData->getOwnerGuid()?->getGuid());
        Assert::assertSame($expectedCurrentHP, $advancedData->getCurrentHP());
        Assert::assertSame($expectedMaxHP, $advancedData->getMaxHP());
        Assert::assertSame($expectedPower, $advancedData->getAttackPower());
        Assert::assertSame($expectedPower, $advancedData->getSpellPower());
        Assert::assertSame($expectedArmor, $advancedData->getArmor());
        Assert::assertSame($expectedAbsorb, $advancedData->getAbsorb());
        Assert::assertSame($expectedPowerType, $advancedData->getPowerType());
        Assert::assertSame($expectedCurrentPower, $advancedData->getCurrentPower());
        Assert::assertSame($expectedMaxPower, $advancedData->getMaxPower());
        Assert::assertSame($expectedPowerCost, $advancedData->getPowerCost());
        Assert::assertEqualsWithDelta($expectedPositionX, $advancedData->getPositionX(), 0.001);
        Assert::assertEqualsWithDelta($expectedPositionY, $advancedData->getPositionY(), 0.001);
        Assert::assertSame($expectedUiMapId, $advancedData->getUiMapId());
        Assert::assertEqualsWithDelta($expectedFacing, $advancedData->getFacing(), 0.0001);
        Assert::assertSame($expectedLevel, $advancedData->getLevel());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function parseEvent_givenClassicAdvancedEvent_returnsAdvancedDataV9_dataProvider(): array
    {
        return [
            'Player, no owner' => [
                'rawEvent'             => '5/27 21:14:03.521  SPELL_CAST_SUCCESS,Player-4904-00BE51D0,"Laronia-ClassicPTRRealm1",0x511,0x0,0000000000000000,nil,0x80000000,0x80000000,768,"Cat Form",0x1,Player-4904-00BE51D0,0000000000000000,59,100,4996,104,4644,0,6032,7311,1223,-339.18,94.39,220,3.3890,200',
                'expectedInfoGuid'     => 'Player-4904-00BE51D0',
                'expectedOwnerGuid'    => null,
                'expectedCurrentHP'    => 59,
                'expectedMaxHP'        => 100,
                'expectedPower'        => 4996,
                'expectedArmor'        => 104,
                'expectedAbsorb'       => 4644,
                'expectedPowerType'    => [0],
                'expectedCurrentPower' => [6032],
                'expectedMaxPower'     => [7311],
                'expectedPowerCost'    => [1223],
                'expectedPositionX'    => -94.39,
                'expectedPositionY'    => -339.18,
                'expectedUiMapId'      => 220,
                'expectedFacing'       => 3.3890,
                'expectedLevel'        => 200,
            ],
            'Pet with an owner' => [
                'rawEvent'             => '5/27 21:16:48.104  SPELL_CAST_SUCCESS,Pet-0-4904-0-14-1863-0102C3D4E5,"Grezzik",0x1114,0x0,Creature-0-4904-0-14-3111-00006F2A11,"Razormane Quilboar",0x10a48,0x0,7814,"Lash of Pain",0x20,Pet-0-4904-0-14-1863-0102C3D4E5,Player-4904-00BE51D0,3485,4120,412,1876,215,0,2915,3340,190,-8540.21,2049.67,1428,4.7123,60',
                'expectedInfoGuid'     => 'Pet-0-4904-0-14-1863-0102C3D4E5',
                'expectedOwnerGuid'    => 'Player-4904-00BE51D0',
                'expectedCurrentHP'    => 3485,
                'expectedMaxHP'        => 4120,
                'expectedPower'        => 412,
                'expectedArmor'        => 1876,
                'expectedAbsorb'       => 215,
                'expectedPowerType'    => [0],
                'expectedCurrentPower' => [2915],
                'expectedMaxPower'     => [3340],
                'expectedPowerCost'    => [190],
                'expectedPositionX'    => -2049.67,
                'expectedPositionY'    => -8540.21,
                'expectedUiMapId'      => 1428,
                'expectedFacing'       => 4.7123,
                'expectedLevel'        => 60,
            ],
        ];
    }

    /**
     * @param array<int, int> $expectedPowerType
     * @param array<int, int> $expectedCurrentPower
     * @param array<int, int> $expectedMaxPower
     * @param array<int, int> $expectedPowerCost
     */
    #[Test]
    #[DataProvider('parseEvent_givenSeasonOfDiscoveryAdvancedEvent_returnsAdvancedDataV9SoD_dataProvider')]
    public function parseEvent_givenSeasonOfDiscoveryAdvancedEvent_returnsAdvancedDataV9SoD(
        int     $combatLogVersion,
        string  $rawEvent,
        string  $expectedInfoGuid,
        ?string $expectedOwnerGuid,
        int     $expectedCurrentHP,
        int     $expectedMaxHP,
        int     $expectedPower,
        int     $expectedArmor,
        int     $expectedUnknown1,
        int     $expectedUnknown2,
        int     $expectedAbsorb,
        array   $expectedPowerType,
        array   $expectedCurrentPower,
        array   $expectedMaxPower,
        array   $expectedPowerCost,
        float   $expectedPositionX,
        float   $expectedPositionY,
        int     $expectedUiMapId,
        float   $expectedFacing,
        int     $expectedLevel,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

        // Assert
        Assert::assertInstanceOf(AdvancedCombatLogEvent::class, $parsedEvent);
        $advancedData = $parsedEvent->getAdvancedData();
        Assert::assertInstanceOf(AdvancedDataV9SoD::class, $advancedData);
        Assert::assertSame($expectedInfoGuid, $advancedData->getInfoGuid()?->getGuid());
        Assert::assertSame($expectedOwnerGuid, $advancedData->getOwnerGuid()?->getGuid());
        Assert::assertSame($expectedCurrentHP, $advancedData->getCurrentHP());
        Assert::assertSame($expectedMaxHP, $advancedData->getMaxHP());
        Assert::assertSame($expectedPower, $advancedData->getAttackPower());
        Assert::assertSame($expectedPower, $advancedData->getSpellPower());
        Assert::assertSame($expectedArmor, $advancedData->getArmor());
        Assert::assertSame($expectedUnknown1, $advancedData->getUnknown1());
        Assert::assertSame($expectedUnknown2, $advancedData->getUnknown2());
        Assert::assertSame($expectedAbsorb, $advancedData->getAbsorb());
        Assert::assertSame($expectedPowerType, $advancedData->getPowerType());
        Assert::assertSame($expectedCurrentPower, $advancedData->getCurrentPower());
        Assert::assertSame($expectedMaxPower, $advancedData->getMaxPower());
        Assert::assertSame($expectedPowerCost, $advancedData->getPowerCost());
        Assert::assertEqualsWithDelta($expectedPositionX, $advancedData->getPositionX(), 0.001);
        Assert::assertEqualsWithDelta($expectedPositionY, $advancedData->getPositionY(), 0.001);
        Assert::assertSame($expectedUiMapId, $advancedData->getUiMapId());
        Assert::assertEqualsWithDelta($expectedFacing, $advancedData->getFacing(), 0.0001);
        Assert::assertSame($expectedLevel, $advancedData->getLevel());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function parseEvent_givenSeasonOfDiscoveryAdvancedEvent_returnsAdvancedDataV9SoD_dataProvider(): array
    {
        $playerLine = '12/9/2024 18:51:23.3640  SPELL_CAST_SUCCESS,Player-5827-01FF533F,"Nikp-LivingFlame-EU",0x511,0x0,0000000000000000,nil,0x80000000,0x80000000,425600,"Horn of Lordaeron",0x1,Player-5827-01FF533F,0000000000000000,100,100,0,0,0,0,0,-1,0,0,0,-8213.53,2012.04,0,1.3086,72';
        $petLine    = '12/9/2024 19:02:11.8770  SPELL_CAST_SUCCESS,Pet-0-5208-531-679-1863-0102C3D4E5,"Grezzik",0x1114,0x0,Creature-0-5208-531-679-15262-0001573C0B,"Obsidian Eradicator",0x10a48,0x0,7814,"Lash of Pain",0x20,Pet-0-5208-531-679-1863-0102C3D4E5,Player-5827-02477156,3485,4120,412,1876,37,58,215,0,2915,3340,190,-8540.21,2049.67,1428,4.7123,60';

        $playerExpectations = [
            'expectedInfoGuid'     => 'Player-5827-01FF533F',
            'expectedOwnerGuid'    => null,
            'expectedCurrentHP'    => 100,
            'expectedMaxHP'        => 100,
            'expectedPower'        => 0,
            'expectedArmor'        => 0,
            'expectedUnknown1'     => 0,
            'expectedUnknown2'     => 0,
            'expectedAbsorb'       => 0,
            'expectedPowerType'    => [-1],
            'expectedCurrentPower' => [0],
            'expectedMaxPower'     => [0],
            'expectedPowerCost'    => [0],
            'expectedPositionX'    => -2012.04,
            'expectedPositionY'    => -8213.53,
            'expectedUiMapId'      => 0,
            'expectedFacing'       => 1.3086,
            'expectedLevel'        => 72,
        ];

        $petExpectations = [
            'expectedInfoGuid'     => 'Pet-0-5208-531-679-1863-0102C3D4E5',
            'expectedOwnerGuid'    => 'Player-5827-02477156',
            'expectedCurrentHP'    => 3485,
            'expectedMaxHP'        => 4120,
            'expectedPower'        => 412,
            'expectedArmor'        => 1876,
            'expectedUnknown1'     => 37,
            'expectedUnknown2'     => 58,
            'expectedAbsorb'       => 215,
            'expectedPowerType'    => [0],
            'expectedCurrentPower' => [2915],
            'expectedMaxPower'     => [3340],
            'expectedPowerCost'    => [190],
            'expectedPositionX'    => -2049.67,
            'expectedPositionY'    => -8540.21,
            'expectedUiMapId'      => 1428,
            'expectedFacing'       => 4.7123,
            'expectedLevel'        => 60,
        ];

        return [
            'SoD 1.15.5 player'  => ['combatLogVersion' => CombatLogVersion::CLASSIC_SOD_1_15_5, 'rawEvent' => $playerLine, ...$playerExpectations],
            'SoD 1.15.5 pet'     => ['combatLogVersion' => CombatLogVersion::CLASSIC_SOD_1_15_5, 'rawEvent' => $petLine, ...$petExpectations],
            'SoD 1.15.7 pet'     => ['combatLogVersion' => CombatLogVersion::CLASSIC_SOD_1_15_7, 'rawEvent' => $petLine, ...$petExpectations],
            'TBC 2.5.5 pet'      => ['combatLogVersion' => CombatLogVersion::CLASSIC_TBC_2_5_5, 'rawEvent' => $petLine, ...$petExpectations],
        ];
    }
}
