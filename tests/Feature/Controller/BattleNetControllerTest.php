<?php

namespace Tests\Feature\Controller;

use App\Features\BattleNetCharacters;
use App\Http\Requests\BattleNet\PendingBattleNetLink;
use App\Jobs\RefreshCharacterBestRuns;
use App\Logging\StructuredLogging;
use App\Models\GameServerRegion;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Models\UserCharacterSeasonScore;
use App\Models\UserIpAddress;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Monolog\Handler\TestHandler;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use SocialiteProviders\Battlenet\Provider;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
#[Group('Profile')]
final class BattleNetControllerTest extends PublicTestCase
{
    private const string ACCESS_TOKEN = 'secret-access-token';

    private const string REFRESH_TOKEN = 'secret-refresh-token';

    private const string SCOPES = 'openid wow.profile';

    /** Above 32 bits, like real ones can be */
    private const int ACCOUNT_ID = 9_000_000_001;

    private const int OTHER_ACCOUNT_ID = 9_000_000_002;

    private const string AUTHORIZATION_CODE = 'secret-authorization-code';

    private MockHandler $battleNet;

    /** @var list<RequestInterface> */
    private array $battleNetRequests = [];

    /** @var list<int|null> */
    private array $battleNetTimeouts = [];

    /** @var list<User> */
    private array $users = [];

    private ?bool $originalReadOnly = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Feature::define(BattleNetCharacters::class, true);
        Http::preventStrayRequests();
        Queue::fake([RefreshCharacterBestRuns::class]);

        $this->battleNet = new MockHandler();
        $handlerStack    = HandlerStack::create($this->battleNet);
        $handlerStack->push(Middleware::tap(function (RequestInterface $request, array $options): void {
            $this->battleNetRequests[] = $request;
            $this->battleNetTimeouts[] = $options['timeout'] ?? null;
        }));

