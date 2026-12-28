<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Console\Commands\Scheduler\Patreon\RefreshMembershipStatus;
use App\Logging\StructuredLogging;
use App\Models\Patreon\PatreonSyncRun;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\PatreonClient;
use App\Service\Patreon\PatreonServiceInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Throwable;

/**
 * Every token, code and e-mail address in here holds the word self::SECRET, and no line written to the log may.
 */
#[Group('Patreon')]
#[Group('Logging')]
#[Group(Tier::FULL)]
final class PatreonLogSecretsTest extends PublicTestCase
{
    private const string SECRET = 'hush';

    private const string EMAIL = 'hush-patron@keystone.guru';

    private const array TOKENS = ['access_token' => 'hush-access', 'refresh_token' => 'hush-refresh', 'expires_in' => 3600, 'scope' => 'identity'];

    private const array CAMPAIGN = ['data' => ['id' => '2102279', 'type' => 'campaign'], 'included' => []];

    private const array MEMBERSHIP = [
        'id'            => 'our-member',
        'type'          => 'member',
        'attributes'    => ['email' => self::EMAIL],
        'relationships' => ['campaign' => ['data' => ['id' => '2102279', 'type' => 'campaign']]],
    ];

    /** @var array<int, string> */
    private array $lines = [];

    private ?User $user = null;

    private ?PatreonUserLink $adminLink = null;

    private ?int $previousAdminLinkId = null;

    private int $lastSyncRunId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lastSyncRunId = (int)PatreonSyncRun::query()->max('id');
        config([
            'app.log_level' => 'debug',
            // A channel below LOG_LEVEL drops a line before MessageLogged is fired
            'logging.default'                      => 'patreon_log_secrets',
            'logging.channels.patreon_log_secrets' => ['driver' => 'monolog', 'handler' => TestHandler::class, 'level' => 'debug'],
            'keystoneguru.patreon.campaign_id'     => 2102279,
            'keystoneguru.patreon.oauth.secret'    => 'hush-client-secret',
            'keystoneguru.patreon.oauth.client_id' => 'client-id',
        ]);
        StructuredLogging::flushConfigCache();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            StructuredLogging::flushConfigCache();
            PatreonSyncRun::query()->where('id', '>', $this->lastSyncRunId)->delete();

            if ($this->adminLink !== null) {
                User::query()->whereKey(1)->update(['patreon_user_link_id' => $this->previousAdminLinkId]);
                PatreonUserLink::query()->whereKey($this->adminLink->id)->delete();
            }

