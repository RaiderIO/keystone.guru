<?php

namespace Tests\Unit\App\Logic\CombatLog\CombatEvents\Suffixes\DurabilityDamage;

use App\Logic\CombatLog\CombatEvents\AdvancedCombatLogEvent;
use App\Logic\CombatLog\CombatEvents\CombatLogEvent;
use App\Logic\CombatLog\CombatEvents\Prefixes\Spell;
use App\Logic\CombatLog\CombatEvents\Suffixes\DurabilityDamage;
use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('Suffix')]
#[Group('DurabilityDamage')]
final class DurabilityDamageTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('parseEvent_givenSpellDurabilityDamageEvent_returnsDamagedItem_dataProvider')]
    public function parseEvent_givenSpellDurabilityDamageEvent_returnsDamagedItem(
        int    $combatLogVersion,
        string $rawEvent,
        string $expectedEventClass,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

        // Assert
        Assert::assertInstanceOf(CombatLogEvent::class, $parsedEvent);
        Assert::assertSame($expectedEventClass, $parsedEvent::class);
        Assert::assertSame('Ragnaros', $parsedEvent->getGenericData()->getSourceName());
        Assert::assertSame('Player-5827-02611E00', $parsedEvent->getGenericData()->getDestGuid()?->getGuid());

        $prefix = $parsedEvent->getPrefix();
        Assert::assertInstanceOf(Spell::class, $prefix);
        Assert::assertSame(21388, $prefix->getSpellId());
        Assert::assertSame('Melt Weapon', $prefix->getSpellName());

        $suffix = $parsedEvent->getSuffix();
        Assert::assertSame(DurabilityDamage::class, $suffix::class);
        Assert::assertInstanceOf(DurabilityDamage::class, $suffix);
        Assert::assertSame(227833, $suffix->getItemId());
        Assert::assertSame('Glaive of Obsidian Fury', $suffix->getItemName());
    }

    /**
     * @return array<string, array<string, int|string>>
     */
    public static function parseEvent_givenSpellDurabilityDamageEvent_returnsDamagedItem_dataProvider(): array
    {
        return [
            'SoD, advanced logging off' => [
                'combatLogVersion'   => CombatLogVersion::CLASSIC_SOD_1_15_5,
                'rawEvent'           => '8/6 19:41:38.542  SPELL_DURABILITY_DAMAGE,Creature-0-5208-409-13456-228438-000032600F,"Ragnaros",0x10a48,0x0,Player-5827-02611E00,"Thickd-LivingFlame",0x514,0x0,21388,"Melt Weapon",0x4,227833,"Glaive of Obsidian Fury"',
                'expectedEventClass' => CombatLogEvent::class,
            ],
            'SoD, advanced logging on' => [
                'combatLogVersion'   => CombatLogVersion::CLASSIC_SOD_1_15_5,
                'rawEvent'           => '8/6 19:41:38.542  SPELL_DURABILITY_DAMAGE,Creature-0-5208-409-13456-228438-000032600F,"Ragnaros",0x10a48,0x0,Player-5827-02611E00,"Thickd-LivingFlame",0x514,0x0,21388,"Melt Weapon",0x4,Creature-0-5208-409-13456-228438-000032600F,0000000000000000,3812400,4396500,0,4691,0,0,0,0,10000,10000,0,844.93,-1034.67,232,5.1913,63,227833,"Glaive of Obsidian Fury"',
                'expectedEventClass' => AdvancedCombatLogEvent::class,
            ],
        ];
    }
}
