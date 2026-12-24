<?php

namespace Tests\Feature\Http;

use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionCombatLogBatch;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * API v1 accepts OAuth bearer tokens, scoped per route group, and keeps accepting the deprecated Basic
 * authentication - with Deprecation/Sunset headers - until its sunset.
 */
#[Group('Api')]
#[Group('ApiAuthentication')]
#[Group(Tier::FULL)]
final class ApiAuthenticationTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string PASSWORD = 'a-password-for-this-test';

    /** @var array<int, User> */
    private array $createdUsers = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->usePassportKeys();
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->createdUsers as $user) {
            Passport::token()->newQuery()->where('user_id', $user->id)->delete();
            $user->syncRoles([]);
            $user->delete();
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    #[Test]
    public function handle_givenValidBearerTokenOfAnAdmin_passesTheAdminRoleGate(): void
    {
        // Arrange - the role gate behind the token only passes if the token resolved to its owner
        $admin = $this->createUser(Role::ROLE_ADMIN);
        $token = $admin->createToken('test', [ApiTokenScope::Admin->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.patreon.sync_runs'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::OK);
        $this->assertFalse($response->headers->has('Deprecation'));
    }

    #[Test]
    public function handle_givenValidBearerTokenOfANonAdmin_failsTheAdminRoleGate(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $this->createTokenAsFormerAdmin($user, [ApiTokenScope::Admin->value]);

        // Act
        $response = $this->getJson(route('api.v1.patreon.sync_runs'), $this->bearer($token));

        // Assert - the scope alone never grants admin access
        $response->assertStatus(StatusCode::FORBIDDEN);
    }

    #[Test]
    public function handle_givenGarbageBearerToken_returnsUnauthorized(): void
    {
        // Arrange
        $token = 'not-a-real-token';

        // Act
        $response = $this->getJson(route('api.v1.combatlog.dungeon.index'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::UNAUTHORIZED);
    }

    #[Test]
    public function handle_givenRevokedBearerToken_returnsUnauthorized(): void
    {
        // Arrange
        $user   = $this->createUser(Role::ROLE_USER);
        $result = $user->createToken('test', [ApiTokenScope::RoutesRead->value]);
        $result->getToken()?->revoke();

        // Act
        $response = $this->getJson(route('api.v1.combatlog.dungeon.index'), $this->bearer($result->accessToken));

        // Assert
        $response->assertStatus(StatusCode::UNAUTHORIZED);
    }

    #[Test]
    public function handle_givenValidBearerToken_authenticates(): void
    {
        // Arrange - positive control for the revoked/garbage cases on the same endpoint
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $user->createToken('test', [ApiTokenScope::RoutesRead->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.combatlog.dungeon.index'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::OK);
    }

    #[Test]
    public function apiScope_givenAdminTokenWithoutTheAdminScope_returnsForbidden(): void
    {
        // Arrange - an admin passes the role gate, so only the missing scope can refuse this
        $admin = $this->createUser(Role::ROLE_ADMIN);
        $token = $admin->createToken('test', [ApiTokenScope::RoutesRead->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.patreon.sync_runs'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    #[Test]
    public function apiScope_givenAdminTokenWithoutTheAdminScopeOnWalkGraphs_returnsForbidden(): void
    {
        // Arrange - an admin passes the role gate, so only the missing scope can refuse this
        $admin = $this->createUser(Role::ROLE_ADMIN);
        $token = $admin->createToken('test', [ApiTokenScope::CombatLogRead->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.walkgraphs.index'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    #[Test]
    public function apiScope_givenAdminTokenWithTheAdminScopeOnWalkGraphs_returnsOk(): void
    {
        // Arrange - positive control for the missing-scope case on the same endpoint
        $admin = $this->createUser(Role::ROLE_ADMIN);
        $token = $admin->createToken('test', [ApiTokenScope::Admin->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.walkgraphs.index'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::OK);
    }

    #[Test]
    public function apiScope_givenWriteOnlyTokenOnARouteReadEndpoint_isNotRefusedForTheScope(): void
    {
        // Arrange - the route read groups accept either routes scope, so a write-only token can reach the
        // thumbnail endpoint nested under them
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $user->createToken('test', [ApiTokenScope::RoutesWrite->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.route.index'), $this->bearer($token));

        // Assert
        $this->assertNotSame(StatusCode::FORBIDDEN, $response->getStatusCode(), $response->content());
        $this->assertNotSame(StatusCode::UNAUTHORIZED, $response->getStatusCode(), $response->content());
    }

    #[Test]
    public function apiScope_givenCombatLogOnlyTokenOnARouteReadEndpoint_returnsForbidden(): void
    {
        // Arrange - the negative counterpart of the write-only case on the same endpoint
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $user->createToken('test', [ApiTokenScope::CombatLogWrite->value])->accessToken;

        // Act
        $response = $this->getJson(route('api.v1.route.index'), $this->bearer($token));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
    }

    #[Test]
    public function apiScope_givenRoutesReadTokenOfTheOwnerOnLiveSessionEvents_returnsForbidden(): void
    {
        // Arrange - the owner passes the ingest policy, so only the missing scope can refuse this
        $user        = $this->createUser(Role::ROLE_USER);
        $token       = $user->createToken('test', [ApiTokenScope::RoutesRead->value])->accessToken;
        $liveSession = LiveSession::factory()->create(['user_id' => $user->id]);

        try {
            // Act
            $response = $this->postJson(
                route('api.v1.combatlog.livesession.events.store', ['liveSession' => $liveSession->public_key]),
                ['lines' => ['6/1 12:00:00.000  SPELL_CAST_START,Player-1-000']],
                $this->bearer($token),
            );

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::CombatLogWrite->value])]);
            $this->assertSame(0, LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->count());
        } finally {
            LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->delete();
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    public function apiScope_givenCombatLogWriteTokenOfTheOwnerOnLiveSessionEvents_returnsOk(): void
    {
        // Arrange - positive control for the missing-scope case on the same endpoint
        Queue::fake();
        $user        = $this->createUser(Role::ROLE_USER);
        $token       = $user->createToken('test', [ApiTokenScope::CombatLogWrite->value])->accessToken;
        $liveSession = LiveSession::factory()->create(['user_id' => $user->id]);

        try {
            // Act
            $response = $this->postJson(
                route('api.v1.combatlog.livesession.events.store', ['liveSession' => $liveSession->public_key]),
                ['lines' => ['6/1 12:00:00.000  SPELL_CAST_START,Player-1-000']],
                $this->bearer($token),
            );

            // Assert
            $response->assertOk();
            $this->assertSame(1, LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->count());
        } finally {
            LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->delete();
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    public function handle_givenValidBasicCredentials_authenticatesWithDeprecationHeaders(): void
    {
        // Arrange - Basic auth predates scopes, so it keeps full access to a scoped admin endpoint
        $admin = $this->createUser(Role::ROLE_ADMIN);

        // Act
        $response = $this->getJson(route('api.v1.patreon.sync_runs'), [
            'Authorization' => sprintf('Basic %s', base64_encode(sprintf('%s:%s', $admin->email, self::PASSWORD))),
        ]);

        // Assert
        $response->assertStatus(StatusCode::OK);
        $this->assertTrue($response->headers->has('Deprecation'));
        $this->assertSame(
            'Tue, 01 Jun 2027 00:00:00 GMT',
            $response->headers->get('Sunset'),
        );
    }

    #[Test]
    public function handle_givenWrongBasicPassword_returnsUnauthorized(): void
    {
        // Arrange
        $admin = $this->createUser(Role::ROLE_ADMIN);

        // Act
        $response = $this->getJson(route('api.v1.patreon.sync_runs'), [
            'Authorization' => sprintf('Basic %s', base64_encode(sprintf('%s:%s', $admin->email, 'wrong-password'))),
        ]);

        // Assert
        $response->assertStatus(StatusCode::UNAUTHORIZED);
    }

    private function createUser(string $roleName): User
    {
        $user = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        $this->createdUsers[] = $user;

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function bearer(string $token): array
    {
        return ['Authorization' => sprintf('Bearer %s', $token)];
    }
}