            if ($this->user !== null) {
                PatreonUserLink::query()->where('user_id', $this->user->id)->get()->each->delete();
                $this->user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param array<string, mixed> $answers
     */
    #[Test]
    #[DataProvider('linkProvider')]
    public function linkToUserAccount_givenAnAnswer_logsNoTokenCodeOrEmailAddress(array $answers, string $expectedEvent): void
    {
        // Arrange
        $this->linkAdmin();
        $this->user = User::factory()->create(['email' => 'hush-user@keystone.guru']);
        $this->fakePatreon([
            'token'    => self::TOKENS,
            'identity' => [
                'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::EMAIL, 'is_email_verified' => true]],
                'included' => [self::MEMBERSHIP],
            ],
            'campaign' => self::CAMPAIGN,
            ...$answers,
        ]);

        // Act
        app(PatreonServiceInterface::class)->linkToUserAccount($this->user, 'hush-code', 'https://keystone.guru/patreon-link');

        // Assert
        $this->assertNoSecretLogged($expectedEvent);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function linkProvider(): array
    {
        return [
            'linked'                      => [[], 'createPatreonUserLinkSuccessful'],
            'no answer for the code'      => [['token' => false], 'sendNoAnswer'],
            'a used code'                 => [['token' => ['error' => 'invalid_grant']], 'linkToUserAccountSessionExpired'],
            'a token no header can carry' => [['token' => ['access_token' => "hush\naccess"] + self::TOKENS], 'sendNoAnswer'],
            'no answer for the identity'  => [['identity' => false], 'sendNoAnswer'],
            'no answer for the campaign'  => [['campaign' => false], 'loadCampaignBenefitsRetrieveTiersErrors'],
        ];
    }

    /**
     * @param array<string, mixed> $answers
     */
    #[Test]
    #[DataProvider('syncProvider')]
    public function refreshMembers_givenAnAnswer_logsNoTokenOrEmailAddress(array $answers, string $expectedEvent): void
    {
        // Arrange
        $this->linkAdmin(isTokenExpired: true);
        $this->fakePatreon([
            'token'    => self::TOKENS,
            'campaign' => self::CAMPAIGN,
            'members'  => ['data' => [self::MEMBERSHIP]],
            ...$answers,
        ]);

        // Act
        $this->artisan(RefreshMembershipStatus::class)->run();

        // Assert
        $this->assertNoSecretLogged($expectedEvent);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function syncProvider(): array
    {
        return [
            'synced'                         => [[], 'applyPaidBenefitsForMemberCannotFindPatreonData'],
            'no answer for the admin token'  => [['token' => false], 'sendNoAnswer'],
            'a used refresh token'           => [['token' => ['error' => 'invalid_grant']], 'loadAdminUserRefreshTokenRejected'],
            'tokens without an expiry'       => [['token' => ['access_token' => 'hush-access', 'refresh_token' => 'hush-refresh']], 'loadAdminUserExpiresInNotSet'],
            'no answer for the members'      => [['members' => false], 'loadCampaignTiersRetrieveMembersErrors'],
            'members that are not all there' => [['members' => sprintf('{"data":[{"email":"%s"', self::EMAIL)], 'getAllPagesUnknownResponse'],
        ];
    }

    /**
     * @param array<string, array<string, mixed>|string|false> $answers The answer per kind of request, false for none.
     */
    private function fakePatreon(array $answers): void
    {
        $client = new Client(['handler' => static function (RequestInterface $request) use ($answers): PromiseInterface {
            $uri    = (string)$request->getUri();
            $answer = $answers[match (true) {
                str_contains($uri, '/token')   => 'token',
                str_contains($uri, 'identity') => 'identity',
                str_contains($uri, '/members') => 'members',
                default                        => 'campaign',
            }];

            if ($answer === false) {
                throw new ConnectException(
                    sprintf('cURL error 28 for %s %s', $request->getHeaderLine('Authorization'), $request->getBody()),
                    $request,
                    null,
                    ['errno' => CURLE_OPERATION_TIMEDOUT, 'error' => 'Operation timed out'],
                );
            }

            return Create::promiseFor(new Response(200, [], is_string($answer) ? $answer : json_encode($answer, JSON_THROW_ON_ERROR)));
        }]);

        $this->app->instance(PatreonClient::class, new PatreonClient($client, app(PatreonApiServiceLoggingInterface::class)));

        Event::listen(MessageLogged::class, function (MessageLogged $logged): void {
            $context = $logged->context;
            array_walk_recursive($context, static function (mixed &$value): void {
                $value = $value instanceof Throwable ? sprintf('%s: %s', $value::class, $value->getMessage()) : $value;
            });
            $this->lines[] = sprintf('%s %s', $logged->message, json_encode($context, JSON_THROW_ON_ERROR));
        });
    }

    private function linkAdmin(bool $isTokenExpired = false): void
    {
        $admin                     = User::findOrFail(1);
        $this->previousAdminLinkId = $admin->patreon_user_link_id;
        $this->adminLink           = PatreonUserLink::factory()->create([
            'user_id'       => $admin->id,
            'email'         => 'hush-admin@keystone.guru',
            'access_token'  => 'hush-admin-access',
            'refresh_token' => 'hush-admin-refresh',
            'expires_at'    => $isTokenExpired ? now()->subDay() : now()->addDay(),
        ]);
        $admin->update(['patreon_user_link_id' => $this->adminLink->id]);
    }

    private function assertNoSecretLogged(string $expectedEvent): void
    {
        $log = implode("\n", $this->lines);

        $this->assertStringContainsString(sprintf('::%s ', $expectedEvent), $log);
        $this->assertStringNotContainsStringIgnoringCase(self::SECRET, $log);
    }
}
