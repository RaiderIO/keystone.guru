<?php

namespace Tests\Feature\Http;

use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Any signed-in user can grant an OAuth client access; a guest is sent through the login first.
 */
#[Group('Api')]
#[Group('ApiAuthentication')]
#[Group(Tier::FULL)]
final class OAuthAuthorizationTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string REDIRECT_URI = 'http://localhost/oauth-test-callback';

    private ?Client $client = null;

    /** @var array<int, User> */
    private array $createdUsers = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->usePassportKeys();
        $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('OAuth authorization test client', [self::REDIRECT_URI]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->createdUsers as $user) {
            $tokenIds = Passport::token()->newQuery()->where('user_id', $user->id)->pluck('id');
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->delete();
            Passport::token()->newQuery()->whereKey($tokenIds)->delete();
            Passport::authCode()->newQuery()->where('user_id', $user->id)->delete();
            $user->syncRoles([]);
            $user->delete();
        }
        $this->createdUsers = [];

        $this->client?->delete();
        $this->client = null;

        parent::tearDown();
    }

    #[Test]
    public function authorize_givenGuest_redirectsToLoginWithoutConsentScreen(): void
    {
        // Arrange - nobody signed in

        // Act
        $response = $this->get($this->authorizeUrl());

        // Assert
        $response->assertRedirect(route('login'));
        $response->assertDontSee('OAuth authorization test client');
    }

    #[Test]
    public function authorize_givenSignedInPlainUser_showsTheConsentScreen(): void
    {
        // Arrange
        $user = $this->createUser();

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl());

        // Assert
        $response->assertOk();
        $response->assertSee('OAuth authorization test client');
        $this->assertNotNull(session('authRequest'));
    }

    #[Test]
    public function authorize_givenSignedInPlainUser_rendersBreadcrumbAndApproveAndDenyForms(): void
    {
        // Arrange
        $user = $this->createUser();

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl());

        // Assert
        $response->assertOk();
        $response->assertSee(__('view_oauth.authorize.heading', ['client' => 'OAuth authorization test client']));
        $response->assertSeeInOrder([
            'breadcrumb',
            __('breadcrumbs.home.account_settings'),
        ]);
        $content = (string)$response->getContent();
        // Approve (POST) and deny (DELETE) share the same URL, so each form is counted by its hidden fields
        $this->assertSame(2, substr_count($content, sprintf('action="%s"', route('passport.authorizations.approve'))));
        $this->assertSame(1, substr_count($content, '<input type="hidden" name="_method" value="DELETE">'));
        $this->assertSame(2, substr_count($content, '<input type="hidden" name="state" value="oauth-test-state">'));
        $this->assertSame(2, substr_count($content, sprintf('<input type="hidden" name="client_id" value="%s">', $this->client?->getKey())));
        $this->assertSame(2, substr_count($content, '<input type="hidden" name="auth_token" value="'));
        $response->assertSee(__('view_oauth.authorize.approve'));
        $response->assertSee(__('view_oauth.authorize.deny'));
    }

    #[Test]
    public function token_givenSessionlessRequest_isNotRefusedByTheGate(): void
    {
        // Arrange - a client exchanging a code carries no user, so only Passport itself may reject it
        $payload = [
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->client?->getKey(),
            'client_secret' => $this->client?->plainSecret,
            'redirect_uri'  => self::REDIRECT_URI,
            'code'          => 'not-a-real-code',
        ];

        // Act
        $response = $this->postJson(route('passport.token'), $payload);

        // Assert
        $response->assertStatus(StatusCode::BAD_REQUEST);
        $response->assertJsonFragment(['error' => 'invalid_grant']);
    }

    /**
     * @param list<string> $expectedScopes
     */
    #[Test]
    #[DataProvider('authorize_givenRole_listsTheScopesAvailableToIt_dataProvider')]
    public function authorize_givenRole_listsTheScopesAvailableToIt(string $roleName, array $expectedScopes): void
    {
        // Arrange
        $user = $this->createUser($roleName);

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl(ApiTokenScope::cases()));

        // Assert
        $response->assertOk();
        preg_match_all('/<code class="small">([^<]+)<\/code>/', (string)$response->getContent(), $listedScopes);
        $this->assertSame($expectedScopes, $listedScopes[1]);
    }

    /**
     * @param list<string> $expectedScopes
     */
    #[Test]
    #[DataProvider('authorize_givenRole_listsTheScopesAvailableToIt_dataProvider')]
    public function token_givenApprovedConsent_carriesTheScopesTheConsentPageListed(string $roleName, array $expectedScopes): void
    {
        // Arrange
        $user = $this->createUser($roleName);
        $code = $this->approve($user, ApiTokenScope::cases());

        // Act
        $response = $this->exchangeCode($code);

        // Assert
        $response->assertOk();
        $this->assertSame($expectedScopes, $this->activeTokenScopes($user));
        $response->assertJsonPath('scope', implode(' ', $expectedScopes));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function authorize_givenRole_listsTheScopesAvailableToIt_dataProvider(): array
    {
        $withoutRole = [ApiTokenScope::RoutesRead->value, ApiTokenScope::RoutesWrite->value, ApiTokenScope::CombatLogWrite->value];
        $everyScope  = array_column(ApiTokenScope::cases(), 'value');

        return [
            'user'          => [Role::ROLE_USER, $withoutRole],
            'internal team' => [Role::ROLE_INTERNAL_TEAM, $withoutRole],
            'admin'         => [Role::ROLE_ADMIN, $everyScope],
            'ai agent'      => [Role::ROLE_AI_AGENT, $everyScope],
        ];
    }

    #[Test]
    public function authorize_givenNoRequestedScopeIsAvailable_redirectsToTheClientWithInvalidScope(): void
    {
        // Arrange
        $user = $this->createUser();

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl([ApiTokenScope::Admin]));

        // Assert
        $response->assertRedirect();
        $this->assertStringStartsWith(self::REDIRECT_URI, (string)$response->headers->get('Location'));
        $query = $this->redirectQuery($response);
        $this->assertSame('invalid_scope', $query['error'] ?? null);
        $this->assertSame('oauth-test-state', $query['state'] ?? null);
        $this->assertNull(session('authRequest'));
    }

    #[Test]
    #[DataProvider('authorize_givenWildcardScope_redirectsToTheClientWithInvalidScope_dataProvider')]
    public function authorize_givenWildcardScope_redirectsToTheClientWithInvalidScope(string $roleName): void
    {
        // Arrange
        $user = $this->createUser($roleName);

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl(['*']));

        // Assert
        $response->assertRedirect();
        $this->assertStringStartsWith(self::REDIRECT_URI, (string)$response->headers->get('Location'));
        $this->assertSame('invalid_scope', $this->redirectQuery($response)['error'] ?? null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function authorize_givenWildcardScope_redirectsToTheClientWithInvalidScope_dataProvider(): array
    {
        return [
            'user'  => [Role::ROLE_USER],
            'admin' => [Role::ROLE_ADMIN],
        ];
    }

    #[Test]
    public function token_givenConsentWithoutARequestedScope_carriesNoScopeAndStatesNone(): void
    {
        // Arrange
        $user = $this->createUser();
        $code = $this->approve($user, []);

        // Act
        $response = $this->exchangeCode($code);

        // Assert
        $response->assertOk();
        $this->assertSame([], $this->activeTokenScopes($user));
        $response->assertJsonMissingPath('scope');
    }

    #[Test]
    public function authorize_givenActiveTokenWithEveryAvailableScope_skipsTheConsentPage(): void
    {
        // Arrange
        $user   = $this->createUser();
        $scopes = [ApiTokenScope::RoutesRead, ApiTokenScope::Admin];
        $this->exchangeCode($this->approve($user, $scopes))->assertOk();

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl($scopes));

        // Assert
        $response->assertRedirect();
        $this->assertArrayHasKey('code', $this->redirectQuery($response));
    }

    #[Test]
    public function authorize_givenRoleGainedAfterTheActiveToken_asksForConsentAgain(): void
    {
        // Arrange - the active token does not carry the scope the new role makes available
        $user   = $this->createUser();
        $scopes = [ApiTokenScope::RoutesRead, ApiTokenScope::Admin];
        $this->exchangeCode($this->approve($user, $scopes))->assertOk();
        $user->addRole($this->role(Role::ROLE_ADMIN));

        // Act
        $response = $this->actingAs($user)->get($this->authorizeUrl($scopes));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('<code class="small">%s</code>', ApiTokenScope::Admin->value), false);
    }

    #[Test]
    public function token_givenRoleGainedAfterConsent_carriesOnlyTheScopesTheUserApproved(): void
    {
        // Arrange
        $user = $this->createUser();
        $code = $this->approve($user, [ApiTokenScope::RoutesRead, ApiTokenScope::Admin]);
        $user->addRole($this->role(Role::ROLE_ADMIN));

        // Act
        $response = $this->exchangeCode($code);

        // Assert
        $response->assertOk();
        $this->assertSame([ApiTokenScope::RoutesRead->value], $this->activeTokenScopes($user));
    }

    #[Test]
    public function token_givenRoleLostAfterConsent_carriesTheScopesStillAvailable(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_ADMIN);
        $code = $this->approve($user, [ApiTokenScope::RoutesRead, ApiTokenScope::Admin]);
        $user->removeRole($this->role(Role::ROLE_ADMIN));

        // Act
        $response = $this->exchangeCode($code);

        // Assert
        $response->assertOk();
        $this->assertSame([ApiTokenScope::RoutesRead->value], $this->activeTokenScopes($user));
    }

    /**
     * @param list<string> $expectedScopes
     */
    #[Test]
    #[DataProvider('token_givenRefresh_carriesTheScopesOfTheCurrentRole_dataProvider')]
    public function token_givenRefresh_carriesTheScopesOfTheCurrentRole(bool $keepsRole, array $expectedScopes): void
    {
        // Arrange
        $user         = $this->createUser(Role::ROLE_ADMIN);
        $refreshToken = $this->exchangeCode($this->approve($user, [ApiTokenScope::RoutesRead, ApiTokenScope::Admin]))->json('refresh_token');
        if (!$keepsRole) {
            $user->removeRole($this->role(Role::ROLE_ADMIN));
        }

        // Act
        $response = $this->refresh($refreshToken);

        // Assert
        $response->assertOk();
        $this->assertSame($expectedScopes, $this->activeTokenScopes($user));
        $response->assertJsonPath('scope', implode(' ', $expectedScopes));
    }

    /**
     * @return array<string, array{bool, list<string>}>
     */
    public static function token_givenRefresh_carriesTheScopesOfTheCurrentRole_dataProvider(): array
    {
        return [
            'role kept' => [true, [ApiTokenScope::RoutesRead->value, ApiTokenScope::Admin->value]],
            'role lost' => [false, [ApiTokenScope::RoutesRead->value]],
        ];
    }

    #[Test]
    public function token_givenRefreshWithNoScopeLeft_returnsInvalidScope(): void
    {
        // Arrange
        $user         = $this->createUser(Role::ROLE_ADMIN);
        $refreshToken = $this->exchangeCode($this->approve($user, [ApiTokenScope::Admin]))->json('refresh_token');
        $user->removeRole($this->role(Role::ROLE_ADMIN));

        // Act
        $response = $this->refresh($refreshToken);

        // Assert
        $response->assertStatus(StatusCode::BAD_REQUEST);
        $response->assertJsonPath('error', 'invalid_scope');
        $this->assertSame(1, Passport::token()->newQuery()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function token_givenClientCredentials_carriesOnlyTheScopesAvailableWithoutAUser(): void
    {
        // Arrange
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('OAuth client credentials test client');

        try {
            // Act
            $response = $this->clientCredentialsToken($client, sprintf('%s %s', ApiTokenScope::RoutesRead->value, ApiTokenScope::Admin->value));

            // Assert
            $response->assertOk();
            $this->assertSame([ApiTokenScope::RoutesRead->value], Passport::token()->newQuery()->where('client_id', $client->getKey())->sole()->scopes);
        } finally {
            Passport::token()->newQuery()->where('client_id', $client->getKey())->delete();
            $client->delete();
        }
    }

    #[Test]
    public function token_givenClientCredentialsWithTheWildcardScope_returnsInvalidScope(): void
    {
        // Arrange
        $client = app(ClientRepository::class)->createClientCredentialsGrantClient('OAuth client credentials test client');

        try {
            // Act
            $response = $this->clientCredentialsToken($client, '*');

            // Assert
            $response->assertStatus(StatusCode::BAD_REQUEST);
            $response->assertJsonPath('error', 'invalid_scope');
        } finally {
            Passport::token()->newQuery()->where('client_id', $client->getKey())->delete();
            $client->delete();
        }
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $expectedScopes
     */
    #[Test]
    #[DataProvider('createToken_givenRole_carriesTheScopesAvailableToIt_dataProvider')]
    public function createToken_givenRole_carriesTheScopesAvailableToIt(string $roleName, array $scopes, array $expectedScopes): void
    {
        // Arrange
        $user = $this->createUser($roleName);

        // Act
        $user->createToken('OAuth personal token', $scopes);

        // Assert
        $this->assertSame($expectedScopes, $this->activeTokenScopes($user));
    }

    /**
     * @return array<string, array{string, list<string>, list<string>}>
     */
    public static function createToken_givenRole_carriesTheScopesAvailableToIt_dataProvider(): array
    {
        $scopes = [ApiTokenScope::RoutesRead->value, ApiTokenScope::Admin->value];

        return [
            'user'                => [Role::ROLE_USER, $scopes, [ApiTokenScope::RoutesRead->value]],
            'user, combat log'    => [Role::ROLE_USER, [ApiTokenScope::CombatLogRead->value, ApiTokenScope::CombatLogWrite->value], [ApiTokenScope::CombatLogWrite->value]],
            'user, wildcard'      => [Role::ROLE_USER, [ApiTokenScope::RoutesRead->value, '*'], [ApiTokenScope::RoutesRead->value]],
            'user without scopes' => [Role::ROLE_USER, [], []],
            'admin'               => [Role::ROLE_ADMIN, $scopes, $scopes],
            'admin, wildcard'     => [Role::ROLE_ADMIN, ['*'], ['*']],
        ];
    }

    #[Test]
    public function token_givenSelfRegisteredMcpClientOfAPlainUser_carriesBothRouteScopesAndKeepsThemOnRefresh(): void
    {
        // Arrange
        $user         = $this->createUser();
        $redirectUri  = 'https://claude.ai/api/mcp/auth_callback';
        $registration = $this->postJson(route('mcp.oauth.register'), [
            'client_name'   => 'OAuth MCP test client',
            'redirect_uris' => [$redirectUri],
        ]);
        $clientId = $registration->json('client_id');

        try {
            $codeVerifier = Str::random(64);
            $consentPage  = $this->actingAs($user)->get(route('passport.authorizations.authorize', [
                'client_id'             => $clientId,
                'redirect_uri'          => $redirectUri,
                'response_type'         => 'code',
                'scope'                 => $registration->json('scope'),
                'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '='),
                'code_challenge_method' => 'S256',
            ]));
            $approval = $this->post(route('passport.authorizations.approve'), ['auth_token' => session('authToken')]);

            // Act
            $tokenResponse = $this->postJson(route('passport.token'), [
                'grant_type'    => 'authorization_code',
                'client_id'     => $clientId,
                'redirect_uri'  => $redirectUri,
                'code'          => $this->redirectQuery($approval)['code'] ?? null,
                'code_verifier' => $codeVerifier,
            ]);
            $issuedScopes    = $this->activeTokenScopes($user);
            $refreshResponse = $this->postJson(route('passport.token'), [
                'grant_type'    => 'refresh_token',
                'client_id'     => $clientId,
                'refresh_token' => $tokenResponse->json('refresh_token'),
            ]);

            // Assert
            $consentPage->assertOk();
            $tokenResponse->assertOk();
            $this->assertSame(ApiTokenScope::mcpScopes(), $issuedScopes);
            $tokenResponse->assertJsonPath('scope', 'routes:read routes:write');
            $refreshResponse->assertOk();
            $this->assertSame(ApiTokenScope::mcpScopes(), $this->activeTokenScopes($user));
            $refreshResponse->assertJsonPath('scope', 'routes:read routes:write');
        } finally {
            Client::query()->whereKey($clientId)->delete();
        }
    }

    /**
     * @param list<ApiTokenScope|string> $scopes
     */
    private function authorizeUrl(array $scopes = [ApiTokenScope::RoutesRead]): string
    {
        $scopeIds = array_map(
            static fn(ApiTokenScope|string $scope): string => $scope instanceof ApiTokenScope ? $scope->value : $scope,
            $scopes,
        );

        return route('passport.authorizations.authorize', [
            'client_id'     => $this->client?->getKey(),
            'redirect_uri'  => self::REDIRECT_URI,
            'response_type' => 'code',
            'state'         => 'oauth-test-state',
            ...($scopeIds === [] ? [] : ['scope' => implode(' ', $scopeIds)]),
        ]);
    }

    /**
     * Opens the consent page and approves it.
     *
     * @param list<ApiTokenScope|string> $scopes
     */
    private function approve(User $user, array $scopes): string
    {
        $this->actingAs($user)->get($this->authorizeUrl($scopes))->assertOk();
        $response = $this->post(route('passport.authorizations.approve'), ['auth_token' => session('authToken')]);

        return $this->redirectQuery($response)['code'];
    }

    /**
     * @return TestResponse<Response>
     */
    private function exchangeCode(string $code): TestResponse
    {
        return $this->postJson(route('passport.token'), [
            'grant_type'    => 'authorization_code',
            'client_id'     => $this->client?->getKey(),
            'client_secret' => $this->client?->plainSecret,
            'redirect_uri'  => self::REDIRECT_URI,
            'code'          => $code,
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function refresh(string $refreshToken): TestResponse
    {
        return $this->postJson(route('passport.token'), [
            'grant_type'    => 'refresh_token',
            'client_id'     => $this->client?->getKey(),
            'client_secret' => $this->client?->plainSecret,
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function clientCredentialsToken(Client $client, string $scope): TestResponse
    {
        return $this->postJson(route('passport.token'), [
            'grant_type'    => 'client_credentials',
            'client_id'     => $client->getKey(),
            'client_secret' => $client->plainSecret,
            'scope'         => $scope,
        ]);
    }

    /**
     * @param TestResponse<Response> $response
     *
     * @return array<int|string, mixed>
     */
    private function redirectQuery(TestResponse $response): array
    {
        parse_str((string)parse_url((string)$response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * @return array<int, string>|null
     */
    private function activeTokenScopes(User $user): ?array
    {
        return Passport::token()->newQuery()->where('user_id', $user->id)->where('revoked', false)->sole()->scopes;
    }

    private function createUser(string $roleName = Role::ROLE_USER): User
    {
        $user = User::factory()->create();
        $user->addRole($this->role($roleName));

        $this->createdUsers[] = $user;

        return $user;
    }

    private function role(string $name): Role
    {
        return Role::query()->where('name', $name)->firstOrFail();
    }
}
