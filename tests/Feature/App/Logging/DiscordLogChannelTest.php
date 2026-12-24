<?php

namespace Tests\Feature\App\Logging;

use App\Service\Discord\DiscordApiServiceInterface;
use Illuminate\Support\Facades\Log;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\Discord\Exceptions\MessageCouldNotBeSent;
use MarvinLabs\DiscordLogger\Discord\Message;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Logs through a stack with the real `discord` channel in front, as production configures it.
 */
#[Group('Logging')]
#[Group('Discord')]
final class DiscordLogChannelTest extends PublicTestCase
{
    use StallsHttpConnections;

    private const string STACK = 'discord_test_stack';

    private const string AFTER_DISCORD = 'discord_test_after';

    private string $originalStoragePath;

    private string $temporaryStoragePath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The channel's deduplication store lives in the storage path and outlasts a test
        $this->originalStoragePath  = $this->app->storagePath();
        $this->temporaryStoragePath = sprintf('%s/discord-log-channel-%s', sys_get_temp_dir(), uniqid());
        mkdir(sprintf('%s/logs', $this->temporaryStoragePath), recursive: true);
        $this->app->useStoragePath($this->temporaryStoragePath);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStoragePath);
        @unlink(sprintf('%s/logs/discord-deduplication.log', $this->temporaryStoragePath));
        @rmdir(sprintf('%s/logs', $this->temporaryStoragePath));
        @rmdir($this->temporaryStoragePath);

        parent::tearDown();
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function error_givenDiscordDoesNotAnswer_returnsAfterOneTimeoutAndReachesTheOtherChannels(): void
    {
        // Arrange - an exception with a long trace makes the logger send a second message with the trace as a file
        config(['keystoneguru.webhook.discord.timeout' => 0.3]);
        $logger    = $this->createStack($this->openStalledServer());
        $exception = $this->createExceptionWithLongTrace();
        self::assertGreaterThan(DiscordWebHook::MAX_CONTENT_LENGTH, strlen($exception->getTraceAsString()));

        // Act
        $startedAt = microtime(true);
        $logger->error('Something broke', ['exception' => $exception]);
        $elapsed = microtime(true) - $startedAt;

        // Assert
        self::assertGreaterThanOrEqual(0.3, $elapsed, 'The log call must have waited for Discord.');
        self::assertLessThan(1.5, $elapsed);
        self::assertSame(1, $this->countStalledConnections(), 'The second message must not wait for another timeout.');
        self::assertTrue($this->recordsOf(self::AFTER_DISCORD)->hasErrorThatContains('Something broke'));
        self::assertTrue($this->recordsOf('stderr')->hasWarningThatContains('Discord did not accept a log record'));
    }

    #[Test]
    public function error_givenEarlierRecordWasNotDelivered_sendsOnlyTheNewRecord(): void
    {
        // Arrange
        $webHook = $this->bindRecordingWebHook(failures: 1);
        $logger  = $this->createStack('https://discord.example/webhook');
        $logger->error('Not delivered');

        // Act
        $logger->error('Delivered');

        // Assert
        self::assertSame(['`Not delivered`', '`Delivered`'], $webHook->descriptions);
    }

    #[Test]
    public function log_givenLevelBelowError_doesNotCallDiscord(): void
    {
        // Arrange
        $webHook = $this->bindRecordingWebHook();
        $logger  = $this->createStack('https://discord.example/webhook');

        // Act
        $logger->warning('Discord is down');
        $logger->error('Something broke');

        // Assert
        self::assertSame(['`Something broke`'], $webHook->descriptions);
    }

    #[Test]
    public function sendEmbeds_givenPostFails_logsWithoutCallingDiscord(): void
    {
        // Arrange
        $webHook = $this->bindRecordingWebHook();
        $this->createStack('https://discord.example/webhook');
        config(['logging.default' => self::STACK, 'app.log_level' => 'debug']);

        // Act
        app(DiscordApiServiceInterface::class)->sendEmbeds('', []);

        // Assert
        self::assertTrue($this->recordsOf(self::AFTER_DISCORD)->hasWarningThatContains('postWithoutWebhookUrl'));
        self::assertSame([], $webHook->descriptions);
    }

    private function createStack(string $webhookUrl): LoggerInterface
    {
        config([
            'logging.channels.discord'                          => $this->configuredDiscordChannel($webhookUrl),
            'logging.channels.stderr'                           => ['driver' => 'monolog', 'handler' => TestHandler::class],
            sprintf('logging.channels.%s', self::AFTER_DISCORD) => ['driver' => 'monolog', 'handler' => TestHandler::class],
            sprintf('logging.channels.%s', self::STACK)         => [
                'driver'            => 'stack',
                'channels'          => ['discord', self::AFTER_DISCORD],
                'ignore_exceptions' => false,
            ],
        ]);
        foreach (['discord', 'stderr', self::AFTER_DISCORD, self::STACK] as $channel) {
            Log::forgetChannel($channel);
        }

        return Log::channel(self::STACK);
    }

    /**
     * Re-evaluates config/logging.php with a webhook configured, so the test runs the branch and the taps production
     * uses rather than a copy of them.
     *
     * @return array<string, mixed>
     */
    private function configuredDiscordChannel(string $webhookUrl): array
    {
        $originalEnv    = $_ENV['APP_LOG_DISCORD_WEBHOOK'] ?? '';
        $originalServer = $_SERVER['APP_LOG_DISCORD_WEBHOOK'] ?? '';

        $_ENV['APP_LOG_DISCORD_WEBHOOK'] = $_SERVER['APP_LOG_DISCORD_WEBHOOK'] = $webhookUrl;

        try {
            $channel = (require config_path('logging.php'))['channels']['discord'];
        } finally {
            $_ENV['APP_LOG_DISCORD_WEBHOOK']    = $originalEnv;
            $_SERVER['APP_LOG_DISCORD_WEBHOOK'] = $originalServer;
        }

        self::assertSame($webhookUrl, $channel['url'] ?? null, 'Expected the webhook branch of the discord channel.');

        return $channel;
    }

    private function recordsOf(string $channel): TestHandler
    {
        /** @var \Illuminate\Log\Logger $logger */
        $logger = Log::channel($channel);
        /** @var Logger $monolog */
        $monolog = $logger->getLogger();
        $handler = $monolog->getHandlers()[0];
        self::assertInstanceOf(TestHandler::class, $handler);

        return $handler;
    }

    /**
     * @return DiscordWebHook&object{descriptions: list<string>}
     */
    private function bindRecordingWebHook(int $failures = 0): DiscordWebHook
    {
        $webHook = new class($failures) implements DiscordWebHook {
            /** @var list<string> */
            public array $descriptions = [];

            public function __construct(private int $failures)
            {
            }

            public function send(Message $message): void
            {
                $this->descriptions[] = $message->embeds[0]->description;

                if ($this->failures-- > 0) {
                    throw MessageCouldNotBeSent::couldNotCommunicateWithDiscord(new RuntimeException('Stalled'));
                }
            }

            public function getUrl(): string
            {
                return 'https://discord.example/webhook';
            }
        };
        $this->app->forgetExtenders(DiscordWebHook::class);
        $this->app->bind(DiscordWebHook::class, static fn(): DiscordWebHook => $webHook);

        return $webHook;
    }

    private function createExceptionWithLongTrace(int $depth = 40): RuntimeException
    {
        return $depth === 0 ? new RuntimeException('Something broke') : $this->createExceptionWithLongTrace($depth - 1);
    }
}
