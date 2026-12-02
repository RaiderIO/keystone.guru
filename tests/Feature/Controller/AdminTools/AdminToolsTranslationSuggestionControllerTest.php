<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Http\Controllers\AdminTools\AdminToolsTranslationSuggestionController;
use App\Models\Translation\Enums\TranslationSuggestionStatus;
use App\Models\Translation\TranslationSuggestion;
use App\Models\User;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('AdminTools')]
final class AdminToolsTranslationSuggestionControllerTest extends PublicTestCase
{
    private const int ADMIN_USER_ID     = 1;
    private const int NON_ADMIN_USER_ID = 3;

    private const string LOCALE = 'de_DE';
    private const string KEY    = 'view_common.layout.footer.developer';

    /** Where `translation:pullsuggestions` records the id of the last suggestion it pulled */
    private const string CURSOR_FILE_NAME = '.translation_suggestions_cursor';

    private ?string $originalCursor = null;

    /** @var array<int, int> */
    private array $createdIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->originalCursor = File::exists($this->cursorPath()) ? File::get($this->cursorPath()) : null;
        File::delete($this->cursorPath());
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            TranslationSuggestion::query()->whereIn('id', $this->createdIds)->delete();
            if ($this->originalCursor === null) {
                File::delete($this->cursorPath());
            } else {
                File::put($this->cursorPath(), $this->originalCursor);
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function index_givenAdmin_listsTheSuggestionWithItsStringAndAuthor(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $author     = User::findOrFail(self::NON_ADMIN_USER_ID);
        $suggestion = $this->createSuggestion(['suggestion' => 'Entwickler listed by test', 'user_id' => $author->id]);

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view'));

        // Assert
        $response->assertOk();
        $response->assertSee(self::KEY);
        $response->assertSee(__(self::KEY, [], 'en_US'));
        $response->assertSee('Entwickler listed by test');
        $response->assertSee($author->name);
        $response->assertSee(route('admin.tools.translation.suggestions.destroy', ['translationSuggestion' => $suggestion->id]), false);
    }

    #[Test]
    public function index_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function index_givenLocaleFilter_listsOnlyThatLocale(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $german = $this->createSuggestion(['locale' => 'de_DE']);
        $french = $this->createSuggestion(['locale' => 'fr_FR']);

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view', ['locale' => 'fr_FR']));

        // Assert
        $response->assertOk();
        $response->assertSee($this->rowMarker($french), false);
        $response->assertDontSee($this->rowMarker($german), false);
    }

    #[Test]
    public function index_givenGroupFilter_listsOnlyThatGroup(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $common = $this->createSuggestion(['key' => self::KEY]);
        $home   = $this->createSuggestion(['key' => 'view_home.title']);

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view', ['group' => 'view_home']));

        // Assert
        $response->assertOk();
        $response->assertSee($this->rowMarker($home), false);
        $response->assertDontSee($this->rowMarker($common), false);
    }

    #[Test]
    public function index_givenStatusFilter_listsOnlyThatStatus(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $pulled  = $this->createSuggestion();
        $pending = $this->createSuggestion();
        File::put($this->cursorPath(), sprintf("%d\n", $pulled->id));

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view', [
            'status' => TranslationSuggestionStatus::Pending->value,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee($this->rowMarker($pending, TranslationSuggestionStatus::Pending), false);
        $response->assertDontSee($this->rowMarker($pulled), false);
    }

    #[Test]
    public function index_givenMoreThanOnePageOfPulledSuggestions_hydratesOnlyOnePage(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $perPage = AdminToolsTranslationSuggestionController::PER_PAGE;
        for ($i = 0; $i <= $perPage; $i++) {
            $newest = $this->createSuggestion();
        }
        File::put($this->cursorPath(), sprintf("%d\n", $newest->id));
        $hydrated = 0;
        TranslationSuggestion::retrieved(static function () use (&$hydrated) {
            $hydrated++;
        });

        try {
            // Act
            $response = $this->get(route('admin.tools.translation.suggestions.view', [
                'status' => TranslationSuggestionStatus::Pulled->value,
            ]));
        } finally {
            TranslationSuggestion::flushEventListeners();
        }

        // Assert
        $response->assertOk();
        $response->assertSee($this->rowMarker($newest, TranslationSuggestionStatus::Pulled), false);
        $this->assertGreaterThan($perPage, $response->viewData('reviewedSuggestions')->total());
        $this->assertSame($perPage, $hydrated);
    }

    #[Test]
    public function index_givenUnknownStatus_redirectsWithAValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view', ['status' => 'approved']));

        // Assert
        $response->assertSessionHasErrors('status');
    }

