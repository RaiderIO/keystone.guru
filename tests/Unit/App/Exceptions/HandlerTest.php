<?php

namespace Tests\Unit\App\Exceptions;

use App\Exceptions\Handler;
use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use App\Exceptions\Logging\HandlerLoggingInterface;
use App\Exceptions\ThumbnailRenderFailedException;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Service\CombatLog\Exceptions\CombatLogSegmentDownloadFailedException;
use App\Service\KillZone\Exceptions\KillZoneNotFoundException;
use App\Service\Notification\Exceptions\NotificationNotVisibleException;
use App\Service\Team\Exceptions\TeamMemberRemovalFailedException;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use ReflectionProperty;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\Attributes\NeedsFullApplication;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Throwable;

#[Group('Exceptions')]
#[Group('Handler')]
class HandlerTest extends PublicTestCase
{
    /**
     * The async ContextEvent broadcast job (killzone/route/mapping-version presence updates) is
     * reported to Sentry on every queue attempt, even ones a retry later succeeds on - a DNS lookup
     * failure reaching the broadcast server is a transient environment issue, not an
     * application defect, so it must never reach the reportable pipeline.
     */
    #[Test]
    public function report_GivenBroadcastExceptionFromDnsResolutionFailure_ShouldNotInvokeReportCallbacks(): void
    {
        // Arrange
        $handler       = app()->make(Handler::class);
        $callbackCalls = 0;
        $handler->reportable(function (BroadcastException $e) use (&$callbackCalls) {
            $callbackCalls++;

            return false;
        });

        // Act
        $handler->report(new BroadcastException('Pusher error: cURL error 6: Could not resolve host: staging-reverb.svc.local.'));

        // Assert
        self::assertSame(0, $callbackCalls);
    }

    /**
     * A genuine (non-DNS) broadcast failure - e.g. bad credentials or an oversized payload - must
     * still surface normally; only the specific transient DNS-resolution failure is suppressed.
     */
    #[Test]
    #[Group(Tier::FULL)]
    #[NeedsFullApplication('The light exception handler skips the part that writes the report')]
    public function report_GivenBroadcastExceptionFromOtherCause_ShouldInvokeReportCallbacks(): void
    {
        // Arrange
        $handler       = app()->make(Handler::class);
        $callbackCalls = 0;
        $handler->reportable(function (BroadcastException $e) use (&$callbackCalls) {
            $callbackCalls++;

            return false;
        });

        // Act
        $handler->report(new BroadcastException('Pusher error: invalid credentials.'));

        // Assert
        self::assertSame(1, $callbackCalls);
    }

    /**
     * The thumbnail job throws this only to make the queue worker retry; ThumbnailService has already logged the
     * failed render, so it must never reach the reportable pipeline Sentry hooks into.
     */
    #[Test]
    public function report_givenThumbnailRenderFailedException_doesNotInvokeReportCallbacks(): void
    {
        // Arrange
        $handler       = app()->make(Handler::class);
        $callbackCalls = 0;
        $handler->reportable(function (ThumbnailRenderFailedException $e) use (&$callbackCalls) {
            $callbackCalls++;

            return false;
        });

        // Act
        $handler->report(new ThumbnailRenderFailedException('Failed to create thumbnail for dungeon route 1 floor 1 on attempt 1'));

        // Assert
        self::assertSame(0, $callbackCalls);
    }

