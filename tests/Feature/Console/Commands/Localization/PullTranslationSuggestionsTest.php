<?php

namespace Tests\Feature\Console\Commands\Localization;

use App\Console\Commands\Localization\PullTranslationSuggestions;
use App\Service\Translation\Dtos\TranslationSuggestionCursor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Translation')]
#[Group(Tier::FULL)]
final class PullTranslationSuggestionsTest extends PublicTestCase
{
    private const string BASE_URL = 'https://translation-suggestions.test';

    private const string DEPLOYMENT = 'production';

    private string $tempDir;

    private string $langPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir  = sprintf('%s/pull-translation-suggestions-test-%s', sys_get_temp_dir(), uniqid());
        $this->langPath = sprintf('%s/lang', $this->tempDir);
        File::ensureDirectoryExists(sprintf('%s/en_US', $this->langPath));
        File::put(sprintf('%s/credentials', $this->tempDir), "puller:secret\n");
        File::put(sprintf('%s/en_US/view_test.php', $this->langPath), "<?php\n\nreturn [\n    'title'  => 'Title',\n    'footer' => [\n        'developer' => 'Developer',\n        'legal'     => 'Legal',\n    ],\n];\n");

        config([
            'keystoneguru.translations.pull_url'              => self::BASE_URL,
            'keystoneguru.translations.pull_credentials_path' => sprintf('%s/credentials', $this->tempDir),
        ]);
        Http::preventStrayRequests();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            File::deleteDirectory($this->tempDir);
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenNestedKey_writesItAndLeavesOtherKeysUntouched(): void
    {
        // Arrange
        File::ensureDirectoryExists(sprintf('%s/de_DE', $this->langPath));
        File::put(sprintf('%s/de_DE/view_test.php', $this->langPath), "<?php\n\nreturn [\n    'title'  => 'Titel',\n    'footer' => [\n        'developer' => '',\n        'legal'     => 'Rechtliches',\n    ],\n];\n");
        $this->fakeExport([$this->suggestion(11, 'view_test.footer.developer', 'Developer', 'Entwickler')]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertSame(
            "<?php\n\nreturn [\n\n    'title'  => 'Titel',\n    'footer' => [\n        'developer' => 'Entwickler',\n        'legal'     => 'Rechtliches',\n    ],\n];\n",
            File::get(sprintf('%s/de_DE/view_test.php', $this->langPath)),
        );
    }

    #[Test]
    public function handle_givenLocaleWithoutTheGroupFile_createsIt(): void
    {
        // Arrange
        $this->fakeExport([$this->suggestion(11, 'view_test.footer.developer', 'Developer', "L'auteur", 'fr_FR')]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertFileExists(sprintf('%s/fr_FR/view_test.php', $this->langPath));
        $this->assertSame(['footer' => ['developer' => "L'auteur"]], File::getRequire(sprintf('%s/fr_FR/view_test.php', $this->langPath)));
    }

    #[Test]
    public function handle_givenSeveralSuggestionsForOneKey_writesTheNewestAndListsTheOthers(): void
    {
        // Arrange
        $this->fakeExport([
            $this->suggestion(11, 'view_test.title', 'Title', 'Alter Titel'),
            $this->suggestion(12, 'view_test.title', 'Title', 'Neuer Titel'),
        ]);

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath]);

        // Assert
        $command->expectsOutputToContain('Not used #11 de_DE view_test.title by Translator (user 7): "Alter Titel" - #12 is newer');
        $command->assertExitCode(0);
        $command->run();
        $this->assertSame(['title' => 'Neuer Titel'], File::getRequire(sprintf('%s/de_DE/view_test.php', $this->langPath)));
    }

