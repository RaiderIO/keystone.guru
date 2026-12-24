<?php

namespace Tests\Feature\Console\Commands\Localization\Spell;

use App\Models\Spell\Spell;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class ExportSpellNamesTest extends PublicTestCase
{
    private const int SPELL_WITH_PLAIN_NAME     = 961440201;
    private const int SPELL_WITH_TRANSLATED_KEY = 961440202;
    private const int SPELL_ONLY_IN_LANG_FILE   = 961440203;

    #[Test]
    public function handle_givenSpellsWithPlainAndTranslatedNames_returnsSuccessAfterExportingOnlyPlainNames(): void
    {
        // Arrange
        $langPath = sprintf('%s/export-spell-names-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/en_US', $langPath));

        $this->createSpell(self::SPELL_WITH_PLAIN_NAME, 'Plain spell name');
        $this->createSpell(self::SPELL_WITH_TRANSLATED_KEY, sprintf('spells.%d', self::SPELL_WITH_TRANSLATED_KEY));

        try {
            app('translator')->setLoaded(['*' => ['spells' => ['en_US' => [self::SPELL_ONLY_IN_LANG_FILE => 'Already exported']]]]);
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:exportspellnames')
                ->expectsOutput('Translations exported successfully to en_US/spells.php')
                ->assertExitCode(0);

            // Assert
            $exported = include sprintf('%s/en_US/spells.php', $langPath);
            $this->assertSame('Plain spell name', $exported[self::SPELL_WITH_PLAIN_NAME] ?? null);
            $this->assertSame('Already exported', $exported[self::SPELL_ONLY_IN_LANG_FILE] ?? null);
            $this->assertArrayNotHasKey(self::SPELL_WITH_TRANSLATED_KEY, $exported);
        } finally {
            Spell::query()->whereKey([self::SPELL_WITH_PLAIN_NAME, self::SPELL_WITH_TRANSLATED_KEY])->delete();
            File::deleteDirectory($langPath);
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
