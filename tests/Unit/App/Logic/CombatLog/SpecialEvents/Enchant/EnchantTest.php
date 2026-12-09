<?php

namespace Tests\Unit\App\Logic\CombatLog\SpecialEvents\Enchant;

use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use App\Logic\CombatLog\SpecialEvents\EnchantApplied;
use App\Logic\CombatLog\SpecialEvents\EnchantBase;
use App\Logic\CombatLog\SpecialEvents\EnchantRemoved;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('SpecialEvent')]
#[Group('Enchant')]
final class EnchantTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('parseEvent_givenEnchantEvent_returnsSpellAndItem_dataProvider')]
    public function parseEvent_givenEnchantEvent_returnsSpellAndItem(
        string $rawEvent,
        string $expectedClass,
        string $expectedSpellName,
        int    $expectedItemId,
        string $expectedItemName,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], CombatLogVersion::RETAIL_10_1_0);

        // Assert
        Assert::assertInstanceOf(EnchantBase::class, $parsedEvent);
        Assert::assertSame($expectedClass, $parsedEvent::class);
        Assert::assertSame($expectedSpellName, $parsedEvent->getSpellName());
        Assert::assertSame($expectedItemId, $parsedEvent->getItemId());
        Assert::assertSame($expectedItemName, $parsedEvent->getItemName());
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    public static function parseEvent_givenEnchantEvent_returnsSpellAndItem_dataProvider(): array
    {
        return [
            'Applied' => [
                'rawEvent'          => '5/9 23:17:05.088  ENCHANT_APPLIED,Player-3684-0DE448BF,"Bunten-Mal\'Ganis",0x511,0x8,Player-3684-0DE448BF,"Bunten-Mal\'Ganis",0x511,0x8,"Howling Rune",195505,"Caustic Coldsteel Slicer"',
                'expectedClass'     => EnchantApplied::class,
                'expectedSpellName' => 'Howling Rune',
                'expectedItemId'    => 195505,
                'expectedItemName'  => 'Caustic Coldsteel Slicer',
            ],
            'Removed' => [
                'rawEvent'          => '7/12 17:38:57.816  ENCHANT_REMOVED,0000000000000000,nil,0x80000000,0x80000000,Player-3674-0B1B4578,"Granticles-TwistingNether",0x511,0x0,"Hissing Rune",190506,"Primal Molten Spellblade"',
                'expectedClass'     => EnchantRemoved::class,
                'expectedSpellName' => 'Hissing Rune',
                'expectedItemId'    => 190506,
                'expectedItemName'  => 'Primal Molten Spellblade',
            ],
        ];
    }
}
