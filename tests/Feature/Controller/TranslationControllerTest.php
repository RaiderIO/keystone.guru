<?php

namespace Tests\Feature\Controller;

use App\Models\Laratrust\Role;
use App\Models\Translation\TranslationSuggestion;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\Dtos\TranslationProgress;
use App\Service\Translation\TranslationCatalogServiceInterface;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
final class TranslationControllerTest extends PublicTestCase
{
    private const string LOCALE = 'de_DE';
    private const string GROUP  = 'view_home';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->addRole(Role::ROLE_USER);
    }

    protected function tearDown(): void
    {
        TranslationSuggestion::query()->where('user_id', $this->user->id)->delete();
        $this->user->delete();
        new ReflectionProperty(AppServiceProvider::class, 'rateLimitOverrideHttp')->setValue(null, null);

        parent::tearDown();
    }

    #[Test]
    public function index_givenGuest_listsTheHumanLocales(): void
    {
        // Act
        $response = $this->get(route('translate.index'));

        // Assert
        $response->assertOk();
        $response->assertSee(route('translate.locale', ['locale' => 'de_DE']));
        $response->assertDontSee(route('translate.locale', ['locale' => 'de_DE_ai']));
        $response->assertDontSee(route('translate.locale', ['locale' => 'en_US']));
    }

    #[Test]
    public function locale_givenAnOpenLocale_listsTheOpenGroups(): void
    {
        // Act
        $response = $this->get(route('translate.locale', ['locale' => self::LOCALE]));

        // Assert
        $response->assertOk();
        $response->assertSee(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP]));
        $response->assertDontSee(route('translate.group', ['locale' => self::LOCALE, 'group' => 'npcs']));
    }

    #[Test]
    public function index_givenLocaleProgress_showsEachLocaleWithItsFlagAndProgress(): void
    {
        // Arrange
        $this->mock(TranslationCatalogServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('getLocales')->andReturn(collect(['de_DE' => 'Deutsch']));
            $mock->shouldReceive('getLocaleProgress')->andReturn(collect(['de_DE' => new TranslationProgress(4, 1, 2)]));
        });

        // Act
        $response = $this->get(route('translate.index'));

        // Assert
        $response->assertOk();
        $response->assertSee(ksgAssetImage('flags/de.webp'));
        $response->assertSee(__('view_translate.progress.summary', ['human' => 25, 'ai' => 50]));
        $response->assertSee('style="width: 25%"', false);
    }

    #[Test]
    public function index_givenGuest_pointsTheContributeLinkAtTheTranslatePage(): void
    {
        // Act
        $response = $this->get(route('translate.index'));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('class="dropdown-item ksg-nav-prefs-contribute" href="%s"', route('translate.index')), false);
        $response->assertDontSee('crowdin.com');
    }

    #[Test]
    public function locale_givenGroupProgress_showsProgressForEachGroupWithStrings(): void
    {
        // Arrange
        $this->mock(TranslationCatalogServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('getLocales')->andReturn(collect([self::LOCALE => 'Deutsch']));
            $mock->shouldReceive('getGroups')->andReturn(collect([self::GROUP, 'view_empty']));
            $mock->shouldReceive('getGroupProgress')->with(self::LOCALE)->andReturn(collect([
                self::GROUP  => new TranslationProgress(10, 3, 5),
                'view_empty' => new TranslationProgress(0, 0, 0),
            ]));
        });

        // Act
        $response = $this->get(route('translate.locale', ['locale' => self::LOCALE]));

        // Assert
        $response->assertOk();
        $response->assertSee(__('view_translate.progress.summary', ['human' => 30, 'ai' => 50]));
        $response->assertSee(route('translate.group', ['locale' => self::LOCALE, 'group' => 'view_empty']));
        $this->assertSame(1, substr_count((string)$response->getContent(), 'class="translate_progress '));
    }

    #[Test]
    public function locale_givenALocaleNotOpenForTranslation_returnsNotFound(): void
    {
        // Act
        $response = $this->get(route('translate.locale', ['locale' => 'de_DE_ai']));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function group_givenAnExcludedGroup_returnsNotFound(): void
    {
        // Act
        $open     = $this->get(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP]));
        $excluded = $this->get(route('translate.group', ['locale' => self::LOCALE, 'group' => 'npcs']));
        $aiLocale = $this->get(route('translate.group', ['locale' => 'de_DE_ai', 'group' => self::GROUP]));

        // Assert
        $open->assertOk();
        $excluded->assertNotFound();
        $aiLocale->assertNotFound();
    }

    #[Test]
    public function group_givenASearch_showsOnlyTheMatchingStrings(): void
    {
        // Arrange
        [$match, $other] = $this->twoStringsWithDistinctKeys();

        // Act
        $response = $this->get(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP, 'search' => $match->key]));

        // Assert
        $response->assertOk();
        $response->assertSee($match->anchor());
        $response->assertDontSee($other->anchor());
    }

    #[Test]
    public function group_givenGuest_showsTheStringsWithoutASuggestionForm(): void
    {
        // Arrange
        $string = $this->anyString();

        // Act
        $guest  = $this->get(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP, 'search' => $string->key]));
        $member = $this->actingAs($this->user)->get(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP, 'search' => $string->key]));

        // Assert
        $guest->assertSee($string->anchor());
        $guest->assertDontSee(route('translate.suggestion.store'));
        $member->assertSee(route('translate.suggestion.store'));
    }

    #[Test]
    public function group_givenOwnAndSomeoneElsesSuggestion_prefillsOnlyTheOwnLatestOne(): void
    {
        // Arrange
        $string = $this->anyString();
        $other  = User::factory()->create();

        try {
            $attributes = ['locale' => self::LOCALE, 'key' => $string->key, 'source' => $string->source];
            TranslationSuggestion::factory()->create($attributes + ['user_id' => $this->user->id, 'suggestion' => 'Mein erster Vorschlag']);
            TranslationSuggestion::factory()->create($attributes + ['user_id' => $this->user->id, 'suggestion' => 'Mein zweiter Vorschlag']);
            TranslationSuggestion::factory()->create($attributes + ['user_id' => $other->id, 'suggestion' => 'Fremder Vorschlag']);

            // Act
            $response = $this->actingAs($this->user)
                ->get(route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP, 'search' => $string->key]));

            // Assert
            $response->assertSee('Mein zweiter Vorschlag');
            $response->assertDontSee('Mein erster Vorschlag');
            $response->assertDontSee('Fremder Vorschlag');
        } finally {
            TranslationSuggestion::query()->where('user_id', $other->id)->delete();
            $other->delete();
        }
    }

    #[Test]
    public function store_givenGuest_redirectsWithoutSaving(): void
    {
        // Arrange
        $string = $this->anyString();
        $before = TranslationSuggestion::query()->count();

        // Act
        $response = $this->post(route('translate.suggestion.store'), $this->payload($string, 'Vorschlag'));

        // Assert
        $response->assertRedirect();
        $this->assertSame($before, TranslationSuggestion::query()->count());
    }

    #[Test]
    public function store_givenAValidSuggestion_stagesItAndRedirectsBackToTheString(): void
    {
        // Arrange
        $string  = $this->anyString();
        $backUrl = route('translate.group', ['locale' => self::LOCALE, 'group' => self::GROUP]);

        // Act
        $response = $this->actingAs($this->user)->from($backUrl)
            ->post(route('translate.suggestion.store'), $this->payload($string, 'Mein Vorschlag'));

        // Assert
        $response->assertRedirect(sprintf('%s#%s', $backUrl, $string->anchor()));
        $response->assertSessionHas('status', __('controller.translation.flash.suggestion_saved'));
        $this->assertDatabaseHas('translation_suggestions', [
            'project'    => 'keystone.guru',
            'locale'     => self::LOCALE,
            'key'        => $string->key,
            'source'     => $string->source,
            'suggestion' => 'Mein Vorschlag',
            'user_id'    => $this->user->id,
        ]);
    }

    #[Test]
    public function store_givenTheSameSuggestionTwice_stagesItOnceAndAChangedOneAgain(): void
    {
        // Arrange
        $string = $this->anyString();

        // Act
        $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Mein Vorschlag'));
        $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Mein Vorschlag'));
        $afterDuplicate = $this->ownSuggestionCount();
        $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Mein besserer Vorschlag'));

        // Assert
        $this->assertSame(1, $afterDuplicate);
        $this->assertSame(2, $this->ownSuggestionCount());
    }

    #[Test]
    public function store_givenASuggestionDroppingAPlaceholder_isRejectedOnTheSuggestionField(): void
    {
        // Arrange
        $string = $this->stringWithPlaceholder();

        // Act & Assert: the session only holds the errors of the latest request
        $rejected = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Ohne Platzhalter'));
        $rejected->assertSessionHasErrors(['suggestion']);
        $rejected->assertSessionDoesntHaveErrors(['key', 'locale']);
        $afterRejected = $this->ownSuggestionCount();
        $accepted      = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, $string->source));
        $this->assertSame(0, $afterRejected);
        $accepted->assertSessionHasNoErrors();
        $this->assertSame(1, $this->ownSuggestionCount());
    }

    #[Test]
    public function store_givenAKeyThatIsNotOpenForTranslation_isRejectedOnTheKeyField(): void
    {
        // Arrange
        $string  = $this->anyString();
        $payload = $this->payload($string, 'Vorschlag');

        // Act & Assert: the session only holds the errors of the latest request
        $unknownKey = $this->actingAs($this->user)->post(route('translate.suggestion.store'), ['key' => 'view_home.this_key_does_not_exist'] + $payload);
        $unknownKey->assertSessionHasErrors(['key']);
        $unknownKey->assertSessionDoesntHaveErrors(['suggestion', 'locale']);

        $excludedGroup = $this->actingAs($this->user)->post(route('translate.suggestion.store'), ['key' => 'validation.required'] + $payload);
        $excludedGroup->assertSessionHasErrors(['key']);
        $excludedGroup->assertSessionDoesntHaveErrors(['suggestion', 'locale']);
        $this->assertSame(0, $this->ownSuggestionCount());

        $open = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $payload);
        $open->assertSessionHasNoErrors();
        $this->assertSame(1, $this->ownSuggestionCount());
    }

    #[Test]
    public function store_givenALocaleThatIsNotOpenForTranslation_isRejectedOnTheLocaleField(): void
    {
        // Arrange
        $payload = $this->payload($this->anyString(), 'Vorschlag');

        // Act & Assert: the session only holds the errors of the latest request
        $aiLocale = $this->actingAs($this->user)->post(route('translate.suggestion.store'), ['locale' => 'de_DE_ai'] + $payload);
        $aiLocale->assertSessionHasErrors(['locale']);

        $sourceLocale = $this->actingAs($this->user)->post(route('translate.suggestion.store'), ['locale' => 'en_US'] + $payload);
        $sourceLocale->assertSessionHasErrors(['locale']);
        $this->assertSame(0, $this->ownSuggestionCount());

        $open = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $payload);
        $open->assertSessionHasNoErrors();
        $this->assertSame(1, $this->ownSuggestionCount());
    }

    #[Test]
    public function store_givenASuggestionOverTheMaximumLength_isRejectedOnTheSuggestionField(): void
    {
        // Arrange
        $string    = $this->anyString();
        $maxLength = (int)config('keystoneguru.translations.max_suggestion_length');

        // Act & Assert: the session only holds the errors of the latest request
        $tooLong = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, str_repeat('a', $maxLength + 1)));
        $tooLong->assertSessionHasErrors(['suggestion']);
        $this->assertSame(0, $this->ownSuggestionCount());

        $atLimit = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, str_repeat('a', $maxLength)));
        $atLimit->assertSessionHasNoErrors();
        $this->assertSame(1, $this->ownSuggestionCount());
    }

    #[Test]
    public function store_givenMoreSuggestionsThanTheHourlyLimit_isThrottled(): void
    {
        // Arrange
        new ReflectionProperty(AppServiceProvider::class, 'rateLimitOverrideHttp')->setValue(null, 1);
        $string = $this->anyString();

        // Act
        $first  = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Erster Vorschlag'));
        $second = $this->actingAs($this->user)->post(route('translate.suggestion.store'), $this->payload($string, 'Zweiter Vorschlag'));

        // Assert
        $first->assertRedirect();
        $second->assertTooManyRequests();
        $this->assertSame(1, $this->ownSuggestionCount());
    }

    /**
     * @return array{locale: string, key: string, suggestion: string}
     */
    private function payload(TranslatableString $string, string $suggestion): array
    {
        return ['locale' => self::LOCALE, 'key' => $string->key, 'suggestion' => $suggestion];
    }

    private function ownSuggestionCount(): int
    {
        return TranslationSuggestion::query()->where('user_id', $this->user->id)->count();
    }

    private function anyString(): TranslatableString
    {
        $string = app(TranslationCatalogServiceInterface::class)->getStrings(self::LOCALE, self::GROUP)
            ->first(static fn(TranslatableString $string) => !preg_match('/[:<>|]/', $string->source));
        $this->assertNotNull($string, 'view_home must hold a string without markup.');

        return $string;
    }

    /**
     * @return array{TranslatableString, TranslatableString} Neither key contains the other.
     */
    private function twoStringsWithDistinctKeys(): array
    {
        $strings = app(TranslationCatalogServiceInterface::class)->getStrings(self::LOCALE, self::GROUP)->values();
        $first   = $strings->first();
        self::assertNotNull($first);
        $second = $strings->first(static fn(TranslatableString $string) => !str_contains($string->key, $first->key)
            && !str_contains($first->key, $string->key)
            && !str_contains($string->source, $first->key)
            && !str_contains($string->currentTranslation(), $first->key));
        $this->assertNotNull($second, 'view_home must hold two strings with unrelated keys.');

        return [$first, $second];
    }

    private function stringWithPlaceholder(): TranslatableString
    {
        $catalog = app(TranslationCatalogServiceInterface::class);
        foreach ($catalog->getGroups() as $group) {
            $string = $catalog->getStrings(self::LOCALE, $group)
                ->first(static fn(TranslatableString $string) => preg_match('/^[^<>|]*:[a-z]+[^<>|]*$/', $string->source) === 1);

            if ($string !== null) {
                return $string;
            }
        }

        $this->fail('No translatable string with a placeholder found.');
    }
}
