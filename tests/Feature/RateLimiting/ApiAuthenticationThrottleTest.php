<?php

namespace Tests\Feature\RateLimiting;

use App\Http\Middleware\Api\ApiAuthentication;
use App\Http\Middleware\Api\ApiAuthenticationThrottle;
use App\Models\User;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Service\User\UserServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Verifying credentials that miss the user cache costs a password hash comparison, and the api middleware group
 * runs before any route-level throttle - so a dedicated middleware ahead of the authentication puts a bound on
 * how often one caller may present unusable credentials.
 */
#[Group('RateLimiting')]
#[Group('Api')]
final class ApiAuthenticationThrottleTest extends PublicTestCase
{
    private const string IP = '203.0.113.42';

    private const string USERNAME = 'someone@example.com';

    private const string PASSWORD = 'a-password-for-this-test';

    #[Test]
    #[Group(Tier::FULL)]
    public function apiMiddlewareGroup_givenTheStackTheRouterExecutes_throttlesBeforeAuthenticating(): void
    {
        // Arrange - the middleware groups are registered while the http kernel handles a request, not on boot
        $this->get(route('api.v1.combatlog.dungeon.index'));
        $route = app('router')->getRoutes()->getByName('api.v1.combatlog.dungeon.index');
        $this->assertNotNull($route);

        // Act - gatherRouteMiddleware() returns the stack sorted by the priority list, which is what actually runs
        $middleware = array_values(app('router')->gatherRouteMiddleware($route));

        // Assert - bounding the hash comparisons only works if the bound is read before they are made
        $throttleIndex       = array_search(ApiAuthenticationThrottle::class, $middleware, true);
        $authenticationIndex = array_search(ApiAuthentication::class, $middleware, true);

        $this->assertNotFalse($throttleIndex, 'The api middleware group must throttle the authentication');
        $this->assertNotFalse($authenticationIndex, 'The api middleware group must authenticate');
        $this->assertLessThan($authenticationIndex, $throttleIndex);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRepeatedRejectedCredentials_stopsPassingThemOn(): void
    {
        // Arrange - the authentication behind the middleware answers 401 for every attempt
        $maxAttempts     = $this->maxFailedAttempts();
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        RateLimiter::clear($this->throttleKey());

        try {
            // Act
            $statusCodes = [];
            for ($attempt = 0; $attempt < $maxAttempts + 1; ++$attempt) {
                $statusCodes[] = $middleware->handle($this->request(), $rejectingKernel)->getStatusCode();
            }

            // Assert - the caller cannot tell the throttled answer from the rejected one
            $this->assertSame(array_fill(0, $maxAttempts + 1, StatusCode::UNAUTHORIZED), $statusCodes);
            $this->assertSame($maxAttempts, $timesReached);
        } finally {
            RateLimiter::clear($this->throttleKey());
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenTheAccountEmailSpelledDifferently_sharesOneBucket(): void
    {
        // Arrange - a full bucket for the account, then the same email with an accent, other case and a trailing
        // space, which the users table compares equal to the stored one
        $user            = User::factory()->create(['email' => sprintf('throttle-%s@example.test', Str::lower(Str::random(12)))]);
        $otherSpelling   = sprintf('%s ', Str::replaceFirst('throttle', 'THRÖTTLE', $user->email));
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        try {
            for ($attempt = 0; $attempt < $this->maxFailedAttempts(); ++$attempt) {
                $middleware->handle($this->request(username: $user->email), $rejectingKernel);
            }
            $timesReachedBeforeAct = $timesReached;

            // Act
            $response = $middleware->handle($this->request(username: $otherSpelling), $rejectingKernel);

            // Assert
            $this->assertSame($this->maxFailedAttempts(), $timesReachedBeforeAct);
            $this->assertSame(StatusCode::UNAUTHORIZED, $response->getStatusCode());
            $this->assertSame($timesReachedBeforeAct, $timesReached);
        } finally {
            RateLimiter::clear($this->accountThrottleKey($user));
            RateLimiter::clear($this->ipThrottleKey());
            $user->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRejectedCredentialsForManyUsernames_stopsPassingThemOnAtTheIpCeiling(): void
    {
        // Arrange - every attempt uses a username of its own, so no per-account bucket ever fills
        $maxAttempts     = $this->maxFailedAttemptsPerIp();
        $usernames       = array_map(static fn(int $index): string => sprintf('rotating-%d@example.test', $index), range(0, $maxAttempts));
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        RateLimiter::clear($this->ipThrottleKey());

        try {
            // Act
            $statusCodes = [];
            foreach ($usernames as $username) {
                $statusCodes[] = $middleware->handle($this->request(username: $username), $rejectingKernel)->getStatusCode();
            }

            // Assert
            $this->assertSame(array_fill(0, $maxAttempts + 1, StatusCode::UNAUTHORIZED), $statusCodes);
            $this->assertSame($maxAttempts, $timesReached);
        } finally {
            foreach ($usernames as $username) {
                RateLimiter::clear($this->throttleKey($username));
            }
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenSuccessfulAuthentication_keepsTheIpFailures(): void
    {
        // Arrange - one account that authenticates must not reset the ceiling for every other username
        $middleware = $this->middleware();

        RateLimiter::clear($this->ipThrottleKey());
        $middleware->handle($this->request(username: 'rejected@example.test'), static fn() => new Response(status: StatusCode::UNAUTHORIZED));

        try {
            // Act
            $response = $middleware->handle($this->request(), static fn() => new Response());

            // Assert
            $this->assertSame(StatusCode::OK, $response->getStatusCode());
            $this->assertSame(1, RateLimiter::attempts($this->ipThrottleKey()));
        } finally {
            RateLimiter::clear($this->throttleKey('rejected@example.test'));
            RateLimiter::clear($this->throttleKey());
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenSuccessfulAuthentication_forgetsEarlierFailures(): void
    {
        // Arrange
        $middleware = $this->middleware();

        RateLimiter::clear($this->throttleKey());
        for ($attempt = 0; $attempt < $this->maxFailedAttempts() - 1; ++$attempt) {
            RateLimiter::hit($this->throttleKey(), 60);
        }

        try {
            // Act
            $response = $middleware->handle($this->request(), static fn() => new Response());

            // Assert
            $this->assertSame(StatusCode::OK, $response->getStatusCode());
            $this->assertSame(0, RateLimiter::attempts($this->throttleKey()));
        } finally {
            RateLimiter::clear($this->throttleKey());
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenAlreadyVerifiedCredentials_isNotThrottled(): void
    {
        // Arrange - a full bucket, and a caller whose credentials a previous request already verified
        $userService = $this->createStubPublic(UserServiceInterface::class);
        $userService->method('hasVerifiedCredentialsCached')->willReturn(true);

        $middleware = new ApiAuthenticationThrottle($userService, app(UserRepositoryInterface::class));

        RateLimiter::clear($this->throttleKey());
        for ($attempt = 0; $attempt < $this->maxFailedAttempts(); ++$attempt) {
            RateLimiter::hit($this->throttleKey(), 60);
        }

        try {
            // Act
            $response = $middleware->handle($this->request(), static fn() => new Response());

            // Assert - draining the bucket is what keeps the caller working while others keep failing
            $this->assertSame(StatusCode::OK, $response->getStatusCode());
            $this->assertSame(0, RateLimiter::attempts($this->throttleKey()));
        } finally {
            RateLimiter::clear($this->throttleKey());
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    public function handle_givenNoAuthorizationHeader_countsNothing(): void
    {
        // Arrange - answering a request without credentials is free, so it must not fill up the bucket
        $userService = $this->createMockPublic(UserServiceInterface::class);
        $userService->expects($this->never())->method('hasVerifiedCredentialsCached');

        $middleware = new ApiAuthenticationThrottle($userService, app(UserRepositoryInterface::class));

        RateLimiter::clear($this->throttleKey(''));

        try {
            // Act
            $response = $middleware->handle(
                $this->request(withCredentials: false),
                static fn() => new Response(status: StatusCode::UNAUTHORIZED),
            );

            // Assert
            $this->assertSame(StatusCode::UNAUTHORIZED, $response->getStatusCode());
            $this->assertSame(0, RateLimiter::attempts($this->throttleKey('')));
        } finally {
            RateLimiter::clear($this->throttleKey(''));
            RateLimiter::clear($this->ipThrottleKey());
        }
    }

    #[Test]
    public function handle_givenRejectedBearerToken_leavesTheBasicBucketAlone(): void
    {
        // Arrange - one integration's bad bearer token must not eat into a Basic-auth caller's budget
        $userService = $this->createMockPublic(UserServiceInterface::class);
        $userService->expects($this->never())->method('hasVerifiedCredentialsCached');

        $middleware = new ApiAuthenticationThrottle($userService, app(UserRepositoryInterface::class));

        RateLimiter::clear($this->throttleKey(''));
        RateLimiter::clear($this->ipThrottleKey());
        RateLimiter::clear($this->bearerThrottleKey());

        try {
            // Act
            $response = $middleware->handle($this->bearerRequest(), static fn() => new Response(status: StatusCode::UNAUTHORIZED));

            // Assert
            $this->assertSame(StatusCode::UNAUTHORIZED, $response->getStatusCode());
            $this->assertSame(0, RateLimiter::attempts($this->throttleKey('')));
            $this->assertSame(0, RateLimiter::attempts($this->ipThrottleKey()));
            $this->assertSame(1, RateLimiter::attempts($this->bearerThrottleKey()));
        } finally {
            RateLimiter::clear($this->throttleKey(''));
            RateLimiter::clear($this->ipThrottleKey());
            RateLimiter::clear($this->bearerThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRepeatedRejectedBearerTokens_stopsPassingThemOn(): void
    {
        // Arrange - every rejected bearer token costs a signature check and a warning log line
        $maxAttempts     = $this->maxFailedBearerAttempts();
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        RateLimiter::clear($this->bearerThrottleKey());

        try {
            // Act
            $statusCodes = [];
            for ($attempt = 0; $attempt < $maxAttempts + 1; ++$attempt) {
                $statusCodes[] = $middleware->handle($this->bearerRequest(), $rejectingKernel)->getStatusCode();
            }

            // Assert
            $this->assertSame(array_fill(0, $maxAttempts + 1, StatusCode::UNAUTHORIZED), $statusCodes);
            $this->assertSame($maxAttempts, $timesReached);
        } finally {
            RateLimiter::clear($this->bearerThrottleKey());
        }
    }

    #[Test]
    public function handle_givenAcceptedBearerToken_countsNothing(): void
    {
        // Arrange
        $middleware = $this->middleware();

        RateLimiter::clear($this->bearerThrottleKey());

        try {
            // Act
            $response = $middleware->handle($this->bearerRequest(), static fn() => new Response());

            // Assert
            $this->assertSame(StatusCode::OK, $response->getStatusCode());
            $this->assertSame(0, RateLimiter::attempts($this->bearerThrottleKey()));
        } finally {
            RateLimiter::clear($this->bearerThrottleKey());
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function apiRoute_givenAlreadyVerifiedCredentialsWhileTheBucketIsFull_stillAuthenticates(): void
    {
        // Arrange - the buckets are shared by everyone resolving to the same IP, so a caller whose credentials
        // are right must not be turned away by failures it did not produce
        $caller       = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $usernameKey  = sprintf('api-authentication:127.0.0.1|user:%d', $caller->id);
        $dungeonIndex = route('api.v1.combatlog.dungeon.index');
        $this->pretendNotRunningUnitTests();

        try {
            // The first request verifies the password and puts the caller in the user cache
            $this->get($dungeonIndex, $this->credentialsOf($caller->email, self::PASSWORD))->assertStatus(StatusCode::OK);

            $rejectedResponse = $this->get($dungeonIndex, $this->credentialsOf($caller->email, 'not-the-password'));

            // The counter is keyed off the account the credentials resolve to
            $attemptsBeforeAct = RateLimiter::attempts($usernameKey);
            $this->assertSame(StatusCode::UNAUTHORIZED, $rejectedResponse->status());
            $this->assertSame(1, $attemptsBeforeAct);

            for ($attempt = $attemptsBeforeAct; $attempt < $this->maxFailedAttempts(); ++$attempt) {
                RateLimiter::hit($usernameKey, 60);
            }

            // Act
            $cachedResponse   = $this->get($dungeonIndex, $this->credentialsOf($caller->email, self::PASSWORD));
            $rejectedResponse = $this->get($dungeonIndex, $this->credentialsOf($caller->email, 'not-the-password'));

            // Assert
            $cachedResponse->assertStatus(StatusCode::OK);
            $rejectedResponse->assertStatus(StatusCode::UNAUTHORIZED);
            // The cached success emptied the bucket, so the one failure after it is all that is left
            $this->assertSame(1, RateLimiter::attempts($usernameKey));
        } finally {
            $this->pretendRunningUnitTests();
            RateLimiter::clear($usernameKey);
            RateLimiter::clear('api-authentication-ip:127.0.0.1');
            $caller->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function apiRoute_givenDifferentlyCapitalisedVerifiedEmailWhileTheBucketIsFull_stillAuthenticates(): void
    {
        // Arrange - the email lookup is case-insensitive, so a differently capitalised email is the same caller
        $caller       = User::factory()->create(['password' => Hash::make(self::PASSWORD)]);
        $email        = mb_strtoupper($caller->email);
        $usernameKey  = sprintf('api-authentication:127.0.0.1|user:%d', $caller->id);
        $dungeonIndex = route('api.v1.combatlog.dungeon.index');
        $this->pretendNotRunningUnitTests();

        try {
            $this->get($dungeonIndex, $this->credentialsOf($email, self::PASSWORD))->assertStatus(StatusCode::OK);

            RateLimiter::clear($usernameKey);
            for ($attempt = 0; $attempt < $this->maxFailedAttempts(); ++$attempt) {
                RateLimiter::hit($usernameKey, 60);
            }

            // Act
            $cachedResponse = $this->get($dungeonIndex, $this->credentialsOf($email, self::PASSWORD));

            // Assert
            $cachedResponse->assertStatus(StatusCode::OK);
            $this->assertSame(0, RateLimiter::attempts($usernameKey));
        } finally {
            $this->pretendRunningUnitTests();
            RateLimiter::clear($usernameKey);
            RateLimiter::clear('api-authentication-ip:127.0.0.1');
            $caller->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRejectedCredentialsFromAddressesInOneIpv6Network_stopsPassingThemOnForTheWholeNetwork(): void
    {
        // Arrange - every failure comes from a different address inside 2001:db8:1:2::/64
        $maxAttempts     = $this->maxFailedAttempts();
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        try {
            for ($attempt = 0; $attempt < $maxAttempts; ++$attempt) {
                $middleware->handle($this->request(ipAddress: sprintf('2001:db8:1:2::%x', $attempt + 1)), $rejectingKernel);
            }

            // Act
            $sameNetworkStatus  = $middleware->handle($this->request(ipAddress: '2001:db8:1:2:ffff::1'), $rejectingKernel)->getStatusCode();
            $timesReachedBefore = $timesReached;
            $otherNetworkStatus = $middleware->handle($this->request(ipAddress: '2001:db8:1:3::1'), $rejectingKernel)->getStatusCode();

            // Assert - the network that used up its attempts is stopped, a neighbouring network is not
            $this->assertSame(StatusCode::UNAUTHORIZED, $sameNetworkStatus);
            $this->assertSame($maxAttempts, $timesReachedBefore);
            $this->assertSame(StatusCode::UNAUTHORIZED, $otherNetworkStatus);
            $this->assertSame($maxAttempts + 1, $timesReached);
        } finally {
            RateLimiter::clear(sprintf('api-authentication:2001:db8:1:2::/64|%s', sha1(self::USERNAME)));
            RateLimiter::clear(sprintf('api-authentication:2001:db8:1:3::/64|%s', sha1(self::USERNAME)));
            RateLimiter::clear('api-authentication-ip:2001:db8:1:2::/64');
            RateLimiter::clear('api-authentication-ip:2001:db8:1:3::/64');
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRejectedCredentialsForDifferentUsernamesFromOneIpv6Network_countsThemInOneIpBucket(): void
    {
        // Arrange
        $middleware      = $this->middleware();
        $rejectingKernel = static fn(): Response => new Response(status: StatusCode::UNAUTHORIZED);
        $ipThrottleKey   = 'api-authentication-ip:2001:db8:1:2::/64';

        RateLimiter::clear($ipThrottleKey);

        try {
            // Act
            $middleware->handle($this->request(username: 'first@example.com', ipAddress: '2001:db8:1:2::1'), $rejectingKernel);
            $middleware->handle($this->request(username: 'second@example.com', ipAddress: '2001:db8:1:2:ffff::1'), $rejectingKernel);

            // Assert
            $this->assertSame(2, RateLimiter::attempts($ipThrottleKey));
        } finally {
            RateLimiter::clear($ipThrottleKey);
            RateLimiter::clear(sprintf('api-authentication:2001:db8:1:2::/64|%s', sha1('first@example.com')));
            RateLimiter::clear(sprintf('api-authentication:2001:db8:1:2::/64|%s', sha1('second@example.com')));
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRejectedBearerTokensFromAddressesInOneIpv6Network_stopsPassingThemOnForTheWholeNetwork(): void
    {
        // Arrange - every failure comes from a different address inside 2001:db8:1:2::/64
        $maxAttempts     = $this->maxFailedBearerAttempts();
        $timesReached    = 0;
        $middleware      = $this->middleware();
        $rejectingKernel = static function () use (&$timesReached): Response {
            ++$timesReached;

            return new Response(status: StatusCode::UNAUTHORIZED);
        };

        RateLimiter::clear('api-authentication-bearer:2001:db8:1:2::/64');
        RateLimiter::clear('api-authentication-bearer:2001:db8:1:3::/64');

        try {
            for ($attempt = 0; $attempt < $maxAttempts; ++$attempt) {
                $middleware->handle($this->bearerRequest(sprintf('2001:db8:1:2::%x', $attempt + 1)), $rejectingKernel);
            }

            // Act
            $sameNetworkStatus  = $middleware->handle($this->bearerRequest('2001:db8:1:2:ffff::1'), $rejectingKernel)->getStatusCode();
            $timesReachedBefore = $timesReached;
            $otherNetworkStatus = $middleware->handle($this->bearerRequest('2001:db8:1:3::1'), $rejectingKernel)->getStatusCode();

            // Assert - the network that used up its attempts is stopped, a neighbouring network is not
            $this->assertSame(StatusCode::UNAUTHORIZED, $sameNetworkStatus);
            $this->assertSame($maxAttempts, $timesReachedBefore);
            $this->assertSame(StatusCode::UNAUTHORIZED, $otherNetworkStatus);
            $this->assertSame($maxAttempts + 1, $timesReached);
        } finally {
            RateLimiter::clear('api-authentication-bearer:2001:db8:1:2::/64');
            RateLimiter::clear('api-authentication-bearer:2001:db8:1:3::/64');
        }
    }

    private function middleware(): ApiAuthenticationThrottle
    {
        $userService = $this->createStubPublic(UserServiceInterface::class);
        $userService->method('hasVerifiedCredentialsCached')->willReturn(false);

        return new ApiAuthenticationThrottle($userService, app(UserRepositoryInterface::class));
    }

    /**
     * @return array<string, string>
     */
    private function credentialsOf(string $email, string $password): array
    {
        return ['Authorization' => sprintf('Basic %s', base64_encode(sprintf('%s:%s', $email, $password)))];
    }

    private function request(bool $withCredentials = true, ?string $username = null, string $ipAddress = self::IP): Request
    {
        $server = ['REMOTE_ADDR' => $ipAddress];

        if ($withCredentials) {
            $server['PHP_AUTH_USER'] = $username ?? self::USERNAME;
            $server['PHP_AUTH_PW']   = 'not-the-password';
        }

        return Request::create('/api/v1/dungeon', 'GET', server: $server);
    }

    private function throttleKey(?string $username = null): string
    {
        return sprintf('api-authentication:%s|%s', self::IP, sha1(mb_strtolower($username ?? self::USERNAME)));
    }

    private function accountThrottleKey(User $user): string
    {
        return sprintf('api-authentication:%s|user:%d', self::IP, $user->id);
    }

    private function ipThrottleKey(): string
    {
        return sprintf('api-authentication-ip:%s', self::IP);
    }

    private function bearerRequest(string $ipAddress = self::IP): Request
    {
        return Request::create('/api/v1/dungeon', 'GET', server: [
            'REMOTE_ADDR'        => $ipAddress,
            'HTTP_AUTHORIZATION' => 'Bearer not-a-real-token',
        ]);
    }

    private function bearerThrottleKey(): string
    {
        return sprintf('api-authentication-bearer:%s', self::IP);
    }

    private function maxFailedBearerAttempts(): int
    {
        return (int)new ReflectionClassConstant(ApiAuthenticationThrottle::class, 'MAX_FAILED_BEARER_ATTEMPTS_PER_IP')->getValue();
    }

    private function maxFailedAttempts(): int
    {
        return (int)new ReflectionClassConstant(ApiAuthenticationThrottle::class, 'MAX_FAILED_ATTEMPTS_PER_ACCOUNT')->getValue();
    }

    private function maxFailedAttemptsPerIp(): int
    {
        return (int)new ReflectionClassConstant(ApiAuthenticationThrottle::class, 'MAX_FAILED_ATTEMPTS_PER_IP')->getValue();
    }

    /**
     * The authentication skips outright while the application knows it is running tests, which is what lets every
     * other feature test call the api without credentials.
     */
    private function pretendNotRunningUnitTests(): void
    {
        $this->app['env'] = 'local';
    }

    private function pretendRunningUnitTests(): void
    {
        $this->app['env'] = 'testing';
    }
}
