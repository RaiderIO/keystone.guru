<?php

namespace Tests\Feature\Controller;

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Service\Patreon\Dtos\LinkToUserIdResult;
use App\Service\Patreon\PatreonClient;
use App\Service\Patreon\PatreonServiceInterface;
use Closure;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Patreon')]
#[Group(Tier::FULL)]
final class PatreonControllerTest extends PublicTestCase
{
    use StallsHttpConnections;

    private const array TOKENS = [
        'scope'         => 'identity',
        'access_token'  => 'access-token',
        'refresh_token' => 'refresh-token',
        'expires_in'    => 3600,
    ];

    #[Test]
    public function link_givenNoCodeParameter_redirectsWithCancelledFlashAndDoesNotThrow(): void
    {
        // Arrange - Patreon omits `code` when the user denies the authorization prompt
        $user  = User::findOrFail(1);
        $state = 'test-csrf-token';

        // Act
        $response = $this->actingAs($user)
            ->withSession(['_token' => $state])
            ->get('/patreon-link?state=' . $state);

        // Assert
        $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
        $response->assertSessionHas('warning', __('controller.patreon.flash.link_cancelled'));
    }

    #[Test]
    public function link_givenBlankCodeParameter_redirectsWithCancelledFlash(): void
    {
        // Arrange
        $user  = User::findOrFail(1);
        $state = 'test-csrf-token';

        // Act
        $response = $this->actingAs($user)
            ->withSession(['_token' => $state])
            ->get('/patreon-link?state=' . $state . '&code=');

        // Assert
        $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
        $response->assertSessionHas('warning', __('controller.patreon.flash.link_cancelled'));
    }

    #[Test]
    public function link_givenStateNotMatchingSessionToken_redirectsWithSessionExpiredFlashWithoutLinking(): void
    {
        // Arrange
        $user = User::findOrFail(1);

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->expects($this->never())->method('linkToUserAccount');
        app()->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $response = $this->actingAs($user)
            ->withSession(['_token' => 'test-csrf-token'])
            ->get('/patreon-link?state=some-other-token&code=some-code');

        // Assert
        $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
        $response->assertSessionHas('warning', __('controller.patreon.flash.session_expired'));
    }

    #[Test]
    #[DataProvider('link_givenCodeAndMatchingState_linksUserAndFlashesTheResult_dataProvider')]
    public function link_givenCodeAndMatchingState_linksUserAndFlashesTheResult(
        LinkToUserIdResult $linkResult,
        string             $expectedFlashKey,
        string             $expectedTranslationKey,
    ): void {
        // Arrange
        $user  = User::findOrFail(1);
        $state = 'test-csrf-token';

        $patreonService = $this->createMockPublic(PatreonServiceInterface::class);
        $patreonService->expects($this->once())
            ->method('linkToUserAccount')
            ->with(
                $this->callback(static fn(User $linkedUser): bool => $linkedUser->id === $user->id),
                'some-code',
                route('patreon.link'),
            )
            ->willReturn($linkResult);
        app()->instance(PatreonServiceInterface::class, $patreonService);

        // Act
        $response = $this->actingAs($user)
            ->withSession(['_token' => $state])
            ->get('/patreon-link?state=' . $state . '&code=some-code');

        // Assert
        $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
        $this->assertTrue(Lang::has($expectedTranslationKey));
        $response->assertSessionHas($expectedFlashKey, __($expectedTranslationKey));
    }

