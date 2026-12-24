<?php

namespace Tests\Feature\Controller\Api\V1\APITranslationSuggestionController;

use App\Models\Laratrust\Role;
use App\Models\Translation\TranslationSuggestion;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Api')]
#[Group('Translation')]
#[Group(Tier::FULL)]
final class APITranslationSuggestionControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string PROJECT = 'api-suggestion-test';

    private const string OTHER_PROJECT = 'api-suggestion-test-other';

    /** @var array<int, User> */
    private array $createdUsers = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->usePassportKeys();
        TranslationSuggestion::query()->whereIn('project', [self::PROJECT, self::OTHER_PROJECT])->delete();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            TranslationSuggestion::query()->whereIn('project', [self::PROJECT, self::OTHER_PROJECT])->delete();
            foreach ($this->createdUsers as $user) {
                Passport::token()->newQuery()->where('user_id', $user->id)->delete();
                $user->syncRoles([]);
                $user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function index_givenNoCredentials_returnsForbidden(): void
    {
        // Act
        $response = $this->getJson(route('api.v1.translation_suggestions.index', ['project' => self::PROJECT]));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
    }

    #[Test]
    public function index_givenUserWithoutAdminRole_returnsForbidden(): void
    {
        // Arrange - the same request passes for an admin in the tests below, so only the role can refuse this
        $this->createSuggestion();

        // Act
        $response = $this->getJson(route('api.v1.translation_suggestions.index', ['project' => self::PROJECT]), $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
    }

    #[Test]
    public function index_givenAdmin_returnsTheSuggestionWithItsAuthor(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion(['key' => 'view_common.layout.footer.developer', 'source' => 'Developer', 'suggestion' => 'Entwickler']);
        $author     = $suggestion->user;
        $this->assertNotNull($author);

        // Act
        $response = $this->getJson(route('api.v1.translation_suggestions.index', ['project' => self::PROJECT]), $this->bearerOf(Role::ROLE_ADMIN));

        // Assert
        $response->assertStatus(StatusCode::OK);
        $response->assertExactJson([
            'deployment' => config('app.type'),
            'data'       => [
                [
                    'id'         => $suggestion->id,
                    'project'    => self::PROJECT,
                    'locale'     => 'de_DE',
                    'key'        => 'view_common.layout.footer.developer',
                    'source'     => 'Developer',
                    'suggestion' => 'Entwickler',
                    'author'     => ['id' => $suggestion->user_id, 'name' => $author->name],
                    'created_at' => $suggestion->created_at->toIso8601String(),
                ],
            ],
        ]);
    }

    #[Test]
    public function index_givenProject_returnsOnlyThatProjectsSuggestions(): void
    {
        // Arrange
        $suggestion = $this->createSuggestion();
        $this->createSuggestion(['project' => self::OTHER_PROJECT]);

        // Act
        $response = $this->getJson(route('api.v1.translation_suggestions.index', ['project' => self::PROJECT]), $this->bearerOf(Role::ROLE_ADMIN));

        // Assert
        $response->assertStatus(StatusCode::OK);
        $this->assertSame([$suggestion->id], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function index_givenAfterId_returnsOnlyNewerSuggestionsInIdOrder(): void
    {
        // Arrange
        $first  = $this->createSuggestion();
        $second = $this->createSuggestion();
        $third  = $this->createSuggestion();

        // Act
        $response = $this->getJson(
            route('api.v1.translation_suggestions.index', ['project' => self::PROJECT, 'after_id' => $first->id]),
            $this->bearerOf(Role::ROLE_ADMIN),
        );

        // Assert
        $response->assertStatus(StatusCode::OK);
        $this->assertSame([$second->id, $third->id], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function index_givenMoreSuggestionsThanAPage_returnsOnePage(): void
    {
        // Arrange
        config(['keystoneguru.translations.pull_page_size' => 2]);
        $first  = $this->createSuggestion();
        $second = $this->createSuggestion();
        $this->createSuggestion();

        // Act
        $response = $this->getJson(route('api.v1.translation_suggestions.index', ['project' => self::PROJECT]), $this->bearerOf(Role::ROLE_ADMIN));

        // Assert
        $response->assertStatus(StatusCode::OK);
        $this->assertSame([$first->id, $second->id], array_column($response->json('data'), 'id'));
    }

    #[Test]
    public function index_givenNonNumericAfterId_returnsUnprocessable(): void
    {
        // Act
        $response = $this->getJson(
            route('api.v1.translation_suggestions.index', ['project' => self::PROJECT, 'after_id' => 'abc']),
            $this->bearerOf(Role::ROLE_ADMIN),
        );

        // Assert
        $response->assertStatus(422);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createSuggestion(array $attributes = []): TranslationSuggestion
    {
        $author               = User::factory()->create();
        $this->createdUsers[] = $author;

        return TranslationSuggestion::factory()->create(['project' => self::PROJECT, 'user_id' => $author->id, ...$attributes]);
    }

    /**
     * @return array<string, string>
     */
    private function bearerOf(string $roleName): array
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());
        $this->createdUsers[] = $user;

        $token = $roleName === Role::ROLE_USER
            ? $this->createTokenAsFormerAdmin($user, [ApiTokenScope::Admin->value])
            : $user->createToken('test', [ApiTokenScope::Admin->value])->accessToken;

        return ['Authorization' => sprintf('Bearer %s', $token)];
    }
}
