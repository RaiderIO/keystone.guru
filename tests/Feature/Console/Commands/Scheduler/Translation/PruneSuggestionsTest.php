<?php

namespace Tests\Feature\Console\Commands\Scheduler\Translation;

use App\Console\Commands\Localization\PullTranslationSuggestions;
use App\Models\Telemetry\TelemetryMetric;
use App\Models\Translation\TranslationSuggestion;
use App\Models\User;
use App\Service\Translation\Dtos\TranslationSuggestionCursor;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Scheduler')]
#[Group('Translation')]
#[Group(Tier::FULL)]
final class PruneSuggestionsTest extends PublicTestCase
{
    private string $langPath;

    private User $user;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->langPath = sprintf('%s/prune-translation-suggestions-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists($this->langPath);
        $this->user = User::factory()->create();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            File::deleteDirectory($this->langPath);
            TranslationSuggestion::query()->where('user_id', $this->user->id)->delete();
            $this->user->delete();
            TelemetryMetric::query()
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', 'translation:prunesuggestions')
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenCursor_deletesTheSuggestionsUpToItAndKeepsTheRest(): void
    {
        // Arrange
        $pulled     = $this->createSuggestion();
        $lastPulled = $this->createSuggestion();
        $notPulled  = $this->createSuggestion();
        $this->writeCursor($lastPulled->id);

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertDatabaseMissing('translation_suggestions', ['id' => $pulled->id]);
        $this->assertDatabaseMissing('translation_suggestions', ['id' => $lastPulled->id]);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $notPulled->id]);
    }

    #[Test]
    public function handle_givenSuggestionOfAnotherProject_keepsIt(): void
    {
        // Arrange
        $otherProject = $this->createSuggestion('another.project');
        $pulled       = $this->createSuggestion();
        $this->writeCursor($pulled->id);

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertDatabaseMissing('translation_suggestions', ['id' => $pulled->id]);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $otherProject->id]);
    }

    #[Test]
    public function handle_givenNoCursorFile_deletesNothingAndSucceeds(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion();

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $suggestion->id]);
    }

    #[Test]
    public function handle_givenUnreadableCursor_failsAndDeletesNothing(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion();
        File::put($this->cursorPath(), "not a cursor\n");

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(1, $exitCode);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $suggestion->id]);
    }

    #[Test]
    public function handle_givenCursorOfAnotherDeployment_failsAndDeletesNothing(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion();
        $this->writeCursor($suggestion->id, 'another-deployment');

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(1, $exitCode);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $suggestion->id]);
    }

    #[Test]
    public function handle_givenCursorOfAnotherProject_failsAndDeletesNothing(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion();
        $this->writeCursor($suggestion->id, project: 'another.project');

        // Act
        $exitCode = $this->artisan('translation:prunesuggestions', ['--lang-path' => $this->langPath])->run();

        // Assert
        $this->assertSame(1, $exitCode);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $suggestion->id]);
    }

    private function createSuggestion(?string $project = null): TranslationSuggestion
    {
        return TranslationSuggestion::factory()->create([
            'project' => $project ?? config('keystoneguru.translations.project'),
            'user_id' => $this->user->id,
        ]);
    }

    private function writeCursor(int $id, ?string $deployment = null, ?string $project = null): void
    {
        (new TranslationSuggestionCursor(
            $deployment ?? (string)config('app.type'),
            $project ?? (string)config('keystoneguru.translations.project'),
            $id,
        ))->write($this->cursorPath());
    }

    private function cursorPath(): string
    {
        return sprintf('%s/%s', $this->langPath, PullTranslationSuggestions::CURSOR_FILE_NAME);
    }
}