    /**
     * @param array<string, mixed>|null $tokens The token response, null when Patreon's answer was not JSON.
     */
    #[Test]
    #[DataProvider('patreonErrorStatusProvider')]
    public function link_givenAnErrorStatusFromPatreon_redirectsWithThePatreonErrorFlash(?array $tokens, string|false $identityBody): void
    {
        // Arrange
        $user  = User::factory()->create();
        $state = 'test-csrf-token';
        $user->addRole(Role::ROLE_USER);

        $this->fakePatreon($tokens, static fn(): string|false => $identityBody);

        try {
            // Act
            $response = $this->actingAs($user)
                ->withSession(['_token' => $state])
                ->get('/patreon-link?state=' . $state . '&code=some-code');

            // Assert
            $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
            $response->assertSessionHas('warning', __('controller.patreon.flash.patreon_error_occurred'));
            $this->assertSame(0, PatreonUserLink::query()->where('user_id', $user->id)->count());
        } finally {
            $this->deleteUserWithPatreonLink($user);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string|false}>
     */
    public static function patreonErrorStatusProvider(): array
    {
        return [
            'token request: html page'      => [null, ''],
            'token request: json errors'    => [['errors' => [['detail' => 'Unavailable']]], ''],
            'token request: invalid client' => [['error' => 'invalid_client'], ''],
            'identity request: html page'   => [self::TOKENS, '<html><body>502 Bad Gateway</body></html>'],
            'identity request: json errors' => [self::TOKENS, '{"errors":[{"detail":"Unauthorized"}]}'],
            'identity request: no answer'   => [self::TOKENS, false],
        ];
    }

    #[Test]
    public function link_givenPatreonDoesNotAnswer_keepsTheExistingLinkAndRedirectsWithThePatreonErrorFlash(): void
    {
        // Arrange
        $user  = null;
        $state = 'test-csrf-token';
        config([
            'keystoneguru.patreon.oauth.token_url' => $this->openStalledServer(),
            'keystoneguru.patreon.api_url'         => $this->openStalledServer(),
            'keystoneguru.patreon.timeout'         => 0.3,
        ]);

        try {
            $user = $this->createUserWithPatreonLink();

            // Act
            $response = $this->actingAs($user)
                ->withSession(['_token' => $state])
                ->get(sprintf('/patreon-link?state=%s&code=some-code', $state));

            // Assert
            $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
            $response->assertSessionHas('warning', __('controller.patreon.flash.patreon_error_occurred'));
            $this->assertSame(1, $this->countStalledConnections());
            $this->assertSame(
                [$user->patreon_user_link_id],
                PatreonUserLink::query()->where('user_id', $user->id)->pluck('id')->all(),
            );
        } finally {
            $this->deleteUserWithPatreonLink($user);
        }
    }

    /**
     * @param array<string, mixed>|string|false|null $benefitsAnswer The client hands over the raw body for an error status, null for an answer that is not JSON and false for no answer
     * @param array<string, mixed>|string|false|null $tiersAnswer
     */
    #[Test]
    #[DataProvider('campaignNotLoadedProvider')]
    public function link_givenACampaignThatDoesNotLoad_redirectsWithTheMatchingFlash(
        array|string|false|null $benefitsAnswer,
        array|string|false|null $tiersAnswer,
        string                  $expectedTranslationKey,
        int                     $expectedCampaignRequests,
    ): void {
        // Arrange
        $user           = null;
        $adminLink      = null;
        $admin          = User::findOrFail(1);
        $previousLinkId = $admin->patreon_user_link_id;
        $state          = 'test-csrf-token';
        config(['keystoneguru.patreon.campaign_id' => 2102279]);

        $identity = [
            'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => 'patreoncontrollertest@keystone.guru', 'is_email_verified' => true]],
            'included' => [[
                'id'            => 'our-member',
                'type'          => 'member',
                'attributes'    => [],
                'relationships' => ['campaign' => ['data' => ['id' => '2102279', 'type' => 'campaign']]],
            ]],
        ];
        $campaignAnswers = [$benefitsAnswer, $tiersAnswer];
        $this->fakePatreon(self::TOKENS, static function (string $suffix) use ($identity, &$campaignAnswers): array|string|false|null {
            return str_starts_with($suffix, 'identity') ? $identity : array_shift($campaignAnswers);
        });

        try {
            $user = User::factory()->create();
            $user->addRole(Role::ROLE_USER);
            $adminLink = PatreonUserLink::factory()->create(['user_id' => $admin->id, 'expires_at' => now()->addDay()]);
            $admin->update(['patreon_user_link_id' => $adminLink->id]);

            // Act
            $response = $this->actingAs($user)
                ->withSession(['_token' => $state])
                ->get(sprintf('/patreon-link?state=%s&code=some-code', $state));

            // Assert
            $response->assertSessionHas('warning', __($expectedTranslationKey));
            $this->assertSame($expectedCampaignRequests, 2 - count($campaignAnswers), 'Linking must stop at the first request that fails.');
            $this->assertSame(0, PatreonUserLink::query()->where('user_id', $user->id)->count());
        } finally {
            $admin->update(['patreon_user_link_id' => $previousLinkId]);
            if ($adminLink !== null) {
                PatreonUserLink::query()->whereKey($adminLink->id)->delete();
            }
            $this->deleteUserWithPatreonLink($user);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>|string|false|null, array<string, mixed>|string|false|null, string, int}>
     */
    public static function campaignNotLoadedProvider(): array
    {
        $patreonError  = 'controller.patreon.flash.patreon_error_occurred';
        $internalError = 'controller.patreon.flash.internal_error_occurred';

        $forbidden   = '{"errors":[{"status":"403","detail":"Forbidden"}]}';
        $rateLimited = '{"message":"Too many requests"}';
        $unavailable = '<html><body>503 Service Unavailable</body></html>';
        $errors      = ['errors' => [['detail' => 'Unavailable']]];
        $loaded      = ['data' => ['id' => '2102279', 'type' => 'campaign'], 'included' => []];
        $noIncluded  = ['data' => ['id' => '2102279', 'type' => 'campaign']];

        return [
            '403 with json errors'           => [$forbidden, $forbidden, $patreonError, 1],
            '429 that names no errors'       => [$rateLimited, $rateLimited, $patreonError, 1],
            '503 with a html page'           => [$unavailable, $unavailable, $patreonError, 1],
            'errors without an error status' => [$errors, $errors, $patreonError, 1],
            'only the benefits fail'         => [$unavailable, $loaded, $patreonError, 1],
            'only the tiers fail'            => [$loaded, $unavailable, $patreonError, 2],
            'no answer for the benefits'     => [false, $loaded, $patreonError, 1],
            'no answer for the tiers'        => [$loaded, false, $patreonError, 2],
            'an answer that is not json'     => [null, null, $internalError, 1],
            'an answer without the tiers'    => [$noIncluded, $noIncluded, $internalError, 1],
        ];
    }

    #[Test]
    public function unlink_givenDeleteRequest_deletesTheUsersPatreonLinkAndRedirects(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createUserWithPatreonLink();

            // Act
            $response = $this->actingAs($user)->delete(route('patreon.unlink'));

            // Assert
            $response->assertRedirect(sprintf('%s#patreon', route('profile.edit')));
            $response->assertSessionHas('status', __('controller.patreon.flash.unlink_successful'));
            $this->assertSame(0, PatreonUserLink::query()->where('user_id', $user->id)->count());
        } finally {
            $this->deleteUserWithPatreonLink($user);
        }
    }

    #[Test]
    public function unlink_givenGetRequest_returnsNotFoundAndKeepsThePatreonLink(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createUserWithPatreonLink();

            // Act
            $response = $this->actingAs($user)->get(route('patreon.unlink'));

            // Assert - a GET falls through to the legacy {dungeonRoute} catch-all, which finds no route
            $response->assertNotFound();
            $this->assertSame(1, PatreonUserLink::query()->where('user_id', $user->id)->count());
        } finally {
            $this->deleteUserWithPatreonLink($user);
        }
    }

