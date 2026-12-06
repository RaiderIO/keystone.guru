<?php

namespace Tests\Feature\Controller;

use App\Features\ApiTokens;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('ApiAuthentication')]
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
            Feature::for($user)->forget(ApiTokens::class);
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
        $user = $this->createUser(Role::ROLE_USER, featureActive: true);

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
        $user = $this->createUser(Role::ROLE_USER, featureActive: true);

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
        $user = $this->createUser(Role::ROLE_ADMIN, featureActive: true);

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
    public function store_givenFeatureInactive_createsNoToken(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER, featureActive: false);

        // Act
        $response = $this->actingAs($user)->post(route('profile.apitoken.store'), [
            'name'   => 'My script',
            'scopes' => [ApiTokenScope::RoutesRead->value],
        ]);

        // Assert
        $response->assertStatus(StatusCode::NOT_FOUND);
        $this->assertSame(0, Passport::token()->newQuery()->where('user_id', $user->id)->count());
    }

    #[Test]
    public function destroy_givenOwnToken_revokesIt(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_USER, featureActive: true);
        $token = $user->createToken('mine', [ApiTokenScope::RoutesRead->value])->getToken();
        self::assertNotNull($token);

        // Act
        $response = $this->actingAs($user)->delete(route('profile.apitoken.destroy', ['tokenId' => $token->id]));

        // Assert
        $response->assertRedirect();
        $this->assertTrue((bool)self::freshModel($token)->revoked);
    }

    #[Test]
    public function destroy_givenOwnTokenWithFeatureInactive_revokesIt(): void
    {
        // Arrange - a grant that outlived the feature being switched off for its owner
        $user  = $this->createUser(Role::ROLE_USER, featureActive: false);
        $token = $user->createToken('granted earlier', [ApiTokenScope::RoutesRead->value])->getToken();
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
        $user  = $this->createUser(Role::ROLE_USER, featureActive: true);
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
        $owner    = $this->createUser(Role::ROLE_USER, featureActive: true);
        $attacker = $this->createUser(Role::ROLE_USER, featureActive: true);
        $token    = $owner->createToken('theirs', [ApiTokenScope::RoutesRead->value])->getToken();
        self::assertNotNull($token);

        // Act
        $response = $this->actingAs($attacker)->delete(route('profile.apitoken.destroy', ['tokenId' => $token->id]));

        // Assert
        $response->assertStatus(StatusCode::NOT_FOUND);
        $this->assertFalse((bool)self::freshModel($token)->revoked);
    }

    #[Test]
    public function edit_givenFeatureActive_listsActiveTokens(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER, featureActive: true);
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
    public function edit_givenFeatureInactiveWithLiveToken_listsItWithoutTheCreateForm(): void
    {
        // Arrange
        $user = $this->createUser(Role::ROLE_USER, featureActive: false);
        $user->createToken('granted earlier', [ApiTokenScope::RoutesRead->value]);

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee('id="api-tokens"', false);
        $response->assertSee('granted earlier');
        $response->assertDontSee('id="api_token_name"', false);
    }

    #[Test]
    public function edit_givenFeatureInactiveWithoutTokens_hidesTheTab(): void
    {
        // Arrange - the negative counterpart of the live-token case
        $user = $this->createUser(Role::ROLE_USER, featureActive: false);

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertDontSee('id="api-tokens"', false);
    }

    #[Test]
    public function edit_givenFeatureActiveWithoutTokens_showsTheCreateForm(): void
    {
        // Arrange - positive control for the hidden create form
        $user = $this->createUser(Role::ROLE_USER, featureActive: true);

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
        $user       = $this->createUser(Role::ROLE_USER, featureActive: true);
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

    private function createUser(string $roleName, bool $featureActive): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        $this->createdUsers[] = $user;

        if ($featureActive) {
            Feature::for($user)->activate(ApiTokens::class);
        } else {
            Feature::for($user)->deactivate(ApiTokens::class);
        }

        return $user;
    }
}