    /**
     * A crawler requesting a URL whose percent-encoding is truncated makes ValidatePathEncoding throw
     * MalformedUrlException - a 400 HttpException subclass. $dontReport is matched by exact class, so
     * the subclass must be listed itself or the 400 is logged as an uncaught error.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenRequestWithTruncatedPercentEncodedPath_doesNotLogUncaughtException(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::never())->method('uncaughtException');
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);

        // Act
        $response = $this->get('/route/%E0%A4');

        // Assert
        $response->assertBadRequest();
    }

    /**
     * The user caused it and the response tells them so; reporting it would log every bad paste as an error.
     */
    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('convertsToHttpExceptionProvider')]
    public function report_givenExceptionConvertingToHttpException_neitherLogsNorReportsIt(Throwable $exception): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::never())->method('uncaughtException');
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler       = app()->make(Handler::class);
        $callbackCalls = 0;
        $handler->reportable(static function (ConvertsToHttpExceptionInterface $e) use (&$callbackCalls): void {
            $callbackCalls++;
        });

        // Act
        $handler->report($exception);

        // Assert
        self::assertSame(0, $callbackCalls);
    }

    /**
     * @return array<string, array{Throwable}>
     */
    public static function convertsToHttpExceptionProvider(): array
    {
        return [
            'invalid MDT string'         => [new InvalidMDTStringException('not an MDT string')],
            'notification not visible'   => [new NotificationNotVisibleException()],
            'team member removal failed' => [new TeamMemberRemovalFailedException()],
        ];
    }

    #[Test]
    #[Group('full')]
    public function report_givenKillZoneNotFoundException_doesNotLogUncaughtException(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::never())->method('uncaughtException');
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);

        // Act
        app()->make(Handler::class)->report(new KillZoneNotFoundException());

        // Assert - the mock expectation
    }

    /**
     * Control for the tests above: an exception outside $dontReport still reaches uncaughtException
     * once the console guard is lifted, so a "never" expectation there is meaningful.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenUnlistedExceptionOutsideConsole_logsUncaughtException(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::once())
            ->method('uncaughtException')
            ->with(self::anything(), self::anything(), null, null, self::anything(), RuntimeException::class, 'boom', true);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);
        $handler->reportable(static fn(RuntimeException $e): bool => false);

        // Act
        $handler->report(new RuntimeException('boom'));

        // Assert - the mock expectation
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenUnlistedExceptionWithSensitiveRequestInput_masksThatInputInTheUncaughtExceptionRecord(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/profile', 'POST', [
            '_token'                => 'a-csrf-token',
            'password'              => 'hunter2',
            'password_confirmation' => 'hunter2',
            'current_password'      => 'hunter1',
            'new_password'          => 'hunter3',
            'new_password-confirm'  => 'hunter3',
            'name'                  => 'Wotuu',
        ]));
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::once())
            ->method('uncaughtException')
            ->with(self::anything(), self::anything(), null, null, [
                '_token'                => '[Filtered]',
                'password'              => '[Filtered]',
                'password_confirmation' => '[Filtered]',
                'current_password'      => '[Filtered]',
                'new_password'          => '[Filtered]',
                'new_password-confirm'  => '[Filtered]',
                'name'                  => 'Wotuu',
            ], RuntimeException::class, 'boom', true);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);
        $handler->reportable(static fn(RuntimeException $e): bool => false);

        // Act
        $handler->report(new RuntimeException('boom'));

        // Assert - the mock expectation
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenUnlistedExceptionWithSensitiveQueryAndBodyParameters_scrubsTheUrlAndBodyInTheUncaughtExceptionRecord(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/patreon-link?code=oauthcode123&state=oauthstate456&page=2', 'POST', [
            'api_key'        => 'k3y',
            'remember_token' => 'r3member',
            'title'          => 'My route',
        ]));
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::once())
            ->method('uncaughtException')
            ->with(self::anything(), 'http://localhost/patreon-link?code=[Filtered]&page=2&state=[Filtered]', null, null, [
                'api_key'        => '[Filtered]',
                'remember_token' => '[Filtered]',
                'title'          => 'My route',
                'code'           => '[Filtered]',
                'state'          => '[Filtered]',
                'page'           => '2',
            ], RuntimeException::class, 'boom', true);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);
        $handler->reportable(static fn(RuntimeException $e): bool => false);

        // Act
        $handler->report(new RuntimeException('boom'));

        // Assert - the mock expectation
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenTooManyRequestsExceptionForUrlWithToken_logsTheUrlWithTheTokenRedacted(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/ajax/heatmap/data?token=heatmaptoken123&floor=1'));
        $exception      = new TooManyRequestsHttpException();
        $handlerLogging = $this->createStub(HandlerLoggingInterface::class);
        $events         = LoggingFixtures::recordEvents($handlerLogging);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report($exception);

        // Assert
        self::assertSame(['tooManyRequests'], $events->names());
        self::assertSame('http://localhost/ajax/heatmap/data?floor=1&token=[Filtered]', $events->context('tooManyRequests')['url']);
    }

    /**
     * TooManyRequestsHttpException is an HttpException subclass, so the exact-class $dontReport check lets it
     * through; it must land on the tooManyRequests record instead of the error-level uncaught one.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenTooManyRequestsException_logsTooManyRequestsInsteadOfUncaughtException(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/ajax/i2zrVoe/mdtExport'));
        $exception      = new TooManyRequestsHttpException();
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::never())->method('uncaughtException');
        $events = LoggingFixtures::recordEvents($handlerLogging);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report($exception);

        // Assert - besides the mock expectation
        self::assertSame(['tooManyRequests'], $events->names());
        $context = $events->context('tooManyRequests');
        self::assertSame('http://localhost/ajax/i2zrVoe/mdtExport', $context['url']);
        self::assertNull($context['userId']);
        self::assertNull($context['username']);
        self::assertSame($exception, $context['throwable']);
    }

    /**
     * A run's segment failing to download is expected and costs nothing - the run is retried or
     * skipped and its budget given back - so it must not page Sentry at error level like a genuine
     * defect would. bootstrap/app.php maps it to warning via $exceptions->level(); this asserts
     * that mapping actually reaches the bound handler instance rather than testing bootstrap/app.php
     * directly.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function level_givenCombatLogSegmentDownloadFailedException_isMappedToWarning(): void
    {
        // Arrange
        $handler = app()->make(Handler::class);

        // Act
        $levels = new ReflectionProperty($handler::class, 'levels')->getValue($handler);

        // Assert
        self::assertSame(LogLevel::WARNING, $levels[CombatLogSegmentDownloadFailedException::class] ?? null);
    }

    /**
     * InvalidSignatureException is a 403 HttpException subclass, so the exact-class $dontReport check lets it
     * through; it must land on the warning-level invalidSignature record instead of the error-level one.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenInvalidSignatureExceptionForUrlWithoutSignature_logsInvalidSignatureInsteadOfUncaughtException(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/ajax/i2zrVoe/mdtExport'));
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::never())->method('uncaughtException');
        $events = LoggingFixtures::recordEvents($handlerLogging);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report(new InvalidSignatureException());

        // Assert - besides the mock expectation
        self::assertSame(['invalidSignature'], $events->names());
        $context = $events->context('invalidSignature');
        self::assertSame('http://localhost/ajax/i2zrVoe/mdtExport', $context['url']);
        self::assertNull($context['userId']);
        self::assertNull($context['username']);
        self::assertFalse($context['hasSignature']);
        self::assertFalse($context['signatureExpired']);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenInvalidSignatureExceptionForExpiredSignedUrl_logsInvalidSignatureAsExpired(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $expires = now()->subHour()->getTimestamp();
        $this->app->instance('request', Request::create(sprintf('/ajax/i2zrVoe/mdtExport?expires=%d&signature=abc', $expires)));
        $handlerLogging = $this->createStub(HandlerLoggingInterface::class);
        $events         = LoggingFixtures::recordEvents($handlerLogging);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report(new InvalidSignatureException());

        // Assert
        self::assertSame(['invalidSignature'], $events->names());
        self::assertTrue($events->context('invalidSignature')['hasSignature']);
        self::assertTrue($events->context('invalidSignature')['signatureExpired']);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenInvalidSignatureExceptionForTamperedUnexpiredSignedUrl_logsInvalidSignatureAsNotExpired(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $expires = now()->addHour()->getTimestamp();
        $this->app->instance('request', Request::create(sprintf('/ajax/i2zrVoe/mdtExport?expires=%d&signature=abc', $expires)));
        $handlerLogging = $this->createStub(HandlerLoggingInterface::class);
        $events         = LoggingFixtures::recordEvents($handlerLogging);
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report(new InvalidSignatureException());

        // Assert
        self::assertSame(['invalidSignature'], $events->names());
        self::assertTrue($events->context('invalidSignature')['hasSignature']);
        self::assertFalse($events->context('invalidSignature')['signatureExpired']);
    }

    /**
     * An exception thrown while logging would replace the exception being reported, so these two events are also
     * reported through the real logger: a missing #[LogEvent] or a positional argument throws there, not on a mock.
     *
     * @param array<string, mixed> $expectedContext
     */
    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('realHandlerLoggingProvider')]
    public function report_givenRealHandlerLogging_logsTheEventWithItsLevelAndContext(
        Throwable $exception,
        string    $expectedLevel,
        string    $expectedMessage,
        array     $expectedContext,
    ): void {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production', 'app.debug' => true]);
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/ajax/i2zrVoe/mdtExport'));
        $logged     = [];
        $logManager = LoggingFixtures::createLogManagerStub($this);
        $logManager->method('log')->willReturnCallback(static function (string $level, string $message, array $context) use (&$logged): void {
            $logged[] = [$level, $message, $context];
        });
        $this->app->instance('log', $logManager);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report($exception);

        // Assert
        self::assertSame([[$expectedLevel, $expectedMessage, $expectedContext]], $logged);
    }

    /**
     * @return array<string, array{Throwable, string, string, array<string, mixed>}>
     */
    public static function realHandlerLoggingProvider(): array
    {
        $tooManyRequestsException = new TooManyRequestsHttpException();
        $requestContext           = [
            'ip'       => '127.0.0.1',
            'url'      => 'http://localhost/ajax/i2zrVoe/mdtExport',
            'userId'   => null,
            'username' => null,
        ];

        return [
            'too many requests' => [
                $tooManyRequestsException,
                'ERROR',
                'HandlerLogging::tooManyRequests',
                [...$requestContext, 'throwable' => $tooManyRequestsException, 'depth' => 0],
            ],
            'invalid signature' => [
                new InvalidSignatureException(),
                'WARNING',
                'HandlerLogging::invalidSignature',
                [...$requestContext, 'hasSignature' => false, 'signatureExpired' => false, 'depth' => 0],
            ],
        ];
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function report_givenQueryExceptionWithSensitiveBindings_logsTheSqlWithoutTheBindings(): void
    {
        // Arrange
        $this->markApplicationAsNotRunningInConsole();
        $this->app->instance('request', Request::create('/register', 'POST'));
        $loggedMessage  = null;
        $handlerLogging = $this->createMock(HandlerLoggingInterface::class);
        $handlerLogging->expects(self::once())
            ->method('uncaughtException')
            ->willReturnCallback(static function (mixed ...$arguments) use (&$loggedMessage): void {
                $loggedMessage = $arguments[6];
            });
        $this->instance(HandlerLoggingInterface::class, $handlerLogging);
        $handler = app()->make(Handler::class);

        // Act
        $handler->report(new QueryException(
            'mysql::write',
            'insert into `users` (`email`, `password`) values (?, ?)',
            ['leaky.user@example.com', '$2y$12$K3xQ9vLmT7pRw2sYz8aBcOeFgHiJkLmNoPqRsTuVwXyZ0123456789'],
            new PDOException("SQLSTATE[HY000]: General error: 1364 Field 'name' doesn't have a default value"),
        ));

        // Assert
        self::assertIsString($loggedMessage);
        self::assertStringNotContainsString('leaky.user@example.com', $loggedMessage);
        self::assertStringNotContainsString('$2y$12$K3xQ9vLmT7pRw2sYz8aBc', $loggedMessage);
        self::assertStringContainsString('SQLSTATE[HY000]', $loggedMessage);
        self::assertStringContainsString('insert into `users` (`email`, `password`) values (?, ?)', $loggedMessage);
    }

    /**
     * Handler::report() skips HandlerLogging entirely under PHPUnit because PHP_SAPI is cli; the
     * answer is cached on the application, so flip the cached value for this app instance.
     */
    private function markApplicationAsNotRunningInConsole(): void
    {
        new ReflectionProperty(Application::class, 'isRunningInConsole')->setValue($this->app, false);
    }
}