    #[Test]
    public function index_givenChangedEnglishSource_flagsTheSuggestionAsOutdated(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $current  = $this->createSuggestion();
        $outdated = $this->createSuggestion(['source' => 'What the English text was before it changed']);

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view'));

        // Assert
        $response->assertOk();
        $response->assertSee($this->rowMarker($outdated, TranslationSuggestionStatus::Outdated), false);
        $response->assertSee($this->rowMarker($current, TranslationSuggestionStatus::Pending), false);
        $response->assertSee('What the English text was before it changed');
    }

    #[Test]
    public function index_givenAdminAndUnpulledSuggestions_showsTheirCountInTheNavigation(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $pulled = $this->createSuggestion();
        $this->createSuggestion();
        $this->createSuggestion();
        File::put($this->cursorPath(), sprintf("%d\n", $pulled->id));
        $expectedCount = TranslationSuggestion::query()
            ->where('project', config('keystoneguru.translations.project'))
            ->where('id', '>', $pulled->id)
            ->count();

        // Act
        $response = $this->get(route('admin.tools.translation.suggestions.view'));

        // Assert
        $response->assertOk();
        $this->assertSame(2, $expectedCount);
        $response->assertViewHas('numUnpulledTranslationSuggestions', 2);
        $response->assertSeeInOrder([
            route('admin.tools.translation.suggestions.view'),
            '<span class="badge text-bg-warning rounded-pill">2</span>',
        ], false);
    }

    #[Test]
    public function destroy_givenAdmin_deletesTheSuggestion(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $suggestion = $this->createSuggestion();
        $kept       = $this->createSuggestion();

        // Act
        $response = $this->delete(route('admin.tools.translation.suggestions.destroy', ['translationSuggestion' => $suggestion->id]));

        // Assert
        $response->assertRedirect(route('admin.tools.translation.suggestions.view'));
        $response->assertSessionHas('status', __('controller.admintools.flash.translation_suggestion_deleted'));
        $this->assertDatabaseMissing('translation_suggestions', ['id' => $suggestion->id]);
        $this->assertDatabaseHas('translation_suggestions', ['id' => $kept->id]);
    }

    #[Test]
    public function destroy_givenNonAdmin_returnsForbiddenAndKeepsTheSuggestion(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));
        $suggestion = $this->createSuggestion();

        // Act
        $response = $this->delete(route('admin.tools.translation.suggestions.destroy', ['translationSuggestion' => $suggestion->id]));

        // Assert
        $response->assertForbidden();
        $this->assertDatabaseHas('translation_suggestions', ['id' => $suggestion->id]);
    }

    /**
     * A suggestion for a string whose English source is unchanged, unless the attributes say otherwise.
     *
     * @param array<string, mixed> $attributes
     */
    private function createSuggestion(array $attributes = []): TranslationSuggestion
    {
        $key = $attributes['key'] ?? self::KEY;

        $suggestion = TranslationSuggestion::factory()->create(array_merge([
            'locale'  => self::LOCALE,
            'key'     => $key,
            'source'  => __($key, [], 'en_US'),
            'user_id' => self::NON_ADMIN_USER_ID,
        ], $attributes));
        $this->createdIds[] = $suggestion->id;

        return $suggestion;
    }

    private function cursorPath(): string
    {
        return lang_path(self::CURSOR_FILE_NAME);
    }

    private function rowMarker(TranslationSuggestion $suggestion, ?TranslationSuggestionStatus $status = null): string
    {
        $marker = sprintf('data-translation-suggestion-id="%d"', $suggestion->id);

        return $status === null ? $marker : sprintf('%s data-translation-suggestion-status="%s"', $marker, $status->value);
    }
}
