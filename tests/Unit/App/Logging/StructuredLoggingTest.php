<?php

namespace Tests\Unit\App\Logging;

use App\Logging\StructuredLogging;
use ArrayObject;
use Illuminate\Log\LogManager;
use Illuminate\Support\Facades\Context;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('Logging')]
#[Group('StructuredLogging')]
class StructuredLoggingTest extends PublicTestCase
{
    private const string URL_WITH_SECRET = 'http://nginx/preview/4?dungeonroute=abc&secret=preview-value&z=1';

    private const string URL_WITHOUT_SECRET = 'http://nginx/preview/4?dungeonroute=abc&z=1';

    /**
     * @throws Exception
     */
    #[Test]
    public function start_GivenStartCalled_ShouldKeepContextPersistent(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'local']);

        $logger            = LoggingFixtures::createLogManager($this);
        $log               = new TestableStructuredLogging($logger);
        $persistentContext = ['test' => 'test'];
        $context           = ['test2' => 'test2'];

        $logger
            ->expects($this->exactly(3))
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context = []) {
                self::assertArrayHasKey('test', $context);

                // The message is prefixed with padding and one dash per open context group
                match (trim($message)) {
                    '- firstStart' => self::assertArrayNotHasKey('test2', $context),
                    '- log'        => self::assertArrayHasKey('test2', $context),
                    '- firstEnd'   => self::assertArrayNotHasKey('test2', $context),
                    default        => self::fail(sprintf('Unexpected log message: %s', $message)),
                };
            });

        // Act
        $log->start('firstStart', $persistentContext);
        $log->debug('log', $context);
        $log->end('firstEnd');

        // Assert
        // Already checked in the callback
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_GivenNestedStartCalled_ShouldKeepContextPersistent(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'local']);

        $logger                  = LoggingFixtures::createLogManager($this);
        $log                     = new TestableStructuredLogging($logger);
        $persistentContext       = ['test' => 'test'];
        $persistentNestedContext = ['nested' => 'nested'];
        $context                 = ['test2' => 'test2'];

        $logger
            ->expects($this->exactly(5))
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context = []) {
                self::assertArrayHasKey('test', $context);

                // The message is prefixed with padding and one dash per open context group
                switch (trim($message)) {
                    case '- firstStart':
                        self::assertArrayNotHasKey('nested', $context);
                        self::assertArrayNotHasKey('test2', $context);
                        break;
                    case '-- nestedStart':
                        self::assertArrayHasKey('nested', $context);
                        self::assertArrayNotHasKey('test2', $context);
                        break;
                    case '-- log':
                        self::assertArrayHasKey('nested', $context);
                        self::assertArrayHasKey('test2', $context);
                        break;
                    case '-- nestedEnd':
                        self::assertArrayHasKey('nested', $context);
                        self::assertArrayNotHasKey('test2', $context);
                        break;
                    case '- firstEnd':
                        self::assertArrayNotHasKey('nested', $context);
                        self::assertArrayNotHasKey('test2', $context);
                        break;
                    default:
                        self::fail(sprintf('Unexpected log message: %s', $message));
                }
            });

        // Act
        $log->start('firstStart', $persistentContext);
        $log->start('nestedStart', $persistentNestedContext);
        $log->debug('log', $context);
        $log->end('nestedEnd');
        $log->end('firstEnd');

        // Assert
        // Already checked in the callback
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_GivenStartAndEndCalled_ShouldLogElapsedTime(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'local']);

        $logger            = LoggingFixtures::createLogManager($this);
        $log               = new TestableStructuredLogging($logger);
        $persistentContext = ['test' => 'test'];
        $context           = ['test2' => 'test2'];
        $endLogged         = false;

        $logger
            ->expects($this->exactly(3))
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context = []) use (&$endLogged) {
                if (trim($message) === '- myLogEnd') {
                    self::assertArrayHasKey('elapsedMS', $context);
                    $endLogged = true;
                }
            });

        // Act
        $log->start('myLogStart', $persistentContext);
        $log->debug('myLogLog', $context);
        $log->end('myLogEnd');

        // Assert
        self::assertTrue($endLogged);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_GivenStartCalled_ShouldMirrorContextIntoLaravelContext(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'local']);

        $logger            = LoggingFixtures::createLogManagerStub($this);
        $log               = new TestableStructuredLogging($logger);
        $persistentContext = ['test' => 'test'];

        // Act & Assert
        $log->start('firstStart', $persistentContext);

        self::assertSame($persistentContext, Context::get('structured:first'));

        $log->end('firstEnd');

        self::assertFalse(Context::has('structured:first'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function log_GivenNonLocalAppType_ShouldEmitDepthAsContextFieldInsteadOfMessagePrefix(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger            = LoggingFixtures::createLogManager($this);
        $log               = new TestableStructuredLogging($logger);
        $persistentContext = ['test' => 'test'];

        $logger
            ->expects($this->exactly(4))
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context = []) {
                // The message must stay stable (no padding/dash prefixes) so production logs remain grep/parse-able
                switch ($message) {
                    case 'firstStart':
                    case 'log':
                    case 'firstEnd':
                        self::assertSame(1, $context['depth']);
                        break;
                    case 'afterEndLog':
                        self::assertSame(0, $context['depth']);
                        break;
                    default:
                        self::fail(sprintf('Unexpected log message: %s', $message));
                }
            });

        // Act
        $log->start('firstStart', $persistentContext);
        $log->debug('log');
        $log->end('firstEnd');
        $log->debug('afterEndLog');

        // Assert
        // Already checked in the callback
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_GivenFunctionNameNotEndingInStart_ShouldThrowLogicException(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.debug' => true]);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);

        // Assert
        $this->expectException(LogicException::class);

        // Act
        // Ends in the literal "start" but not in the conventional "Start" suffix, so it would mispair (restart -> re)
        $log->start('restart');
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function end_GivenFunctionNameNotEndingInEnd_ShouldThrowLogicException(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.debug' => true]);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);

        // Assert
        $this->expectException(LogicException::class);

        // Act
        $log->end('suspend');
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_givenAGroupThatIsAlreadyOpen_logsAnError(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);
        $lines  = $this->collectLogLines($logger);

        // Act
        $log->start('firstStart', ['test' => 'test']);
        $log->start('firstStart', ['test' => 'test']);

        // Assert
        self::assertSame(['INFO', 'ERROR', 'INFO'], array_column($lines->getArrayCopy(), 'level'));
        self::assertStringContainsString('already started', self::itemAt($lines->getArrayCopy(), 1)['message']);
        self::assertSame('first', self::itemAt($lines->getArrayCopy(), 1)['context']['targetKey']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function end_givenAGroupThatWasNeverStarted_logsAnError(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);
        $lines  = $this->collectLogLines($logger);

        // Act
        $log->end('neverEnd');

        // Assert
        self::assertSame(['INFO', 'ERROR'], array_column($lines->getArrayCopy(), 'level'));
        self::assertStringContainsString("wasn't started", self::itemAt($lines->getArrayCopy(), 1)['message']);
        self::assertSame('never', self::itemAt($lines->getArrayCopy(), 1)['context']['targetKey']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function log_givenALevelBelowTheConfiguredLogLevel_skipsTheLine(): void
    {
        // Arrange
        config(['app.log_level' => 'warning', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);
        $lines  = $this->collectLogLines($logger);

        // Act
        $log->debug('belowThreshold');
        $log->warning('atThreshold');
        $log->error('aboveThreshold');

        // Assert
        self::assertSame(['atThreshold', 'aboveThreshold'], array_column($lines->getArrayCopy(), 'message'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function log_givenStructuredLoggingDisabled_writesNothingUntilEnabledAgain(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);
        $lines  = $this->collectLogLines($logger);

        try {
            StructuredLogging::disable();

            // Act
            $log->start('firstStart', ['test' => 'test']);
            $log->error('whileDisabled');
            $log->end('firstEnd');
        } finally {
            StructuredLogging::enable();
        }

        $log->error('afterEnabled');

        // Assert
        self::assertSame(['afterEnabled'], array_column($lines->getArrayCopy(), 'message'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function start_givenAddContextFalse_logsTheContextOnceWithoutCarryingItForward(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $log    = new TestableStructuredLogging($logger);
        $lines  = $this->collectLogLines($logger);

        // Act
        $log->start('firstStart', ['once' => 'once'], false);
        $log->debug('log');
        $log->end('firstEnd');

        // Assert
        self::assertSame(['firstStart', 'log', 'firstEnd'], array_column($lines->getArrayCopy(), 'message'));
        self::assertArrayHasKey('once', self::itemAt($lines->getArrayCopy(), 0)['context']);
        self::assertArrayNotHasKey('once', self::itemAt($lines->getArrayCopy(), 1)['context']);
        self::assertArrayNotHasKey('once', self::itemAt($lines->getArrayCopy(), 2)['context']);
    }

    #[Test]
    #[DataProvider('log_givenParameterMarkedStripSecret_removesTheSecretFromThatParameterOnly_dataProvider')]
    public function log_givenParameterMarkedStripSecret_removesTheSecretFromThatParameterOnly(string $level): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $lines  = $this->collectLogLines($logger);
        $log    = new TestableStripSecretLogging($logger);

        // Act
        $log->somethingHappened($level, self::URL_WITH_SECRET, self::URL_WITH_SECRET);

        // Assert
        $logged = $lines->getArrayCopy();
        $this->assertCount(1, $logged);
        $this->assertSame(self::URL_WITHOUT_SECRET, $logged[0]['context']['marked']);
        $this->assertSame(self::URL_WITH_SECRET, $logged[0]['context']['unmarked']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function log_givenParameterMarkedStripSecret_removesTheSecretFromThatParameterOnly_dataProvider(): array
    {
        return [
            'debug'     => ['debug'],
            'info'      => ['info'],
            'notice'    => ['notice'],
            'warning'   => ['warning'],
            'error'     => ['error'],
            'critical'  => ['critical'],
            'alert'     => ['alert'],
            'emergency' => ['emergency'],
        ];
    }

    /**
     * @param array<array-key, mixed>|null $value
     * @param array<array-key, mixed>|null $expectedValue
     */
    #[Test]
    #[DataProvider('log_givenMarkedValueThatIsNotAString_keepsItsShape_dataProvider')]
    public function log_givenMarkedValueThatIsNotAString_keepsItsShape(?array $value, ?array $expectedValue): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $lines  = $this->collectLogLines($logger);
        $log    = new TestableStripSecretLogging($logger);

        // Act
        $log->somethingHappened('info', $value, '');

        // Assert
        $logged = $lines->getArrayCopy();
        $this->assertCount(1, $logged);
        $this->assertArrayHasKey('marked', $logged[0]['context']);
        $this->assertSame($expectedValue, $logged[0]['context']['marked']);
    }

    /**
     * @return array<string, array{array<array-key, mixed>|null, array<array-key, mixed>|null}>
     */
    public static function log_givenMarkedValueThatIsNotAString_keepsItsShape_dataProvider(): array
    {
        return [
            'null'         => [null, null],
            'nested array' => [
                ['request' => ['url' => self::URL_WITH_SECRET, 'attempt' => 2], 'referer' => null],
                ['request' => ['url' => self::URL_WITHOUT_SECRET, 'attempt' => 2], 'referer' => null],
            ],
        ];
    }

    #[Test]
    public function start_givenParameterMarkedStripSecret_removesTheSecretFromTheWholeGroup(): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $lines  = $this->collectLogLines($logger);
        $log    = new TestableStripSecretLogging($logger);

        // Act
        $log->jobStart(self::URL_WITH_SECRET, self::URL_WITH_SECRET);
        $mirroredContext = Context::get('structured:testablestripsecretlogging::job');
        $log->debug('detail');
        $log->jobEnd(self::URL_WITH_SECRET);

        // Assert
        $logged = $lines->getArrayCopy();
        $this->assertSame(['marked' => self::URL_WITHOUT_SECRET, 'unmarked' => self::URL_WITH_SECRET], $mirroredContext);
        $this->assertCount(3, $logged);
        $this->assertSame(
            [self::URL_WITHOUT_SECRET, self::URL_WITHOUT_SECRET, self::URL_WITHOUT_SECRET],
            array_map(static fn(array $line): mixed => $line['context']['marked'], $logged),
        );
        $this->assertSame(self::URL_WITHOUT_SECRET, $logged[2]['context']['markedResult']);
    }

    #[Test]
    public function startAndEnd_givenUnbalancedGroupAndParameterMarkedStripSecret_removesTheSecretFromTheErrorLine(): void
    {
        // Arrange
        config(['app.log_level' => 'error', 'app.type' => 'production']);

        $logger = LoggingFixtures::createLogManagerStub($this);
        $lines  = $this->collectLogLines($logger);
        $log    = new TestableStripSecretLogging($logger);

        // Act
        $log->jobEnd(self::URL_WITH_SECRET);
        $log->jobStart(self::URL_WITH_SECRET, '');
        $log->jobStart(self::URL_WITH_SECRET, '');

        // Assert
        $logged = $lines->getArrayCopy();
        $this->assertCount(2, $logged);
        $this->assertSame(self::URL_WITHOUT_SECRET, $logged[0]['context']['markedResult']);
        $this->assertSame(self::URL_WITHOUT_SECRET, $logged[1]['context']['marked']);
    }

    /**
     * The stderr channel exists so a locally-run artisan command shows its own output. Under PHPUnit
     * it only interleaves structured log lines with the test progress output, which is what happened
     * in CI: the channel is static, so a single logger built before the application had bound its
     * environment latched stderr on for the whole process. Resolving per call instead means "am I
     * running tests" is answered once the application can actually answer it.
     */
    #[Test]
    public function resolveChannel_GivenRunningTestsOnALocalConsole_ShouldNotSelectAConsoleChannel(): void
    {
        // Arrange - the exact configuration that selects stderr outside of tests
        config(['app.type' => 'local']);
        self::assertTrue($this->app->runningInConsole(), 'Only meaningful when run from the console');

        // Act
        $channel = StructuredLogging::resolveChannel();

        // Assert
        self::assertNull($channel, 'Structured logging must fall through to the default channel while testing');
    }

    /**
     * #3782: a test is free to change app.env, and several do to exercise production-only behaviour -
     * MDTMappingImportGameVersionScopingTest did it around a full MDT mapping import and put ~1000
     * ANSI-coloured log lines in the CI test output. "Am I running tests" must therefore not be answered
     * by app.env alone.
     */
    #[Test]
    public function resolveChannel_GivenTheApplicationEnvironmentIsFlippedToProduction_ShouldNotSelectAConsoleChannel(): void
    {
        // Arrange
        config(['app.type' => 'local']);
        self::assertTrue($this->app->runningInConsole(), 'Only meaningful when run from the console');

        $originalEnvironment = $this->app['env'];
        $this->app['env']    = 'production';
        self::assertFalse($this->app->runningUnitTests(), 'The environment flip must actually have taken effect');

        try {
            // Act
            $channel = StructuredLogging::resolveChannel();

            // Assert
            self::assertNull($channel, 'A test flipping app.env must not redirect structured logging to the console');
        } finally {
            $this->app['env'] = $originalEnvironment;
        }
    }

    #[Test]
    public function resolveChannel_GivenAnExplicitChannel_ShouldReturnIt(): void
    {
        // Arrange
        StructuredLogging::setChannel('daily');

        try {
            // Act & Assert
            self::assertSame('daily', StructuredLogging::resolveChannel());
        } finally {
            StructuredLogging::setChannel(null);
        }
    }

    /**
     * resolveChannel() can never observe the 'stderr' branch under PHPUnit - PHPUNIT_COMPOSER_INSTALL is
     * defined for the whole process, so isRunningTests() can never return false from within a test. The
     * decision was extracted into resolveConsoleChannel() specifically so this branch stays testable.
     */
    #[Test]
    #[DataProvider('resolveConsoleChannelDataProvider')]
    public function resolveConsoleChannel_GivenInputCombination_ShouldReturnExpectedChannel(
        bool    $runningInConsole,
        bool    $isRunningTests,
        bool    $isLocalAppType,
        ?string $expectedChannel,
    ): void {
        // Act
        $channel = StructuredLogging::resolveConsoleChannel($runningInConsole, $isRunningTests, $isLocalAppType);

        // Assert
        self::assertSame($expectedChannel, $channel);
    }

    /** @return array<string, array{bool, bool, bool, ?string}> */
    public static function resolveConsoleChannelDataProvider(): array
    {
        return [
            'console + not tests + local => stderr'       => [true, false, true, 'stderr'],
            'console + tests + local => null'             => [true, true, true, null],
            'console + not tests + non-local => null'     => [true, false, false, null],
            'console + tests + non-local => null'         => [true, true, false, null],
            'not console + not tests + local => null'     => [false, false, true, null],
            'not console + tests + local => null'         => [false, true, true, null],
            'not console + not tests + non-local => null' => [false, false, false, null],
            'not console + tests + non-local => null'     => [false, true, false, null],
        ];
    }

    /**
     * @return ArrayObject<int, array{level: string, message: string, context: array<string, mixed>}>
     */
    private function collectLogLines(Stub&LogManager $logger): ArrayObject
    {
        $lines = new ArrayObject();

        $logger->method('log')->willReturnCallback(
            static function (string $level, string $message, array $context = []) use ($lines): void {
                $lines->append(['level' => $level, 'message' => $message, 'context' => $context]);
            },
        );

        return $lines;
    }
}
