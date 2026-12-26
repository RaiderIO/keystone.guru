<?php

namespace Tests\Feature\Console\Commands\Wowhead;

use App\Models\Spell\Spell;
use App\Service\Spell\Description\Dtos\SpellDescriptionValueKind;
use App\Service\Wowhead\WowheadServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Wowhead')]
#[Group(Tier::FULL)]
final class CalibrateSpellDamageTest extends PublicTestCase
{
    private const int SPELL_TO_CALIBRATE = 961440301;
    private const int OTHER_SPELL        = 961440302;

    #[Test]
    public function handle_givenSpellIdWithReadableTooltip_returnsSuccessAfterStoringOnlyThatSpellsMultiplier(): void
    {
        // Arrange
        $this->createSpell(self::SPELL_TO_CALIBRATE);
        $this->createSpell(self::OTHER_SPELL);

        try {
            $wowheadService = $this->createMockPublic(WowheadServiceInterface::class);
            $wowheadService->expects($this->once())
                ->method('getSpellTooltipText')
                ->with(self::SPELL_TO_CALIBRATE)
                ->willReturn('Searing Bolt 40 yd range Instant Deals 9,000 Fire damage to the target.');
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:calibratespelldamage', ['--spellId' => [self::SPELL_TO_CALIBRATE]])
                ->expectsOutput('1 measured for the first time, 0 out of date and corrected, 0 unchanged, 0 not measurable and left as they were.')
                ->expectsOutput('Run wagotools:importspelldescriptions to put the new numbers in the descriptions, then mapping:save to export both.')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(30000.0, Spell::query()->findOrFail(self::SPELL_TO_CALIBRATE)->damage_multiplier);
            $this->assertNull(Spell::query()->findOrFail(self::OTHER_SPELL)->damage_multiplier);
        } finally {
            Spell::query()->whereKey([self::SPELL_TO_CALIBRATE, self::OTHER_SPELL])->delete();
        }
    }

    #[Test]
    public function handle_givenSpellIdWithoutTooltip_returnsSuccessWithoutStoringMultiplier(): void
    {
        // Arrange
        $this->createSpell(self::SPELL_TO_CALIBRATE);

        try {
            $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
            $wowheadService->method('getSpellTooltipText')->willReturn(null);
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:calibratespelldamage', ['--spellId' => [self::SPELL_TO_CALIBRATE]])
                ->expectsOutput('0 measured for the first time, 0 out of date and corrected, 0 unchanged, 1 not measurable and left as they were.')
                ->expectsOutput(sprintf('Not measurable: %d', self::SPELL_TO_CALIBRATE))
                ->doesntExpectOutput('Run wagotools:importspelldescriptions to put the new numbers in the descriptions, then mapping:save to export both.')
                ->assertExitCode(0);

            // Assert
            $this->assertNull(Spell::query()->findOrFail(self::SPELL_TO_CALIBRATE)->damage_multiplier);
        } finally {
            Spell::query()->whereKey([self::SPELL_TO_CALIBRATE])->delete();
        }
    }

    #[Test]
    public function handle_givenAbsorbThatScalesDifferentlyFromTheDamage_returnsSuccessAfterStoringBothMultipliers(): void
    {
        // Arrange
        $this->createSpell(self::SPELL_TO_CALIBRATE);
        Spell::query()->findOrFail(self::SPELL_TO_CALIBRATE)->update([
            'description_format' => 'Absorbs %1$s damage and inflicts %2$s Nature damage.',
            'description_values' => [
                ['kind' => SpellDescriptionValueKind::Healing->value, 'text' => '', 'coefficient' => 100],
                ['kind' => SpellDescriptionValueKind::Damage->value, 'text' => '', 'coefficient' => 0.5],
            ],
        ]);

        try {
            $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
            $wowheadService->method('getSpellTooltipText')->willReturn('Absorbs 500090 damage and inflicts 4849 Nature damage.');
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:calibratespelldamage', ['--spellId' => [self::SPELL_TO_CALIBRATE]])->assertExitCode(0);

            // Assert
            $spell = Spell::query()->findOrFail(self::SPELL_TO_CALIBRATE);
            $this->assertSame(96980.0, $spell->damage_multiplier);
            $this->assertSame(50009.0, $spell->healing_multiplier);
        } finally {
            Spell::query()->whereKey([self::SPELL_TO_CALIBRATE])->delete();
        }
    }

    private function createSpell(int $id): void
    {
        Spell::create([
            'id'                 => $id,
            'game_version_id'    => 1,
            'dispel_type'        => 'spelldispeltype.none',
            'icon_name'          => 'inv_misc_questionmark',
            'name'               => sprintf('Calibrate spell damage test %d', $id),
            'schools_mask'       => 4,
            'description_format' => 'Deals %1$s Fire damage to the target.',
            'description_values' => [
                ['kind' => SpellDescriptionValueKind::Damage->value, 'text' => '300', 'coefficient' => 3.0],
            ],
        ]);
    }
}