    #[Test]
    public function handle_givenKeyRemovedFromEnglish_skipsAndReportsIt(): void
    {
        // Arrange - the second suggestion is the positive control: it is written from the same response
        $this->fakeExport([
            $this->suggestion(11, 'view_test.removed', 'Removed', 'Entfernt'),
            $this->suggestion(12, 'view_test.title', 'Title', 'Titel'),
        ]);

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath]);

        // Assert
        $command->expectsOutputToContain('Skipped #11 de_DE view_test.removed: the key does not exist in en_US');
        $command->assertExitCode(0);
        $command->run();
        $this->assertSame(['title' => 'Titel'], File::getRequire(sprintf('%s/de_DE/view_test.php', $this->langPath)));
    }

    #[Test]
    public function handle_givenEnglishChangedSinceSubmission_skipsAndReportsIt(): void
    {
        // Arrange - the second suggestion is the positive control: it is written from the same response
        $this->fakeExport([
            $this->suggestion(11, 'view_test.footer.legal', 'Legal notice', 'Impressum'),
            $this->suggestion(12, 'view_test.title', 'Title', 'Titel'),
        ]);

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath]);

        // Assert
        $command->expectsOutputToContain('Skipped #11 de_DE view_test.footer.legal: the English text changed since it was suggested');
        $command->assertExitCode(0);
        $command->run();
        $this->assertSame(['title' => 'Titel'], File::getRequire(sprintf('%s/de_DE/view_test.php', $this->langPath)));
    }

    #[Test]
    public function handle_givenAiLocale_skipsIt(): void
    {
        // Arrange - the second suggestion is the positive control: it is written from the same response
        $this->fakeExport([
            $this->suggestion(11, 'view_test.title', 'Title', 'Titel', 'de_DE_ai'),
            $this->suggestion(12, 'view_test.title', 'Title', 'Titel'),
        ]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertFileExists(sprintf('%s/de_DE/view_test.php', $this->langPath));
        $this->assertFileDoesNotExist(sprintf('%s/de_DE_ai/view_test.php', $this->langPath));
    }

    #[Test]
    public function handle_givenSuggestions_advancesTheCursorPastSkippedOnes(): void
    {
        // Arrange
        $this->fakeExport([
            $this->suggestion(11, 'view_test.title', 'Title', 'Titel'),
            $this->suggestion(15, 'view_test.removed', 'Removed', 'Entfernt'),
        ]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertEquals(
            new TranslationSuggestionCursor(self::DEPLOYMENT, (string)config('keystoneguru.translations.project'), 15),
            TranslationSuggestionCursor::read($this->cursorPath()),
        );
    }

    #[Test]
    public function handle_givenCursor_fetchesOnlyNewerSuggestionsOfThisProject(): void
    {
        // Arrange
        $this->writeCursor(self::DEPLOYMENT, (string)config('keystoneguru.translations.project'), 11);
        $this->fakeExport([
            $this->suggestion(11, 'view_test.title', 'Title', 'Alter Titel'),
            $this->suggestion(12, 'view_test.footer.legal', 'Legal', 'Rechtliches'),
        ]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertSame(['footer' => ['legal' => 'Rechtliches']], File::getRequire(sprintf('%s/de_DE/view_test.php', $this->langPath)));
        Http::assertSent(static fn(Request $request): bool => $request['after_id'] === 11 &&
            $request['project'] === config('keystoneguru.translations.project') &&
            $request->hasHeader('Authorization', sprintf('Basic %s', base64_encode('puller:secret'))));
    }

    #[Test]
    public function handle_givenOtherUrlWithoutLangPath_refusesBeforeFetching(): void
    {
        // Arrange
        Http::fake();

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--url' => 'https://other-deployment.test']);

        // Assert
        $command->expectsOutputToContain('--url https://other-deployment.test is not the configured deployment');
        $command->assertExitCode(1);
        $command->run();
        Http::assertNothingSent();
    }

    #[Test]
    public function handle_givenOtherUrlWithLangPath_pullsFromThatUrl(): void
    {
        // Arrange
        Http::fake([
            'https://other-deployment.test/api/v1/translation-suggestions*' => Http::sequence()
                ->push(['deployment' => 'staging', 'data' => [$this->suggestion(11, 'view_test.title', 'Title', 'Titel')]])
                ->push(['deployment' => 'staging', 'data' => []]),
        ]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--url' => 'https://other-deployment.test', '--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertSame(['title' => 'Titel'], File::getRequire(sprintf('%s/de_DE/view_test.php', $this->langPath)));
        $this->assertSame('staging', TranslationSuggestionCursor::read($this->cursorPath())?->deployment);
    }

    #[Test]
    public function handle_givenFailingExport_writesNothing(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response(['error' => 'Forbidden'], 403)]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(1, $exitCode);
        $this->assertFileDoesNotExist($this->cursorPath());
        $this->assertDirectoryDoesNotExist(sprintf('%s/de_DE', $this->langPath));
    }

    #[Test]
    public function handle_givenOtherUrlWithTheDefaultLangPathSpelledOut_refusesBeforeFetching(): void
    {
        // Arrange
        Http::fake();

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--url' => 'https://other-deployment.test', '--lang-path' => sprintf('%s/', lang_path())]);

        // Assert
        $command->expectsOutputToContain('--url https://other-deployment.test is not the configured deployment');
        $command->assertExitCode(1);
        $command->run();
        Http::assertNothingSent();
    }

    #[Test]
    public function handle_givenCursorOfAnotherDeployment_writesNothing(): void
    {
        // Arrange
        $this->writeCursor('staging', (string)config('keystoneguru.translations.project'), 11);
        $this->fakeExport([$this->suggestion(12, 'view_test.title', 'Title', 'Titel')]);

        // Act
        $exitCode = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(1, $exitCode);
        $this->assertSame('staging', TranslationSuggestionCursor::read($this->cursorPath())?->deployment);
        $this->assertDirectoryDoesNotExist(sprintf('%s/de_DE', $this->langPath));
    }

    #[Test]
    public function handle_givenCursorOfAnotherProject_refusesBeforeFetching(): void
    {
        // Arrange
        Http::fake();
        $this->writeCursor(self::DEPLOYMENT, 'another.project', 11);

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath]);

        // Assert
        $command->expectsOutputToContain('belongs to project another.project');
        $command->assertExitCode(1);
        $command->run();
        Http::assertNothingSent();
    }

    #[Test]
    public function handle_givenExportWithoutDeployment_writesNothing(): void
    {
        // Arrange
        Http::fake([
            sprintf('%s/api/v1/translation-suggestions*', self::BASE_URL) => Http::sequence()
                ->push(['data' => [$this->suggestion(11, 'view_test.title', 'Title', 'Titel')]])
                ->push(['data' => []]),
        ]);

        // Act
        $command = $this->artisan('translation:pullsuggestions', ['--lang-path' => $this->langPath]);

        // Assert
        $command->expectsOutputToContain('did not answer which deployment it is');
        $command->assertExitCode(1);
        $command->run();
        $this->assertFileDoesNotExist($this->cursorPath());
        $this->assertDirectoryDoesNotExist(sprintf('%s/de_DE', $this->langPath));
    }

    private function cursorPath(): string
    {
        return sprintf('%s/%s', $this->langPath, PullTranslationSuggestions::CURSOR_FILE_NAME);
    }

    private function writeCursor(string $deployment, string $project, int $id): void
    {
        (new TranslationSuggestionCursor($deployment, $project, $id))->write($this->cursorPath());
    }

    /**
     * Answers like the export: the suggestions above `after_id`, two per page.
     *
     * @param array<int, array<string, mixed>> $suggestions
     */
    private function fakeExport(array $suggestions): void
    {
        Http::fake([
            sprintf('%s/api/v1/translation-suggestions*', self::BASE_URL) => static fn(Request $request) => Http::response([
                'deployment' => self::DEPLOYMENT,
                'data'       => array_slice(array_values(array_filter(
                    $suggestions,
                    static fn(array $suggestion): bool => $suggestion['id'] > (int)$request['after_id'],
                )), 0, 2),
            ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function suggestion(int $id, string $key, string $source, string $text, string $locale = 'de_DE'): array
    {
        return [
            'id'         => $id,
            'project'    => config('keystoneguru.translations.project'),
            'locale'     => $locale,
            'key'        => $key,
            'source'     => $source,
            'suggestion' => $text,
            'author'     => ['id' => 7, 'name' => 'Translator'],
            'created_at' => '2026-12-01T10:00:00+00:00',
        ];
    }
}
