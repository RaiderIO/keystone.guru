<?php

namespace Tests\Unit\App\Logging;

use App\Logging\SensitiveDataRedactor;
use App\Logging\Sentry\BeforeSend;
use App\Logging\Sentry\SensitiveDataScrubber;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Sentry\UserDataBag;
use Tests\TestCases\PublicTestCase;

#[Group('Logging')]
final class SentrySensitiveDataScrubberTest extends PublicTestCase
{
    private const string LEAKED_EMAIL = 'leaky.user@example.com';

    private const string LEAKED_PASSWORD_HASH = '$2y$12$K3xQ9vLmT7pRw2sYz8aBcOeFgHiJkLmNoPqRsTuVwXyZ0123456789';

    #[Test]
    public function apply_givenExceptionQuotingAThumbnailCommandLine_redactsTheSecretAndKeepsOtherParameters(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setExceptions([
            new ExceptionDataBag(new RuntimeException(
                "The process \"'node' 'route_thumbnail.js' 'https://keystone.guru/route/x/abc/x/preview/4?secret=c0ffee&z=1&killzonepathweight=3' '/tmp/abc.png'\" exceeded the timeout of 60 seconds.",
            )),
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        $value = $result->getExceptions()[0]->getValue();
        self::assertStringNotContainsString('c0ffee', $value);
        self::assertStringContainsString('?secret=[Filtered]&z=1&killzonepathweight=3', $value);
    }

    #[Test]
    public function apply_givenQueryExceptionWithSensitiveBindings_replacesItsValueWithTheSqlWithoutTheBindings(): void
    {
        // Arrange
        $queryException = $this->createQueryExceptionWithSensitiveBindings();
        $event          = Event::createEvent();
        $event->setExceptions([
            new ExceptionDataBag($queryException->getPrevious() ?? $queryException),
            new ExceptionDataBag($queryException),
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, EventHint::fromArray(['exception' => $queryException]));
        self::assertNotNull($result);

        // Assert
        $value = $result->getExceptions()[1]->getValue();
        self::assertStringNotContainsString(self::LEAKED_EMAIL, $value);
        self::assertStringNotContainsString(self::LEAKED_PASSWORD_HASH, $value);
        self::assertStringContainsString('SQLSTATE[HY000]', $value);
        self::assertStringContainsString('insert into `users` (`email`, `password`) values (?, ?)', $value);
    }

    #[Test]
    public function apply_givenDriverErrorQuotingABoundValue_redactsTheValueInTheDriverException(): void
    {
        // Arrange
        $driverException = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'leaky.user@example.com' for key 'users_email_unique'");
        $queryException  = new QueryException('mysql::write', 'insert into `users` (`email`) values (?)', [self::LEAKED_EMAIL], $driverException);
        $event           = Event::createEvent();
        $event->setExceptions([new ExceptionDataBag($driverException), new ExceptionDataBag($queryException)]);

        // Act
        $result = SensitiveDataScrubber::apply($event, EventHint::fromArray(['exception' => $queryException]));
        self::assertNotNull($result);

        // Assert
        self::assertSame(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '?' for key 'users_email_unique'",
            $result->getExceptions()[0]->getValue(),
        );
    }

    /**
     * The SDK records each frame's function arguments, and every database frame below the query builder takes the
     * bindings as `$bindings`.
     */
    #[Test]
    public function apply_givenStackFrameHoldingQueryBindings_redactsTheBindingsAndKeepsTheQuery(): void
    {
        // Arrange
        $queryException = $this->createQueryExceptionWithSensitiveBindings();
        $sql            = $queryException->getSql();
        $event          = Event::createEvent();
        $event->setExceptions([
            new ExceptionDataBag($queryException, new Stacktrace([
                new Frame('Illuminate\\Database\\Connection::runQueryCallback', 'Connection.php', 838, null, null, [
                    'query'    => $sql,
                    'bindings' => [self::LEAKED_EMAIL, self::LEAKED_PASSWORD_HASH],
                ]),
            ])),
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, EventHint::fromArray(['exception' => $queryException]));
        self::assertNotNull($result);

        // Assert
        $vars = $result->getExceptions()[0]->getStacktrace()?->getFrames()[0]->getVars();
        self::assertSame(['query' => $sql, 'bindings' => SensitiveDataRedactor::FILTERED], $vars);
    }

    #[Test]
    public function apply_givenLogContextUrlWithOAuthCodeAndState_redactsBoth(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setExtra([
            'log_context' => [
                'correlationId' => 'f8a731e0',
                'url'           => 'https://keystone.guru/patreon-link?code=oauthcode123&state=oauthstate456',
            ],
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame([
            'log_context' => [
                'correlationId' => 'f8a731e0',
                'url'           => 'https://keystone.guru/patreon-link?code=[Filtered]&state=[Filtered]',
            ],
        ], $result->getExtra());
    }

    #[Test]
    public function apply_givenSensitiveKeysInNestedContexts_redactsTheirValuesOnly(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setContext('laravel', [
            'structured:patreonservicelogging::linktouseraccounttokens' => [
                'tokens' => [
                    'access_token'  => 'access123',
                    'Refresh_Token' => 'refresh456',
                    'scope'         => 'identity',
                    'expires_in'    => 2678400,
                ],
            ],
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame([
            'tokens' => [
                'access_token'  => '[Filtered]',
                'Refresh_Token' => '[Filtered]',
                'scope'         => 'identity',
                'expires_in'    => 2678400,
            ],
        ], $result->getContexts()['laravel']['structured:patreonservicelogging::linktouseraccounttokens']);
    }

    #[Test]
    public function apply_givenRequestQueryString_redactsSensitiveParameters(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setRequest([
            'url'          => 'https://keystone.guru/patreon-link',
            'method'       => 'GET',
            'query_string' => 'code=oauthcode123&state=oauthstate456&utm_source=mail',
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame(
            'code=[Filtered]&state=[Filtered]&utm_source=mail',
            $result->getRequest()['query_string'],
        );
        self::assertSame('https://keystone.guru/patreon-link', $result->getRequest()['url']);
    }

    #[Test]
    public function apply_givenRequestCapturedWithDefaultPii_stripsCookiesCredentialHeadersAndIpButKeepsTheUserId(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setRequest([
            'url'     => 'https://keystone.guru/profile/password',
            'method'  => 'POST',
            'cookies' => ['keystoneguru_session' => 'sessioncookie123', 'XSRF-TOKEN' => 'xsrfcookie456'],
            'headers' => [
                'cookie'           => ['keystoneguru_session=sessioncookie123'],
                'authorization'    => ['Basic YXBpdXNlcjphcGlwYXNz'],
                'x-forwarded-for'  => ['198.51.100.23'],
                'cf-connecting-ip' => ['198.51.100.23'],
                'user-agent'       => ['phpunit-agent'],
            ],
            'env'  => ['REMOTE_ADDR' => '198.51.100.23'],
            'data' => [
                '_token'               => 'formtoken345',
                'current_password'     => 'currentpass678',
                'new_password'         => 'newpass901',
                'new_password-confirm' => 'newpass901',
                'code'                 => 'oauthcode789',
                'title'                => 'My route',
            ],
        ]);
        $event->setUser(UserDataBag::createFromUserIdentifier(5)->setIpAddress('198.51.100.23'));

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame([
            'url'     => 'https://keystone.guru/profile/password',
            'method'  => 'POST',
            'headers' => [
                'cookie'           => '[Filtered]',
                'authorization'    => '[Filtered]',
                'x-forwarded-for'  => '[Filtered]',
                'cf-connecting-ip' => '[Filtered]',
                'user-agent'       => ['phpunit-agent'],
            ],
            'env'  => ['REMOTE_ADDR' => '[Filtered]'],
            'data' => [
                '_token'               => '[Filtered]',
                'current_password'     => '[Filtered]',
                'new_password'         => '[Filtered]',
                'new_password-confirm' => '[Filtered]',
                'code'                 => '[Filtered]',
                'title'                => 'My route',
            ],
        ], $result->getRequest());
        $user = $result->getUser();
        self::assertNotNull($user);
        self::assertSame(5, $user->getId());
        self::assertNull($user->getIpAddress());
    }

    #[Test]
    public function apply_givenBreadcrumbWithSensitiveMessageAndMetadata_redactsBoth(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setBreadcrumb([
            new Breadcrumb(
                Breadcrumb::LEVEL_INFO,
                Breadcrumb::TYPE_DEFAULT,
                'log.debug',
                'GET https://keystone.guru/patreon-link?code=oauthcode123',
                ['password' => 'hunter2', 'url' => 'https://keystone.guru/x?token=abc&page=2', 'count' => 3],
            ),
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        $breadcrumb = $result->getBreadcrumbs()[0];
        self::assertSame('GET https://keystone.guru/patreon-link?code=[Filtered]', $breadcrumb->getMessage());
        self::assertSame([
            'password' => '[Filtered]',
            'url'      => 'https://keystone.guru/x?token=[Filtered]&page=2',
            'count'    => 3,
        ], $breadcrumb->getMetadata());
    }

    #[Test]
    public function apply_givenMessageEventWithSensitiveUrl_redactsTheMessage(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setMessage('Request to https://keystone.guru/x?signature=abc123 failed');

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame('Request to https://keystone.guru/x?signature=[Filtered] failed', $result->getMessage());
    }

    #[Test]
    public function apply_givenBreadcrumbWithRaiderIOAccessKeyUrl_redactsTheAccessKey(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setBreadcrumb([
            new Breadcrumb(
                Breadcrumb::LEVEL_INFO,
                Breadcrumb::TYPE_DEFAULT,
                'log.info',
                'getCombatLogSegmentsForRunNotYetAvailable',
                [
                    'url'        => 'https://raider.io/api/v1/live-tracking/mythic-plus/combatlog-segments?season=season-tww-3&keystone_run_id=12&access_key=rioaccess123',
                    'access_key' => 'rioaccess123',
                ],
            ),
        ]);

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        self::assertSame([
            'url'        => 'https://raider.io/api/v1/live-tracking/mythic-plus/combatlog-segments?season=season-tww-3&keystone_run_id=12&access_key=[Filtered]',
            'access_key' => '[Filtered]',
        ], $result->getBreadcrumbs()[0]->getMetadata());
    }

    #[Test]
    public function scrubString_givenPresignedS3Url_redactsTheSigningParameters(): void
    {
        // Arrange
        $url = 'https://bucket.s3.amazonaws.com/log.zip?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIDEXAMPLE%2F20261110%2Fus-east-1%2Fs3%2Faws4_request&X-Amz-Security-Token=sessiontoken123&X-Amz-Signature=deadbeef&X-Amz-Expires=300';

        // Act
        $result = SensitiveDataRedactor::scrubString($url);

        // Assert
        self::assertSame(
            'https://bucket.s3.amazonaws.com/log.zip?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=[Filtered]&X-Amz-Security-Token=[Filtered]&X-Amz-Signature=[Filtered]&X-Amz-Expires=300',
            $result,
        );
    }

    #[Test]
    #[DataProvider('scrubString_nonSensitiveStrings_provider')]
    public function scrubString_givenNoSensitiveParameter_returnsTheStringUnchanged(string $value): void
    {
        // Act
        $result = SensitiveDataRedactor::scrubString($value);

        // Assert
        self::assertSame($value, $result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function scrubString_nonSensitiveStrings_provider(): array
    {
        return [
            'plain message'              => ['PatreonServiceLogging::linkToUserAccountIdentityIncludedNotSet'],
            'url without query'          => ['https://keystone.guru/patreon-link'],
            'non-sensitive query'        => ['https://keystone.guru/routes?page=2&sort=rating'],
            'parameter name as a suffix' => ['https://keystone.guru/x?barcode=123&zipcode=456'],
        ];
    }

    #[Test]
    #[DataProvider('scrubString_obfuscatedSensitiveParameters_provider')]
    public function scrubString_givenSensitiveParameterSpelledTheWayPhpStillDecodes_redactsIt(string $value, string $expected): void
    {
        // Act
        $result = SensitiveDataRedactor::scrubString($value);

        // Assert
        self::assertSame($expected, $result);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function scrubString_obfuscatedSensitiveParameters_provider(): array
    {
        return [
            'percent-encoded name' => [
                'https://keystone.guru/route/x/abc/x/preview/4?%73ecret=c0ffee&z=1',
                'https://keystone.guru/route/x/abc/x/preview/4?%73ecret=[Filtered]&z=1',
            ],
            'percent-encoded query string' => [
                'c%6Fde=oauthcode123&st%61te=oauthstate456&page=2',
                'c%6Fde=[Filtered]&st%61te=[Filtered]&page=2',
            ],
            'upper-case name' => [
                "'https://keystone.guru/x?SECRET=c0ffee'",
                "'https://keystone.guru/x?SECRET=[Filtered]'",
            ],
            'array name' => [
                'https://keystone.guru/x?secret[]=c0ffee&secret%5B0%5D=beef',
                'https://keystone.guru/x?secret[]=[Filtered]&secret%5B0%5D=[Filtered]',
            ],
            'dotted name' => [
                'https://keystone.guru/x?access.token=abc&refresh%20token=def',
                'https://keystone.guru/x?access.token=[Filtered]&refresh%20token=[Filtered]',
            ],
        ];
    }

    #[Test]
    public function apply_givenUserWithEmail_masksTheEmailAndKeepsIdAndUsername(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromArray(['id' => 12, 'username' => 'Wotuu', 'email' => 'wotuu@example.com']));

        // Act
        $result = SensitiveDataScrubber::apply($event, null);
        self::assertNotNull($result);

        // Assert
        $user = $result->getUser();
        self::assertNotNull($user);
        self::assertSame('wo***@example.com', $user->getEmail());
        self::assertSame(12, $user->getId());
        self::assertSame('Wotuu', $user->getUsername());
    }

    #[Test]
    public function beforeSend_givenSensitiveLogContext_scrubsIt(): void
    {
        // Arrange
        $event = Event::createEvent();
        $event->setExtra(['log_context' => ['url' => 'https://keystone.guru/patreon-link?code=oauthcode123']]);

        // Act
        $result = BeforeSend::apply($event, EventHint::fromArray([]));

        // Assert
        self::assertNotNull($result);
        self::assertSame(
            ['log_context' => ['url' => 'https://keystone.guru/patreon-link?code=[Filtered]']],
            $result->getExtra(),
        );
    }

    private function createQueryExceptionWithSensitiveBindings(): QueryException
    {
        return new QueryException(
            'mysql::write',
            'insert into `users` (`email`, `password`) values (?, ?)',
            [self::LEAKED_EMAIL, self::LEAKED_PASSWORD_HASH],
            new PDOException("SQLSTATE[HY000]: General error: 1364 Field 'name' doesn't have a default value"),
        );
    }
}