        config(['services.battlenet.guzzle' => ['handler' => $handlerStack]]);
    }

    #[Override]
    protected function tearDown(): void
    {
        Provider::setRegion(null);
        // It is static, so the level of a test would stay for the next ones
        StructuredLogging::flushConfigCache();

        if ($this->originalReadOnly !== null) {
            $this->setReadOnly($this->originalReadOnly);
        }

        foreach ($this->users as $user) {
            UserIpAddress::query()->where('user_id', $user->id)->delete();
            $user->delete();
        }

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('link_givenARegion_dataProvider')]
    public function link_givenARegion_asksForTheCharactersInThatRegion(string $region, string $expectedHost): void
    {
        // Arrange
        Provider::setRegion('other');

        // Act
        $response = $this->actingAs($this->createUser())->post(route('profile.battlenet.link'), ['region' => $region]);

        // Assert
        $response->assertRedirect();
        $query = $this->getRedirectQuery($response);
        $this->assertSame($expectedHost, parse_url((string)$response->headers->get('Location'), PHP_URL_HOST));
        $this->assertSame('wow.profile', $query['scope']);
        $this->assertSame(sprintf('%s/profile/battlenet/callback', config('app.url')), $query['redirect_uri']);
        $this->assertSame(session(PendingBattleNetLink::SESSION_KEY)['state'], $query['state']);
        $this->assertGreaterThanOrEqual(40, strlen($query['state']));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function link_givenARegion_dataProvider(): array
    {
        return [
            'americas' => [GameServerRegion::AMERICAS, 'us.battle.net'],
            'europe'   => [GameServerRegion::EUROPE, 'eu.battle.net'],
            'taiwan'   => [GameServerRegion::TAIWAN, 'tw.battle.net'],
            'korea'    => [GameServerRegion::KOREA, 'kr.battle.net'],
        ];
    }

    #[Test]
    #[DataProvider('link_givenARegionThatCannotBeRead_dataProvider')]
    public function link_givenARegionThatCannotBeRead_startsNothing(?string $region): void
    {
        // Act
        $response = $this->actingAs($this->createUser())->post(route('profile.battlenet.link'), ['region' => $region]);

        // Assert
        $response->assertSessionHasErrors('region');
        $response->assertSessionMissing(PendingBattleNetLink::SESSION_KEY);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function link_givenARegionThatCannotBeRead_dataProvider(): array
    {
        return [
            'china' => [GameServerRegion::CHINA],
            'world' => [GameServerRegion::WORLD],
            'none'  => [null],
        ];
    }

    #[Test]
    public function login_givenBattleNet_asksForNoScope(): void
    {
        // Act
        $response = $this->get(route('login.battlenet', ['region' => GameServerRegion::EUROPE]));

        // Assert
        $query = $this->getRedirectQuery($response);
        $this->assertSame('', $query['scope']);
        $this->assertStringEndsWith('/login/battlenet/callback', $query['redirect_uri']);
    }

    #[Test]
    public function callback_givenPermission_storesTheAccountAndItsCharacters(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeCharacters([
            GameServerRegion::AMERICAS => [$this->character(['id' => 1, 'name' => 'Usmage', 'level' => 12])],
            GameServerRegion::EUROPE   => [$this->character(['id' => 2, 'name' => 'Eumage'])],
        ]);

        // Act
        $response = $this->linkAccount($user, region: GameServerRegion::EUROPE);

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('status', trans_choice('controller.battlenet.flash.link_successful', 2));

        $userBattleNetAccount = $user->battleNetAccount()->firstOrFail();
        $this->assertSame(self::ACCOUNT_ID, $userBattleNetAccount->battle_net_account_id);
        $this->assertSame('Tester#1234', $userBattleNetAccount->battletag);
        $this->assertSame(self::SCOPES, $userBattleNetAccount->scope);
        $this->assertSame(GameServerRegion::ALL[GameServerRegion::EUROPE], $userBattleNetAccount->game_server_region_id);

        $userCharacters = $user->characters()->orderBy('blizzard_character_id')->get();
        $this->assertSame(['Usmage', 'Eumage'], $userCharacters->pluck('name')->all());
        $this->assertSame([12, 90], $userCharacters->pluck('level')->all());
        $this->assertSame([
            GameServerRegion::ALL[GameServerRegion::AMERICAS],
            GameServerRegion::ALL[GameServerRegion::EUROPE],
        ], $userCharacters->pluck('game_server_region_id')->all());
        $this->assertSame([$userBattleNetAccount->id], $userCharacters->pluck('user_battle_net_account_id')->unique()->all());
        $this->assertSame([null, null], $userCharacters->pluck('public_user_id')->all());

        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->pass->userId === $user->id);
    }

    #[Test]
    public function callback_givenAnotherRegionInTheWorker_usesTheRegionChosenAtTheStart(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeCharacters([]);
        $this->fakeGrant();
        $state = $this->startLink($user, GameServerRegion::KOREA);
        Provider::setRegion('other');

        // Act
        $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));

        // Assert
        $this->assertSame(
            ['https://kr.battle.net/oauth/token', 'https://kr.battle.net/oauth/userinfo'],
            array_map(static fn(RequestInterface $request): string => (string)$request->getUri(), $this->battleNetRequests),
        );
        $tokenFields = $this->parseQuery((string)$this->battleNetRequests[0]->getBody());
        $this->assertSame(self::AUTHORIZATION_CODE, $tokenFields['code']);
        $this->assertStringEndsWith('/profile/battlenet/callback', $tokenFields['redirect_uri']);
        $this->assertSame([5, 5], $this->battleNetTimeouts);
        $this->assertSame(
            GameServerRegion::ALL[GameServerRegion::KOREA],
            $user->battleNetAccount()->firstOrFail()->game_server_region_id,
        );
    }

    #[Test]
    public function callback_givenAStateThatWasUsed_changesNothing(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeCharacters([]);
        $this->fakeGrant();
        $url = route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $this->startLink($user)]);
        $this->get($url)->assertSessionHas('status');
        $requestCount = count($this->battleNetRequests);
        $this->fakeGrant();

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('warning', __('controller.battlenet.flash.session_expired'));
        $this->assertCount($requestCount, $this->battleNetRequests);
    }

    #[Test]
    public function callback_givenAWrongState_changesNothingAndEndsTheAttempt(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeGrant();
        $this->startLink($user);

        // Act
        $response = $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => 'wrong']));

        // Assert
        $response->assertSessionHas('warning', __('controller.battlenet.flash.session_expired'));
        $response->assertSessionMissing(PendingBattleNetLink::SESSION_KEY);
        $this->assertSame([], $this->battleNetRequests);
        $this->assertFalse($user->battleNetAccount()->exists());
    }

    #[Test]
    public function callback_givenTheStateOfALogin_changesNothing(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeGrant();

        // Act
        $response = $this->actingAs($user)
            ->withSession(['state' => 'login-state'])
            ->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => 'login-state']));

        // Assert
        $response->assertSessionHas('warning', __('controller.battlenet.flash.session_expired'));
        $this->assertSame([], $this->battleNetRequests);
    }

    #[Test]
    public function callback_givenALinkStartedByAnotherUserInTheSession_changesNothing(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeGrant();
        $state = $this->startLink($this->createUser());

        // Act
        $response = $this->actingAs($user)->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));

        // Assert
        $response->assertSessionHas('warning', __('controller.battlenet.flash.session_expired'));
        $this->assertSame([], $this->battleNetRequests);
        $this->assertFalse($user->battleNetAccount()->exists());
    }

    #[Test]
    public function callback_givenTheUserRefused_changesNothing(): void
    {
        // Arrange
        $user          = $this->createUser();
        $userCharacter = $this->createCharacter($this->createAccount($user));
        $state         = $this->startLink($user);

        // Act
        $response = $this->get(route('profile.battlenet.callback', ['error' => 'access_denied', 'state' => $state]));

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('warning', __('controller.battlenet.flash.link_cancelled'));
        $this->assertSame([], $this->battleNetRequests);
        $this->assertModelExists($userCharacter);
    }

    #[Test]
    #[DataProvider('callback_givenNoCharacterScope_dataProvider')]
    public function callback_givenNoCharacterScope_asksBlizzardForNothingAndChangesNothing(?string $scope): void
    {
        // Arrange
        $user          = $this->createUser();
        $userCharacter = $this->createCharacter($this->createAccount($user));
        $this->fakeCharacters([]);

        // Act
        $response = $this->linkAccount($user, scope: $scope);

        // Assert
        $response->assertSessionHas('warning', __('controller.battlenet.flash.scope_missing'));
        Http::assertNothingSent();
        $this->assertModelExists($userCharacter);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function callback_givenNoCharacterScope_dataProvider(): array
    {
        return [
            'another scope' => ['openid'],
            'empty'         => [''],
            'left out'      => [null],
        ];
    }

    #[Test]
    #[DataProvider('callback_givenAFailingRegion_dataProvider')]
    public function callback_givenAFailingRegion_keepsTheOldCharacters(int $status, string $messageKey): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battletag' => 'Old#1']);
        $userCharacter        = $this->createCharacter($userBattleNetAccount);
        $this->fakeCharacters([
            GameServerRegion::AMERICAS => [$this->character()],
            GameServerRegion::EUROPE   => $status,
        ]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('warning', __($messageKey, ['regions' => __('gameserverregions.eu')]));
        $this->assertSame([$userCharacter->id], $user->characters()->pluck('id')->all());
        $this->assertSame('Old#1', $userBattleNetAccount->refresh()->battletag);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function callback_givenAFailingRegion_dataProvider(): array
    {
        return [
            'log out and back in' => [403, 'controller.battlenet.flash.needs_relog'],
            'server error'        => [500, 'controller.battlenet.flash.region_failed'],
        ];
    }

    #[Test]
    #[DataProvider('callback_givenBattleNetFails_dataProvider')]
    public function callback_givenBattleNetFails_changesNothing(Response|ConnectException ...$responses): void
    {
        // Arrange
        $user          = $this->createUser();
        $userCharacter = $this->createCharacter($this->createAccount($user));
        $this->battleNet->append(...$responses);
        $state = $this->startLink($user);

        // Act
        $response = $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('warning', __('controller.battlenet.flash.battlenet_error_occurred'));
        $this->assertModelExists($userCharacter);
    }

    /**
     * @return array<string, list<Response|ConnectException>>
     */
    public static function callback_givenBattleNetFails_dataProvider(): array
    {
        $token = json_encode(['access_token' => self::ACCESS_TOKEN, 'scope' => self::SCOPES], JSON_THROW_ON_ERROR);

        return [
            'code refused'          => [new Response(400, [], '{"error":"invalid_grant"}')],
            'not json'              => [new Response(200, [], 'oops')],
            'account unavailable'   => [new Response(200, [], $token), new Response(500)],
            'account without an id' => [new Response(200, [], $token), new Response(200, [], '{"battletag":"Tester#1234"}')],
            'account id null'       => [new Response(200, [], $token), new Response(200, [], '{"id":null,"battletag":"Tester#1234"}')],
            'account id text'       => [new Response(200, [], $token), new Response(200, [], '{"id":"abc","battletag":"Tester#1234"}')],
            'account id zero'       => [new Response(200, [], $token), new Response(200, [], '{"id":0,"battletag":"Tester#1234"}')],
            'account id negative'   => [new Response(200, [], $token), new Response(200, [], '{"id":-5,"battletag":"Tester#1234"}')],
            'timeout'               => [new ConnectException('Operation timed out', new GuzzleRequest('POST', 'https://eu.battle.net/oauth/token'))],
        ];
    }

    #[Test]
    public function callback_givenTheAccountOfAnotherUser_movesItWithoutThePublicChoice(): void
    {
        // Arrange
        $user          = $this->createUser();
        $previousOwner = $this->createUser();
        $this->createCharacter($this->createAccount($previousOwner, ['battle_net_account_id' => self::ACCOUNT_ID]), [
            'blizzard_character_id' => 1,
            'realm_slug'            => 'area-52',
            'public_user_id'        => $previousOwner->id,
        ]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1])]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status');
        $this->assertFalse($previousOwner->battleNetAccount()->exists());
        $this->assertFalse($previousOwner->characters()->exists());
        $this->assertSame(self::ACCOUNT_ID, $user->battleNetAccount()->firstOrFail()->battle_net_account_id);
        $this->assertSame([1], $user->characters()->pluck('blizzard_character_id')->all());
        $this->assertFalse($user->publicCharacter()->exists());
    }

    #[Test]
    public function callback_givenAPublicCharacterOnTheAccountOfAnotherUser_movesOnlyThatCharacterAsPrivate(): void
    {
        // Arrange
        $user            = $this->createUser();
        $previousOwner   = $this->createUser();
        $previousAccount = $this->createAccount($previousOwner, ['battle_net_account_id' => self::OTHER_ACCOUNT_ID]);
        $movingCharacter = $this->createCharacter($previousAccount, [
            'blizzard_character_id' => 1,
            'realm_slug'            => 'area-52',
            'public_user_id'        => $previousOwner->id,
        ]);
        $otherRealmCharacter = $this->createCharacter($previousAccount, ['blizzard_character_id' => 1, 'realm_slug' => 'draenor']);
        $movingRun           = UserCharacterBestRun::factory()->create(['user_character_id' => $movingCharacter->id]);
        $otherRealmRun       = UserCharacterBestRun::factory()->create(['user_character_id' => $otherRealmCharacter->id]);
        UserCharacter::query()->whereKey([$movingCharacter->id, $otherRealmCharacter->id])->update(['best_runs_checked_at' => now()]);
        $movingScore     = UserCharacterSeasonScore::factory()->create(['user_character_id' => $movingCharacter->id]);
        $otherRealmScore = UserCharacterSeasonScore::factory()->create(['user_character_id' => $otherRealmCharacter->id]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1])]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status');
        $movingCharacter->refresh();
        $this->assertSame($user->id, $movingCharacter->user_id);
        $this->assertSame($user->battleNetAccount()->firstOrFail()->id, $movingCharacter->user_battle_net_account_id);
        $this->assertNull($movingCharacter->public_user_id);
        $this->assertModelMissing($movingRun);
        $this->assertModelMissing($movingScore);
        $this->assertNull($movingCharacter->best_runs_checked_at);
        $this->assertModelExists($previousAccount);
        $this->assertSame([$otherRealmCharacter->id], $previousOwner->characters()->pluck('id')->all());
        $this->assertModelExists($otherRealmRun);
        $this->assertNotNull($otherRealmCharacter->refresh()->best_runs_checked_at);
        $this->assertModelExists($otherRealmScore);
    }

    #[Test]
    public function callback_givenAUserWithAnotherAccount_replacesIt(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::OTHER_ACCOUNT_ID]);
        $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 7]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1])]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status');
        $this->assertModelMissing($userBattleNetAccount);
        $this->assertSame([self::ACCOUNT_ID], UserBattleNetAccount::query()->where('user_id', $user->id)->pluck('battle_net_account_id')->all());
        $this->assertSame([1], $user->characters()->pluck('blizzard_character_id')->all());
    }

    #[Test]
    public function callback_givenTheSameAccountAgain_refreshesTheCharactersAndKeepsThePublicChoice(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID, 'battletag' => 'Old#1']);
        $publicCharacter      = $this->createCharacter($userBattleNetAccount, [
            'blizzard_character_id' => 1,
            'realm_slug'            => 'area-52',
            'name'                  => 'Oldname',
            'level'                 => 80,
            'public_user_id'        => $user->id,
        ]);
        $goneCharacter = $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 2]);
        $goneRun       = UserCharacterBestRun::factory()->create(['user_character_id' => $goneCharacter->id]);
        // Another character: the id is only unique within a realm
        $goneCharacterWithTheSameId = $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 1, 'realm_slug' => 'draenor']);
        $this->fakeCharacters([GameServerRegion::EUROPE => [
            $this->character(['id' => 1, 'name' => 'Newname', 'level' => 90]),
            $this->character(['id' => 3, 'name' => 'Created']),
        ]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status');
        $this->assertModelExists($userBattleNetAccount);
        $this->assertModelExists($publicCharacter);
        $this->assertSame('Tester#1234', $userBattleNetAccount->refresh()->battletag);
        $publicCharacter->refresh();
        $this->assertSame('Newname', $publicCharacter->name);
        $this->assertSame(90, $publicCharacter->level);
        $this->assertSame($user->id, $publicCharacter->public_user_id);
        $this->assertModelMissing($goneCharacter);
        $this->assertModelMissing($goneCharacterWithTheSameId);
        $this->assertModelMissing($goneRun);
        $this->assertSame([1, 3], $user->characters()->orderBy('blizzard_character_id')->pluck('blizzard_character_id')->all());
    }

    #[Test]
    #[DataProvider('callback_givenACharacterWithRuns_dataProvider')]
    public function callback_givenACharacterWithRuns_keepsThemOnlyUnderTheSameName(string $newName, bool $isKept): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $userCharacter        = $this->createCharacter($userBattleNetAccount, [
            'blizzard_character_id' => 1,
            'realm_slug'            => 'area-52',
            'name'                  => 'Oldname',
            'best_runs_checked_at'  => now(),
        ]);
        UserCharacterSeasonScore::factory()->create(['user_character_id' => $userCharacter->id]);
        UserCharacterBestRun::factory()->create(['user_character_id' => $userCharacter->id]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1, 'name' => $newName])]]);

        // Act
        $this->linkAccount($user);

        // Assert
        $userCharacter->refresh();
        $this->assertSame($newName, $userCharacter->name);
        $this->assertSame($isKept, $userCharacter->bestRuns()->exists());
        $this->assertSame($isKept, $userCharacter->best_runs_checked_at !== null);
        $this->assertSame($isKept, $userCharacter->seasonScores()->exists());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function callback_givenACharacterWithRuns_dataProvider(): array
    {
        return [
            'same name' => ['Oldname', true],
            'renamed'   => ['Newname', false],
        ];
    }

    #[Test]
    public function callback_givenTwoCharactersWithOneName_keepsTheNewestOne(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeCharacters([
            GameServerRegion::EUROPE => [
                $this->character(['id' => 1]),
                $this->character(['id' => 3]),
                $this->character(['id' => 2]),
                $this->character(['id' => 4, 'realm' => ['name' => 'Draenor', 'slug' => 'draenor']]),
            ],
            GameServerRegion::AMERICAS => [$this->character(['id' => 5])],
        ]);

        // Act
        $this->linkAccount($user);

        // Assert
        $this->assertSame([3, 4, 5], $user->characters()->orderBy('blizzard_character_id')->pluck('blizzard_character_id')->all());
    }

    #[Test]
    public function callback_givenAUserWithAnotherAccountAndTheAccountOfAnotherUser_replacesBoth(): void
    {
        // Arrange
        $user            = $this->createUser();
        $previousOwner   = $this->createUser();
        $ownAccount      = $this->createAccount($user, ['battle_net_account_id' => self::OTHER_ACCOUNT_ID]);
        $previousAccount = $this->createAccount($previousOwner, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $this->createCharacter($ownAccount, ['blizzard_character_id' => 7, 'public_user_id' => $user->id]);
        $this->createCharacter($previousAccount, ['blizzard_character_id' => 1, 'realm_slug' => 'area-52', 'public_user_id' => $previousOwner->id]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1])]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status');
        $this->assertModelMissing($ownAccount);
        $this->assertModelMissing($previousAccount);
        $this->assertSame(self::ACCOUNT_ID, $user->battleNetAccount()->firstOrFail()->battle_net_account_id);
        $this->assertSame([1], $user->characters()->pluck('blizzard_character_id')->all());
        $this->assertFalse($user->publicCharacter()->exists());
        $this->assertFalse($previousOwner->characters()->exists());
    }

    /**
     * @param array<string, mixed>|int $answer
     */
    #[Test]
    #[DataProvider('callback_givenAnAccountWithoutCharacters_dataProvider')]
    public function callback_givenAnAccountWithoutCharacters_deletesTheStoredOnes(array|int $answer): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $this->createCharacter($userBattleNetAccount, ['public_user_id' => $user->id]);
        $this->createCharacter($userBattleNetAccount, ['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::KOREA]]);
        $this->fakeCharacters(array_fill_keys(BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS, $answer));

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('status', trans_choice('controller.battlenet.flash.link_successful', 0));
        $this->assertModelExists($userBattleNetAccount);
        $this->assertFalse($user->characters()->exists());
    }

    /**
     * @return array<string, array{array<string, mixed>|int}>
     */
    public static function callback_givenAnAccountWithoutCharacters_dataProvider(): array
    {
        return [
            'not found'               => [404],
            'no World of Warcraft'    => [['wow_accounts' => []]],
            'an empty character list' => [['wow_accounts' => [['id' => 1, 'characters' => []]]]],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('callback_givenAStoredCharacterThatCannotBeRead_dataProvider')]
    public function callback_givenAStoredCharacterThatCannotBeRead_keepsItAndThePublicChoice(array $attributes): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $publicCharacter      = $this->createCharacter($userBattleNetAccount, [
            'blizzard_character_id' => 1,
            'realm_slug'            => 'area-52',
            'public_user_id'        => $user->id,
        ]);
        $goneCharacter = $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 2]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [
            $this->character(['id' => 1, ...$attributes]),
            $this->character(['id' => 3]),
        ]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $this->assertModelExists($publicCharacter);
        $this->assertSame($user->id, $publicCharacter->refresh()->public_user_id);
        $this->assertModelMissing($goneCharacter);
        $this->assertSame([1, 3], $user->characters()->orderBy('blizzard_character_id')->pluck('blizzard_character_id')->all());
        $response->assertSessionHas('status', sprintf(
            '%s %s',
            trans_choice('controller.battlenet.flash.link_successful', 1),
            __('controller.battlenet.flash.characters_skipped'),
        ));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function callback_givenAStoredCharacterThatCannotBeRead_dataProvider(): array
    {
        return [
            'unknown race'              => [['playable_race' => ['id' => 99999]]],
            'unknown class'             => [['playable_class' => ['id' => 99999]]],
            'realm name in all locales' => [['realm' => ['slug' => 'area-52', 'name' => ['en_US' => 'Area 52']]]],
            'no level'                  => [['level' => null]],
        ];
    }

    /**
     * @param list<array<string, mixed>> $wowAccounts
     */
    #[Test]
    #[DataProvider('callback_givenACharacterThatCannotBeIdentified_dataProvider')]
    public function callback_givenACharacterThatCannotBeIdentified_deletesNothingInThatRegion(array $wowAccounts): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $publicCharacter      = $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 1, 'public_user_id' => $user->id]);
        $goneCharacter        = $this->createCharacter($userBattleNetAccount, [
            'blizzard_character_id' => 2,
            'game_server_region_id' => GameServerRegion::ALL[GameServerRegion::AMERICAS],
        ]);
        $this->fakeCharacters([
            GameServerRegion::EUROPE   => ['wow_accounts' => $wowAccounts],
            GameServerRegion::AMERICAS => [$this->character(['id' => 3])],
        ]);

        // Act
        $this->linkAccount($user);

        // Assert
        $this->assertModelExists($publicCharacter);
        $this->assertSame($user->id, $publicCharacter->refresh()->public_user_id);
        $this->assertModelMissing($goneCharacter);
        $this->assertSame([1, 3], $user->characters()->orderBy('blizzard_character_id')->pluck('blizzard_character_id')->all());
        $this->assertStringContainsString(__('controller.battlenet.flash.characters_skipped'), (string)session('status'));
    }

    /**
     * @param list<array<string, mixed>> $wowAccounts
     */
    #[Test]
    #[DataProvider('callback_givenACharacterThatCannotBeIdentified_dataProvider')]
    #[DataProvider('callback_givenOnlyCharactersThatCannotBeRead_dataProvider')]
    public function callback_givenOnlyCharactersThatCannotBeRead_changesNothing(array $wowAccounts): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID, 'battletag' => 'Old#1']);
        $publicCharacter      = $this->createCharacter($userBattleNetAccount, ['public_user_id' => $user->id]);
        $userCharacter        = $this->createCharacter($userBattleNetAccount, [
            'game_server_region_id' => GameServerRegion::ALL[GameServerRegion::AMERICAS],
        ]);
        $this->fakeCharacters([GameServerRegion::EUROPE => ['wow_accounts' => $wowAccounts]]);

        // Act
        $response = $this->linkAccount($user);

        // Assert
        $response->assertSessionHas('warning', __('controller.battlenet.flash.characters_unreadable'));
        $this->assertModelExists($userCharacter);
        $this->assertSame($user->id, $publicCharacter->refresh()->public_user_id);
        $this->assertSame('Old#1', $userBattleNetAccount->refresh()->battletag);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>}>
     */
    public static function callback_givenOnlyCharactersThatCannotBeRead_dataProvider(): array
    {
        return [
            'unknown race' => [[['id' => 1, 'characters' => [
                ['id' => 1, 'name' => 'Testmage', 'realm' => ['name' => 'Area 52', 'slug' => 'area-52'], 'playable_class' => ['id' => 8], 'playable_race' => ['id' => 99999], 'faction' => ['type' => 'ALLIANCE'], 'level' => 90],
            ]]]],
        ];
    }

    /**
     * @return array<string, array{list<array<string, mixed>>}>
     */
    public static function callback_givenACharacterThatCannotBeIdentified_dataProvider(): array
    {
        return [
            'no id'             => [[['id' => 1, 'characters' => [['name' => 'Testmage', 'realm' => ['name' => 'Area 52', 'slug' => 'area-52']]]]]],
            'no realm'          => [[['id' => 1, 'characters' => [['id' => 1, 'name' => 'Testmage']]]]],
            'no character list' => [[['id' => 1]]],
            'null for the list' => [[['id' => 1, 'characters' => null]]],
        ];
    }

    #[Test]
    #[DataProvider('callback_givenTokens_dataProvider')]
    public function callback_givenTokens_leavesThemOutOfTheLogTheSessionAndTheDatabase(bool $hasRefreshToken, int $europeStatus, bool $accountFails): void
    {
        // Arrange
        config([
            'app.log_level'                   => 'debug',
            'logging.default'                 => 'battlenet_test',
            'logging.channels.battlenet_test' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug'],
        ]);
        StructuredLogging::flushConfigCache();
        $user = $this->createUser();
        /** @var list<string> $logged */
        $logged = [];
        /** @var list<string> $queries */
        $queries = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = sprintf('%s %s', $event->message, print_r($event->context, true));
        });
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = sprintf('%s %s', $query->sql, print_r($query->bindings, true));
        });
        $this->fakeCharacters([GameServerRegion::EUROPE => $europeStatus === 200 ? [$this->character()] : $europeStatus]);
        $this->battleNet->append(
            $this->jsonResponse(['access_token' => self::ACCESS_TOKEN, 'scope' => self::SCOPES] + ($hasRefreshToken ? ['refresh_token' => self::REFRESH_TOKEN] : [])),
            // An error that repeats the token
            $accountFails ? new Response(500, [], self::ACCESS_TOKEN) : $this->accountResponse(),
        );
        $state = $this->startLink($user);

        // Act
        $response = $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));

        // Assert
        $response->assertSessionHas($europeStatus === 200 && !$accountFails ? 'status' : 'warning');
        Http::assertSentCount($accountFails ? 0 : 4);
        $log = implode("\n", $logged);
        // Positive controls: what is searched does hold what this request logged and stored
        $this->assertStringContainsString($accountFails ? 'getGrantFailed' : 'linkStart', $log);
        $this->assertNotSame([], $queries);

        foreach ([self::ACCESS_TOKEN, self::REFRESH_TOKEN, self::AUTHORIZATION_CODE] as $token) {
            $this->assertStringNotContainsString($token, $log);
            $this->assertStringNotContainsString($token, print_r(session()->all(), true));
            $this->assertStringNotContainsString($token, implode("\n", $queries));
            $this->assertStringNotContainsString($token, (string)$response->getContent());
        }

        if (!$accountFails) {
            $this->assertMatchesRegularExpression(
                sprintf('/getGrantReceived.*\[hasRefreshToken\] => %s\n/sU', $hasRefreshToken ? '1' : ''),
                $log,
            );
        }
    }

    /**
     * @return array<string, array{bool, int, bool}>
     */
    public static function callback_givenTokens_dataProvider(): array
    {
        return [
            'linked, with a refresh token'    => [true, 200, false],
            'linked, without a refresh token' => [false, 200, false],
            'a region fails'                  => [true, 500, false],
            'Battle.net fails'                => [true, 200, true],
        ];
    }

    #[Test]
    public function unlink_givenALinkedAccount_deletesOnlyThatAccountAndItsCharacters(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user);
        $this->createCharacter($userBattleNetAccount, ['public_user_id' => $user->id]);
        $this->createCharacter($userBattleNetAccount);
        $otherCharacter = $this->createCharacter($this->createAccount($this->createUser()));

        // Act
        $response = $this->actingAs($user)->delete(route('profile.battlenet.unlink'));

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('status', __('controller.battlenet.flash.unlink_successful'));
        $this->assertModelMissing($userBattleNetAccount);
        $this->assertFalse(UserCharacter::query()->where('user_battle_net_account_id', $userBattleNetAccount->id)->exists());
        $this->assertModelExists($otherCharacter);
    }

    #[Test]
    public function unlink_givenALinkedAccount_locksTheAccountBeforeDeletingItsCharacters(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->createCharacter($this->createAccount($user));
        /** @var list<string> $queries */
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            if ($query->connection->transactionLevel() > 0 && preg_match('/`user_(battle_net_accounts|characters|character_best_runs|character_season_scores)`/', $query->sql) === 1) {
                $queries[] = $query->sql;
            }
        });

        // Act
        $this->actingAs($user)->delete(route('profile.battlenet.unlink'));

        // Assert
        $this->assertCount(6, $queries);
        $this->assertMatchesRegularExpression('/^select .* from `user_battle_net_accounts` .* for update$/', $queries[0]);
        $this->assertMatchesRegularExpression('/^select .* from `user_characters` .* for update$/', $queries[1]);
        $this->assertStringStartsWith('delete from `user_character_best_runs`', $queries[2]);
        $this->assertStringStartsWith('delete from `user_character_season_scores`', $queries[3]);
        $this->assertStringStartsWith('delete from `user_characters`', $queries[4]);
        $this->assertStringStartsWith('delete from `user_battle_net_accounts`', $queries[5]);
    }

    #[Test]
    public function callback_givenACharacterThatIsGone_locksItBeforeDeletingItsRuns(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battle_net_account_id' => self::ACCOUNT_ID]);
        $this->createCharacter($userBattleNetAccount, ['blizzard_character_id' => 2]);
        $this->fakeCharacters([GameServerRegion::EUROPE => [$this->character(['id' => 1])]]);
        /** @var list<string> $queries */
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            if ($query->connection->transactionLevel() > 0 && preg_match('/^(select .* for update$|delete from `user_character)/', $query->sql) === 1) {
                $queries[] = $query->sql;
            }
        });

        // Act
        $this->linkAccount($user);

        // Assert
        $this->assertCount(7, $queries);
        $this->assertMatchesRegularExpression('/^select .* from `user_battle_net_accounts` .* for update$/', $queries[0]);
        $this->assertMatchesRegularExpression('/^select .* from `user_characters` .* for update$/', $queries[1]);
        // The runs and scores of renamed characters, none here
        $this->assertStringStartsWith('delete from `user_character_best_runs`', $queries[2]);
        $this->assertStringStartsWith('delete from `user_character_season_scores`', $queries[3]);
        $this->assertStringStartsWith('delete from `user_character_best_runs`', $queries[4]);
        $this->assertStringStartsWith('delete from `user_character_season_scores`', $queries[5]);
        $this->assertStringStartsWith('delete from `user_characters`', $queries[6]);
    }

    #[Test]
    public function updatePublicCharacter_givenAnotherChoice_showsOnlyThatCharacter(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user);
        $this->createCharacter($userBattleNetAccount, ['public_user_id' => $user->id]);
        $userCharacter = $this->createCharacter($userBattleNetAccount);

        // Act
        $response = $this->actingAs($user)->patch(route('profile.battlenet.publiccharacter.update'), ['user_character_id' => $userCharacter->id]);

        // Assert
        $response->assertSessionHas('status', __('controller.battlenet.flash.public_character_saved', ['character' => $userCharacter->name]));
        $this->assertSame([$userCharacter->id], $user->characters()->whereNotNull('public_user_id')->pluck('id')->all());
    }

    #[Test]
    public function updatePublicCharacter_givenNone_makesEveryCharacterPrivate(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->createCharacter($this->createAccount($user), ['public_user_id' => $user->id]);

        // Act
        $response = $this->actingAs($user)->patch(route('profile.battlenet.publiccharacter.update'), ['user_character_id' => '']);

        // Assert
        $response->assertSessionHas('status', __('controller.battlenet.flash.public_character_cleared'));
        $this->assertFalse($user->publicCharacter()->exists());
    }

    #[Test]
    public function updatePublicCharacter_givenTheCharacterOfAnotherUser_isRejected(): void
    {
        // Arrange
        $user            = $this->createUser();
        $publicCharacter = $this->createCharacter($this->createAccount($user), ['public_user_id' => $user->id]);
        $otherCharacter  = $this->createCharacter($this->createAccount($this->createUser()));

        // Act
        $response = $this->actingAs($user)->patch(route('profile.battlenet.publiccharacter.update'), ['user_character_id' => $otherCharacter->id]);

        // Assert
        $response->assertSessionHasErrors('user_character_id');
        $this->assertNull($otherCharacter->refresh()->public_user_id);
        $this->assertSame($user->id, $publicCharacter->refresh()->public_user_id);
    }

    #[Test]
    #[DataProvider('routes_dataProvider')]
    public function route_givenAGuest_isSentToTheLogin(string $method, string $routeName): void
    {
        // Act
        $response = $this->call($method, route($routeName));

        // Assert
        $response->assertRedirect(route('login'));
        $response->assertSessionMissing(PendingBattleNetLink::SESSION_KEY);
    }

    #[Test]
    public function unlink_givenAGuest_isSentToTheLogin(): void
    {
        // Act
        $response = $this->delete(route('profile.battlenet.unlink'));

        // Assert
        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function unlink_givenTheFlagIsOffAndNoLinkedAccount_isNotFound(): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, false);

        // Act
        $response = $this->actingAs($this->createUser())->delete(route('profile.battlenet.unlink'));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function unlink_givenTheFlagIsOffAndALinkedAccount_deletesIt(): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, false);
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user);
        $userCharacter        = $this->createCharacter($userBattleNetAccount);

        // Act
        $response = $this->actingAs($user)->delete(route('profile.battlenet.unlink'));

        // Assert
        $response->assertSessionHas('status', __('controller.battlenet.flash.unlink_successful'));
        $this->assertModelMissing($userBattleNetAccount);
        $this->assertModelMissing($userCharacter);
    }

    #[Test]
    #[DataProvider('routes_dataProvider')]
    public function route_givenTheFlagIsOff_isNotFound(string $method, string $routeName): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, false);
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user);

        // Act
        $response = $this->actingAs($user)->call($method, route($routeName));

        // Assert
        $response->assertNotFound();
        $this->assertModelExists($userBattleNetAccount);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function routes_dataProvider(): array
    {
        return [
            'link'             => ['POST', 'profile.battlenet.link'],
            'callback'         => ['GET', 'profile.battlenet.callback'],
            'public character' => ['PATCH', 'profile.battlenet.publiccharacter.update'],
        ];
    }

    #[Test]
    public function callback_givenReadOnlyMode_changesNothing(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->fakeGrant();
        $state = $this->startLink($user);
        $this->setReadOnly(true);

        // Act
        $response = $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));

        // Assert
        $response->assertRedirect($this->getTabUrl());
        $response->assertSessionHas('warning', __('controller.battlenet.flash.read_only_mode_enabled'));
        $this->assertSame([], $this->battleNetRequests);
        $this->assertFalse($user->battleNetAccount()->exists());
    }

    #[Test]
    public function link_givenReadOnlyMode_isUnavailable(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->setReadOnly(true);

        // Act
        $response = $this->actingAs($user)->post(route('profile.battlenet.link'), ['region' => GameServerRegion::EUROPE]);

        // Assert
        $response->assertServiceUnavailable();
        $response->assertSessionMissing(PendingBattleNetLink::SESSION_KEY);
    }

    #[Test]
    public function profile_givenNoLinkedAccount_offersToLinkThroughEveryRegionButChina(): void
    {
        // Act
        $response = $this->actingAs($this->createUser())->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('action="%s"', route('profile.battlenet.link')), false);
        $response->assertSee('Raider.IO may then add or update them on its own site');
        $regionSelect = $this->getElement($response, '/<select[^>]*id="battlenet_link_region".*<\/select>/sU');
        preg_match_all('/value="(\w+)"/', $regionSelect, $matches);
        $this->assertSame(['us', 'eu', 'tw', 'kr'], $matches[1]);
        $response->assertDontSee(route('profile.battlenet.unlink') . '"', false);
    }

    #[Test]
    public function profile_givenALinkedAccount_listsTheCharactersNearTheLevelCap(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user, ['battletag' => 'Tester#1234']);
        $this->createCharacter($userBattleNetAccount, ['name' => 'Atthreshold', 'level' => 80, 'realm_name' => 'Argent Dawn']);
        $this->createCharacter($userBattleNetAccount, ['name' => 'Atcap', 'level' => 90]);
        $this->createCharacter($userBattleNetAccount, ['name' => 'Belowthreshold', 'level' => 79]);
        $this->createCharacter($this->createAccount($this->createUser()), ['name' => 'Someoneelses', 'level' => 90]);

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee('Tester#1234');
        $table = $this->getElement($response, '/<table id="profile_battlenet_characters_table".*<\/table>/sU');
        $this->assertMatchesRegularExpression('/Atcap.*Atthreshold.*Argent Dawn/s', $table);
        $this->assertStringContainsString('background-color: #', $table);
        $response->assertDontSee('Belowthreshold');
        $response->assertDontSee('Someoneelses');
        // Nothing is public by default
        $this->assertStringNotContainsString(
            'selected',
            $this->getElement($response, '/<select[^>]*id="battlenet_public_character".*<\/select>/sU'),
        );
    }

    #[Test]
    public function profile_givenAPublicCharacterBelowTheThreshold_stillShowsWhatIsPublic(): void
    {
        // Arrange
        $user          = $this->createUser();
        $userCharacter = $this->createCharacter($this->createAccount($user), ['name' => 'Lowbie', 'level' => 10, 'public_user_id' => $user->id]);

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $this->assertMatchesRegularExpression(
            sprintf('/value="%d"\s+selected/', $userCharacter->id),
            $this->getElement($response, '/<select[^>]*id="battlenet_public_character".*<\/select>/sU'),
        );
    }

    #[Test]
    public function profile_givenTheFlagIsOff_hasNoTab(): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, false);
        $user = $this->createUser();

        // Act
        $response = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $response->assertSee('id="patreon"', false);
        $response->assertDontSee('#battlenet"', false);
        $response->assertDontSee('id="battlenet"', false);
    }

    #[Test]
    public function profile_givenALinkedAccount_saysDeletingTheUserDeletesTheCharacters(): void
    {
        // Arrange
        $user                 = $this->createUser();
        $userBattleNetAccount = $this->createAccount($user);
        $this->createCharacter($userBattleNetAccount);
        $this->createCharacter($userBattleNetAccount);

        // Act
        $consequences = $user->getDeleteConsequences();
        $response     = $this->actingAs($user)->get(route('profile.edit'));

        // Assert
        $this->assertSame(['unlinked' => true, 'character_delete_count' => 2], $consequences['battle_net']);
        $response->assertSee(trans_choice('view_profile.edit.account_delete_consequence_battlenet', 2));
    }

    #[Test]
    public function privacyPage_givenAnyVisitor_namesTheBattleNetData(): void
    {
        // Act
        $response = $this->get(route('legal.privacy'));

        // Assert
        $response->assertOk();
        $response->assertSee('BattleTag');
        $response->assertSee('been part of Raider.IO since July 2023');
        $response->assertSee('score of each linked character near the level cap at Raider.IO');
        $response->assertSee('it may add or update the character on its own site');
    }

    /**
     * Goes through the whole flow, with Battle.net granting $scope.
     *
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function linkAccount(User $user, string $region = GameServerRegion::EUROPE, ?string $scope = self::SCOPES): TestResponse
    {
        $this->fakeGrant($scope);
        $state = $this->startLink($user, $region);

        return $this->get(route('profile.battlenet.callback', ['code' => self::AUTHORIZATION_CODE, 'state' => $state]));
    }

    /**
     * @return string The state Battle.net hands back
     */
    private function startLink(User $user, string $region = GameServerRegion::EUROPE): string
    {
        $response = $this->actingAs($user)->post(route('profile.battlenet.link'), ['region' => $region]);

        return $this->getRedirectQuery($response)['state'];
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     *
     * @return array<string, string>
     */
    private function getRedirectQuery(TestResponse $response): array
    {
        return $this->parseQuery((string)parse_url((string)$response->headers->get('Location'), PHP_URL_QUERY));
    }

    /**
     * @return array<string, string>
     */
    private function parseQuery(string $queryString): array
    {
        parse_str($queryString, $query);

        /** @var array<string, string> $query */
        return $query;
    }

    private function fakeGrant(?string $scope = self::SCOPES): void
    {
        $this->battleNet->append(
            $this->jsonResponse(['access_token' => self::ACCESS_TOKEN, 'scope' => $scope]),
            $this->accountResponse(),
        );
    }

    private function accountResponse(): Response
    {
        return $this->jsonResponse(['sub' => (string)self::ACCOUNT_ID, 'id' => self::ACCOUNT_ID, 'battletag' => 'Tester#1234']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function jsonResponse(array $body): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, array<int|string, mixed>|int> $regions The characters, the whole answer or the error status, per region; no characters for the others
     */
    private function fakeCharacters(array $regions): void
    {
        Http::fake(function (ClientRequest $request) use ($regions) {
            $this->assertTrue($request->hasHeader('Authorization', sprintf('Bearer %s', self::ACCESS_TOKEN)));
            $answer = $regions[explode('.', (string)parse_url($request->url(), PHP_URL_HOST))[0]] ?? 404;

            return match (true) {
                is_int($answer)                => Http::response([], $answer),
                isset($answer['wow_accounts']) => Http::response($answer),
                default                        => Http::response(['wow_accounts' => [['id' => 1, 'characters' => $answer]]]),
            };
        });
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function character(array $attributes = []): array
    {
        return [
            'id'             => 100,
            'name'           => 'Testmage',
            'realm'          => ['name' => 'Area 52', 'slug' => 'area-52'],
            'playable_class' => ['id' => 8],
            'playable_race'  => ['id' => 1],
            'faction'        => ['type' => 'ALLIANCE'],
            'level'          => 90,
            ...$attributes,
        ];
    }

    private function getTabUrl(): string
    {
        return sprintf('%s#battlenet', route('profile.edit'));
    }

    private function createUser(): User
    {
        $user          = User::factory()->create(['legal_agreed' => true]);
        $this->users[] = $user;
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createAccount(User $user, array $attributes = []): UserBattleNetAccount
    {
        return UserBattleNetAccount::factory()->create(['user_id' => $user->id, ...$attributes]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCharacter(UserBattleNetAccount $userBattleNetAccount, array $attributes = []): UserCharacter
    {
        return UserCharacter::factory()->forAccount($userBattleNetAccount)->create($attributes);
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     */
    private function getElement(TestResponse $response, string $pattern): string
    {
        $this->assertSame(1, preg_match($pattern, (string)$response->getContent(), $matches));

        return $matches[0];
    }

    private function setReadOnly(bool $readOnly): void
    {
        $readOnlyModeService = app(ReadOnlyModeServiceInterface::class);
        $this->originalReadOnly ??= $readOnlyModeService->isReadOnly();
        $readOnlyModeService->setReadOnly($readOnly);
    }
}
