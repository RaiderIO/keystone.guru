<?php

namespace Tests\Feature\Console\Commands\Localization\Spell;

use App\Models\GameVersion\GameVersion;
use App\Service\Wowhead\WowheadTranslationServiceInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class SyncSpellNamesTest extends PublicTestCase
{
    private const int SPELL_FETCHED_AND_KNOWN = 961440221;
    private const int SPELL_KNOWN_ONLY        = 961440222;
    private const int SPELL_FETCHED_ONLY      = 961440223;
    private const int SPELL_AI_ONLY           = 961440224;

    #[Test]
    public function handle_givenFetchedNames_returnsLocaleAndAiFilesWithOnlyKnownSpellsRenamed(): void
    {
        // Arrange
        $langPath = sprintf('%s/sync-spell-names-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/de_DE', $langPath));
        File::ensureDirectoryExists(sprintf('%s/de_DE_ai', $langPath));

        try {
            $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

            $translationService = $this->createMockPublic(WowheadTranslationServiceInterface::class);
            $translationService->expects($this->once())
                ->method('getSpellNames')
                ->with($this->callback(static fn(GameVersion $passed): bool => $passed->id === $gameVersion->id))
                ->willReturn(collect([
                    'de_DE' => collect([
                        self::SPELL_FETCHED_AND_KNOWN => 'Neuer Name',
                        self::SPELL_FETCHED_ONLY      => 'Unbekannter Zauber',
                    ]),
                ]));
            $this->app->instance(WowheadTranslationServiceInterface::class, $translationService);

            app('translator')->setLoaded(['*' => ['spells' => [
                'de_DE' => [
                    self::SPELL_KNOWN_ONLY        => 'Bleibt',
                    self::SPELL_FETCHED_AND_KNOWN => 'Alter Name',
                ],
                'de_DE_ai' => [],
            ]]]);
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:syncspellnames', ['gameVersion' => GameVersion::GAME_VERSION_RETAIL])
                ->expectsOutput('Translations exported successfully to de_DE/spells.php')
                ->expectsOutput('Translations exported successfully to de_DE_ai/spells.php')
                ->assertExitCode(0);

            // Assert
            $expected = [
                self::SPELL_FETCHED_AND_KNOWN => 'Neuer Name',
                self::SPELL_KNOWN_ONLY        => 'Bleibt',
            ];
            $this->assertSame($expected, include sprintf('%s/de_DE/spells.php', $langPath));
            $this->assertSame($expected, include sprintf('%s/de_DE_ai/spells.php', $langPath));
        } finally {
            File::deleteDirectory($langPath);
        }
    }

    #[Test]
    public function handle_givenSpellNamedOnlyInAiLocale_returnsLocaleFileWithoutTheAiName(): void
    {
        // Arrange
        $langPath = sprintf('%s/sync-spell-names-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/de_DE', $langPath));
        File::ensureDirectoryExists(sprintf('%s/de_DE_ai', $langPath));

        try {
            $translationService = $this->createStubPublic(WowheadTranslationServiceInterface::class);
            $translationService->method('getSpellNames')->willReturn(collect([
                'de_DE' => collect([self::SPELL_FETCHED_AND_KNOWN => 'Neuer Name']),
            ]));
            $this->app->instance(WowheadTranslationServiceInterface::class, $translationService);

            app('translator')->setLoaded(['*' => ['spells' => [
                'de_DE'    => [self::SPELL_FETCHED_AND_KNOWN => 'Alter Name'],
                'de_DE_ai' => [self::SPELL_AI_ONLY => 'KI-Name'],
            ]]]);
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:syncspellnames', ['gameVersion' => GameVersion::GAME_VERSION_RETAIL])
                ->assertExitCode(0);

            // Assert
            $this->assertSame(
                [self::SPELL_FETCHED_AND_KNOWN => 'Neuer Name'],
                include sprintf('%s/de_DE/spells.php', $langPath),
            );
        } finally {
            File::deleteDirectory($langPath);
        }
    }

    #[Test]
    public function handle_givenUnknownGameVersion_returnsExceptionWithoutFetching(): void
    {
        // Arrange
        $translationService = $this->createMockPublic(WowheadTranslationServiceInterface::class);
        $translationService->expects($this->never())->method('getSpellNames');
        $this->app->instance(WowheadTranslationServiceInterface::class, $translationService);

        $this->expectException(ModelNotFoundException::class);

        // Act
        $this->artisan('localization:syncspellnames', ['gameVersion' => 'sync-spell-names-unknown'])->run();
    }
}
