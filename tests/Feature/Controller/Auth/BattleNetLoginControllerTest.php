<?php

namespace Tests\Feature\Controller\Auth;

use App\Http\Controllers\Auth\BattleNetLoginController;
use App\Models\GameServerRegion;
use App\Models\User;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use SocialiteProviders\Battlenet\Provider;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Auth')]
#[Group(Tier::FULL)]
final class BattleNetLoginControllerTest extends PublicTestCase
{
    private MockHandler $battleNet;

    /** @var array<int, string> */
    private array $requestedUrls = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->battleNet = new MockHandler();
        $handlerStack    = HandlerStack::create($this->battleNet);
        $handlerStack->push(Middleware::tap(function (RequestInterface $request): void {
            $this->requestedUrls[] = (string)$request->getUri();
        }));

        config(['services.battlenet.guzzle' => ['handler' => $handlerStack]]);
    }

    #[Override]
    protected function tearDown(): void
    {
        Provider::setRegion(null);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('handleProviderCallback_region_dataProvider')]
    public function handleProviderCallback_givenRegionChosenAtLogin_usesThatRegionOnceForEveryStep(string $region, string $expectedHost): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createBattleNetUser();

            // Act
            $redirect = $this->startLogin(['region' => $region]);
            // The provider's static holds a different region by the time the callback runs
            Provider::setRegion('other');
            $callback = $this->finishLogin($user);

            // Assert
            $this->assertSame($expectedHost, $this->getRedirectHost($redirect));
            $this->assertSame([
                sprintf('https://%s/oauth/token', $expectedHost),
                sprintf('https://%s/oauth/userinfo', $expectedHost),
            ], $this->requestedUrls);
            $this->assertAuthenticatedAs($user);
            $callback->assertSessionMissing(BattleNetLoginController::SESSION_KEY_REGION);
        } finally {
            auth()->logout();
            $user?->delete();
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function handleProviderCallback_region_dataProvider(): array
    {
        return [
            'americas' => [GameServerRegion::AMERICAS, 'us.battle.net'],
            'europe'   => [GameServerRegion::EUROPE, 'eu.battle.net'],
            'china'    => [GameServerRegion::CHINA, 'www.battlenet.com.cn'],
            'taiwan'   => [GameServerRegion::TAIWAN, 'tw.battle.net'],
            'korea'    => [GameServerRegion::KOREA, 'kr.battle.net'],
        ];
    }

    #[Test]
    public function handleProviderCallback_givenNoStoredRegion_usesTheDefaultRegion(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createBattleNetUser();
            $this->startLogin(['region' => GameServerRegion::EUROPE]);
            session()->forget(BattleNetLoginController::SESSION_KEY_REGION);

            // Act
            $this->finishLogin($user);

            // Assert
            $this->assertSame([
                'https://us.battle.net/oauth/token',
                'https://us.battle.net/oauth/userinfo',
            ], $this->requestedUrls);
            $this->assertAuthenticatedAs($user);
        } finally {
            auth()->logout();
            $user?->delete();
        }
    }

    #[Test]
    public function handleProviderCallback_givenTwoVisitorsInDifferentRegions_usesEachVisitorsOwnRegion(): void
    {
        // Arrange
        $european = null;
        $korean   = null;

        try {
            $european = $this->createBattleNetUser();
            $korean   = $this->createBattleNetUser();

            $this->startLogin(['region' => GameServerRegion::EUROPE]);
            $europeanSession = session()->all();
            $this->flushSession();

            $this->startLogin(['region' => GameServerRegion::KOREA]);
            $koreanSession = session()->all();
            $this->flushSession();

            // Act
            $this->withSession($europeanSession);
            $this->finishLogin($european);
            $this->assertAuthenticatedAs($european);
            auth()->logout();
            $this->flushSession();

            $this->withSession($koreanSession);
            $this->finishLogin($korean);

            // Assert
            $this->assertAuthenticatedAs($korean);
            $this->assertSame([
                'https://eu.battle.net/oauth/token',
                'https://eu.battle.net/oauth/userinfo',
                'https://kr.battle.net/oauth/token',
                'https://kr.battle.net/oauth/userinfo',
            ], $this->requestedUrls);
        } finally {
            auth()->logout();
            $european?->delete();
            $korean?->delete();
        }
    }

    #[Test]
    public function redirectToRegionProvider_givenNoRegionAfterAnotherLogin_redirectsToTheDefaultRegion(): void
    {
        // Arrange
        $this->startLogin(['region' => GameServerRegion::KOREA]);

        // Act
        $response = $this->startLogin();

        // Assert
        $this->assertSame('us.battle.net', $this->getRedirectHost($response));
        $response->assertSessionHas(BattleNetLoginController::SESSION_KEY_REGION, GameServerRegion::AMERICAS);
    }

    private function createBattleNetUser(): User
    {
        return User::factory()->create([
            'oauth_id' => sprintf('%d@battlenet', random_int(100000000, 999999999)),
            'password' => '',
        ]);
    }

    /**
     * @param  array<string, string>                                    $parameters
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function startLogin(array $parameters = []): TestResponse
    {
        // Octane forgets the resolved drivers between requests, the test application does not
        Socialite::forgetDrivers();

        return $this->get(route('login.battlenet', $parameters));
    }

    /**
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function finishLogin(User $user): TestResponse
    {
        Socialite::forgetDrivers();
        $this->battleNet->append(
            new Response(200, [], (string)json_encode(['access_token' => 'token'])),
            new Response(200, [], (string)json_encode([
                'id'        => explode('@', (string)$user->oauth_id)[0],
                'battletag' => 'Wotuu#1234',
            ])),
        );

        return $this->get(route('login.battlenet.callback', ['code' => 'code', 'state' => session('state')]));
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     */
    private function getRedirectHost(TestResponse $response): ?string
    {
        return parse_url((string)$response->headers->get('Location'), PHP_URL_HOST) ?: null;
    }
}
