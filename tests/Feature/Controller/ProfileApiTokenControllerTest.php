<?php

namespace Tests\Feature\Controller;

use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('ApiAuthentication')]
#[Group(Tier::FULL)]
final class ProfileApiTokenControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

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
    public function store_givenValidScopes_createsTokenAndFlashesItOnce(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER);

        // Act
        $response = $this->actingAs($user)->post(route('profile.apitoken.store'), [
            'name'   => 'My script',
            'scopes' => [ApiTokenScope::RoutesRead->value],
        ]);

        // Assert
        $response->assertRedirect();
        $response->assertSessionHas('api_token_plain_text');
        $token = Passport::token()->newQuery()->where('user_id', $user->id)->sole();
        $this->assertSame('My script', $token->name);
        $this->assertSame([ApiTokenScope::RoutesRead->value], $token->scopes);
    }

    #[Test]
    public function store_givenAdminScopeAsNonAdmin_failsValidation(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER);

        // Act
        $response = $this->actingAs($user)->post(route('profile.apitoken.store'), [
            'name'   => 'My script',
            'scopes' => [ApiTokenScope::Admin->value],
        ]);

        // Assert
        $response->assertSessionHasErrors(['scopes.0']);
        $this->assertSame(0, Passport::token()->newQuery()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function store_givenAdminScopeAsAdmin_createsToken(): void
    {
        // Arrange - positive control for the non-admin case
        $user = $this->createUser(Role::ROLE_ADMIN);

        // Act
        $response = $this->actingAs($user)->post(route('profile.apitoken.store'), [
            'name'   => 'Admin script',
            'scopes' => [ApiTokenScope::Admin->value],
        ]);

        // Assert
        $response->assertSessionHasNoErrors();
        $this->assertSame(1, Passport::token()->newQuery()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function store_givenGuest_redirectsToLoginAndCreatesNoToken(): void
    {
        // Arrange
        $tokenCountBefore = Passport::token()->newQuery()->count();

        // Act
        $response = $this->post(route('profile.apitoken.store'), [
            'name'   => 'My script',
            'scopes' => [ApiTokenScope::RoutesRead->value],
        ]);

        // Assert
        $response->assertRedirect(route('login'));
        $this->assertSame($tokenCountBefore, Passport::token()->newQuery()->count());
    }

    #[Test]
    public function destroy_givenOwnToken_revokesIt(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $user->createToken('mine', [ApiTokenScope::RoutesRead->value])->getToken();
        self::assertNotNull($token);

        // Act
        $response = $this->actingAs($user)->delete(route('profile.apitoken.destroy', ['tokenId' => $token->id]));

        // Assert
        $response->assertRedirect();
        $this->assertTrue((bool)self::freshModel($token)->revoked);
    }

    #[Test]
    public function destroy_givenRefreshTokenRevocationFails_leavesTheAccessTokenListed(): void
    {
        // Arrange - a refresh token table that cannot be written, so the second of the two revocations fails
        $user  = $this->createUser(Role::ROLE_USER);
        $token = $user->createToken('mine', [ApiTokenScope::RoutesRead->value])->getToken();
        self::assertNotNull($token);
        $unwritableRefreshes = new class extends RefreshToken {
            protected $table = 'oauth_refresh_tokens_that_do_not_exist';
        };
        Passport::useRefreshTokenModel($unwritableRefreshes::class);

        try {
            // Act
            $response = $this->actingAs($user)->delete(route('profile.apitoken.destroy', ['tokenId' => $token->id]));

            // Assert - still listed, so the user can retry revoking it
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertFalse((bool)self::freshModel($token)->revoked);
        } finally {
            Passport::useRefreshTokenModel(RefreshToken::class);
        }
    }

    #[Test]
    public function destroy_givenSomeoneElsesToken_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $owner    = $this->createUser(Role::ROLE_USER);
        $attacker = $this->createUser(Role::ROLE_USER);
        $token    = $owner->createToken('theirs', [ApiTokenScope::RoutesRead->value])->getToken();
        self::assertNotNull($token);

        // Act
        $response = $this->actingAs($attacker)->delete(route('profile.apitoken.destroy', ['tokenId' => $token->id]));

        // Assert
        $response->assertStatus(StatusCode::NOT_FOUND);
        $this->assertFalse((bool)self::freshModel($token)->revoked);
    }

    #[Test]
    public function edit_givenPlainUser_listsActiveTokens(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER);
        $user->createToken('listed token', [ApiTokenScope::RoutesRead->value]);
        $user->createToken('revoked token', [ApiTokenScope::RoutesRead->value])->getToken()?->revoke();

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee('listed token');
        $response->assertDontSee('revoked token');
        // Escaped on output, so the placeholder reaches the page instead of being parsed as a tag
        $response->assertSee('Authorization: Bearer <token>');
    }

    #[Test]
    public function edit_givenPlainUserWithoutTokens_showsTheTabAndTheCreateForm(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER);

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee('id="api-tokens"', false);
        $response->assertSee('id="api_token_name"', false);
    }

    #[Test]
    public function edit_givenExpiredAccessTokenWithLiveRefreshToken_listsItForRevocation(): void
    {
        // Arrange - an OAuth grant whose access token expired but whose refresh token can still mint new ones, next
        // to an expired one that cannot
        $user       = $this->createUser(Role::ROLE_USER);
        $refreshing = $user->createToken('refreshable grant', [ApiTokenScope::RoutesRead->value])->getToken();
        $dead       = $user->createToken('dead grant', [ApiTokenScope::RoutesRead->value])->getToken();
        Passport::token()->newQuery()->whereKey([$refreshing?->id, $dead?->id])->update(['expires_at' => now()->subHour()]);
        Passport::refreshToken()->newQuery()->forceCreate([
            'id'              => Str::random(80),
            'access_token_id' => $refreshing?->id,
            'revoked'         => false,
            'expires_at'      => now()->addDays(30),
        ]);

        try {
            // Act
            $response = $this->actingAs($user)->get(route('profile.edit'));

            // Assert
            $response->assertOk();
            $response->assertSee('refreshable grant');
            $response->assertDontSee('dead grant');
        } finally {
            Passport::refreshToken()->newQuery()->where('access_token_id', $refreshing?->id)->delete();
        }
    }

    private function createUser(string $roleName): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        $this->createdUsers[] = $user;

        return $user;
    }
}