    /**
     * @return array<string, array{LinkToUserIdResult, string, string}>
     */
    public static function link_givenCodeAndMatchingState_linksUserAndFlashesTheResult_dataProvider(): array
    {
        return [
            'link successful'         => [LinkToUserIdResult::LinkSuccessful, 'status', 'controller.patreon.flash.link_successful'],
            'patreon error'           => [LinkToUserIdResult::PatreonErrorOccurred, 'warning', 'controller.patreon.flash.patreon_error_occurred'],
            'internal error'          => [LinkToUserIdResult::InternalErrorOccurred, 'warning', 'controller.patreon.flash.internal_error_occurred'],
            'patreon session expired' => [LinkToUserIdResult::PatreonSessionExpired, 'warning', 'controller.patreon.flash.patreon_session_expired'],
            'email not verified'      => [LinkToUserIdResult::EmailNotVerified, 'warning', 'controller.patreon.flash.email_not_verified'],
        ];
    }

    /**
     * @param array<string, mixed>|null $tokens  The token response, null when Patreon's answer was not JSON.
     * @param Closure                   $getData Answers the API requests, given the suffix of the request.
     */
    private function fakePatreon(?array $tokens, Closure $getData): void
    {
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('getTokensFromCode')->willReturn($tokens);
        $patreonClient->method('get')->willReturnCallback(static fn(string $accessToken, string $path): mixed => $getData($path));

        app()->instance(PatreonClient::class, $patreonClient);
    }

    private function createUserWithPatreonLink(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        $patreonUserLink = PatreonUserLink::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
        $user->update(['patreon_user_link_id' => $patreonUserLink->id]);

        return $user;
    }

    private function deleteUserWithPatreonLink(?User $user): void
    {
        if ($user === null) {
            return;
        }

        User::query()->whereKey($user->id)->update(['patreon_user_link_id' => null]);
        PatreonUserLink::query()->where('user_id', $user->id)->get()->each->delete();
        $user->delete();
    }
}
