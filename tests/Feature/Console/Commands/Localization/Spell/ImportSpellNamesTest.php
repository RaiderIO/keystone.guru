<?php

namespace Tests\Feature\Console\Commands\Localization\Spell;

use App\Models\Spell\Spell;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class ImportSpellNamesTest extends PublicTestCase
{
    private const int SPELL_IN_LANG_FILE     = 961440211;
    private const int SPELL_NOT_IN_LANG_FILE = 961440212;

    #[Test]
    public function handle_givenSpellNamedInLangFile_returnsSuccessAfterReplacingOnlyThatNameWithItsKey(): void
    {
        // Arrange
        $this->createSpell(self::SPELL_IN_LANG_FILE, 'Translated spell');
        $this->createSpell(self::SPELL_NOT_IN_LANG_FILE, 'Untranslated spell');

        try {
            app('translator')->setLoaded(['*' => ['spells' => ['en_US' => [self::SPELL_IN_LANG_FILE => 'Translated spell']]]]);

            // Act
            $this->artisan('localization:importspellnames')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(sprintf('spells.%d', self::SPELL_IN_LANG_FILE), Spell::query()->findOrFail(self::SPELL_IN_LANG_FILE)->name);
            $this->assertSame('Untranslated spell', Spell::query()->findOrFail(self::SPELL_NOT_IN_LANG_FILE)->name);
        } finally {
            Spell::query()->whereKey([self::SPELL_IN_LANG_FILE, self::SPELL_NOT_IN_LANG_FILE])->delete();
        }
    }

    #[Test]
    public function handle_givenEmptyLangFile_returnsErrorWithoutRenamingSpells(): void
    {
        // Arrange
        $this->createSpell(self::SPELL_IN_LANG_FILE, 'Translated spell');

        try {
            app('translator')->setLoaded(['*' => ['spells' => ['en_US' => []]]]);

            // Act
            $this->artisan('localization:importspellnames')
                ->expectsOutput('No Spell names found in en_US/spells.php')
                ->assertExitCode(1);

            // Assert
            $this->assertSame('Translated spell', Spell::query()->findOrFail(self::SPELL_IN_LANG_FILE)->name);
        } finally {
            Spell::query()->whereKey([self::SPELL_IN_LANG_FILE])->delete();
        }
    }

    private function createSpell(int $id, string $name): void
    {
        Spell::create([
            'id'              => $id,
            'game_version_id' => 1,
            'dispel_type'     => 'spelldispeltype.none',
            'icon_name'       => 'inv_misc_questionmark',
            'name'            => $name,
            'schools_mask'    => 1,
        ]);
    }
}
