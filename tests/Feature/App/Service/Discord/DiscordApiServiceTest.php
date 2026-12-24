<?php

namespace Tests\Feature\App\Service\Discord;

use App\Service\Discord\DiscordApiService;
use App\Service\Discord\DiscordApiServiceInterface;
use App\Service\Discord\Logging\DiscordApiServiceLoggingInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCases\PublicTestCase;
use Throwable;

#[Group('DiscordApiService')]
final class DiscordApiServiceTest extends PublicTestCase
{
    use StallsHttpConnections;

    private const string WEBHOOK_URL = 'https://discord.example/api/webhooks/1/webhook-token';

    private MockHandler $discord;

    private LoggedEvents $events;

    #[Test]
    public function sendEmbeds_givenDiscordAccepts_returnsTrueAndPostsTheEmbeds(): void
    {
        // Arrange
        $service = $this->createService(new Response(204));
        $embeds  = [['title' => 'master: Move App\new\Thing', 'description' => "First line\nSecond line"]];

        // Act
        $result = $service->sendEmbeds(self::WEBHOOK_URL, $embeds);

        // Assert
        self::assertTrue($result);
        self::assertSame(['embeds' => $embeds], $this->sentPayload());
        self::assertSame([], $this->events->names());
    }

    #[Test]
    public function sendMessage_givenDiscordAccepts_returnsTrueAndPostsEveryArgument(): void
    {
        // Arrange
        $service = $this->createService(new Response(204));
        $embeds  = [['title' => 'An embed']];

        // Act
        $result = $service->sendMessage(self::WEBHOOK_URL, 'Hello', 'Keystone.guru', $embeds);

        // Assert
        self::assertTrue($result);
        self::assertSame(['content' => 'Hello', 'username' => 'Keystone.guru', 'embeds' => $embeds], $this->sentPayload());
    }

    #[Test]
    #[DataProvider('rejectedStatuses')]
    public function sendEmbeds_givenDiscordRejects_returnsFalseAndLogsTheStatus(int $status): void
    {
        // Arrange
        $service = $this->createService(new Response($status, [], 'Discord says no'));

        // Act
        $result = $service->sendEmbeds(self::WEBHOOK_URL, [['title' => 'An embed']]);

        // Assert
        self::assertFalse($result);
        self::assertSame(['status' => $status, 'body' => 'Discord says no'], $this->events->context('postRejected'));
    }

    #[Test]
    public function sendMessage_givenDiscordRejects_returnsFalse(): void
    {
        // Arrange
        $service = $this->createService(new Response(400));

        // Act
        $result = $service->sendMessage(self::WEBHOOK_URL, 'Hello');

        // Assert
        self::assertFalse($result);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function rejectedStatuses(): array
    {
        return [
            'redirect'     => [302],
            'bad request'  => [400],
            'rate limited' => [429],
            'server error' => [503],
        ];
    }

    #[Test]
    public function sendEmbeds_givenConnectionFails_returnsFalseAndLogsNoWebhookUrl(): void
    {
        // Arrange
        $service = $this->createService(new ConnectException(
            sprintf('cURL error 7: Failed to connect for %s', self::WEBHOOK_URL),
            new Request('POST', self::WEBHOOK_URL),
            null,
            ['errno' => 7, 'error' => 'Failed to connect'],
        ));

        // Act
        $result = $service->sendEmbeds(self::WEBHOOK_URL, [['title' => 'An embed']]);

        // Assert
        self::assertFalse($result);
        self::assertSame(
            ['exceptionClass' => ConnectException::class, 'transportError' => 'Failed to connect'],
            $this->events->context('postFailed'),
        );
    }

    #[Test]
    public function sendEmbeds_givenEmptyWebhookUrl_returnsFalseWithoutPosting(): void
    {
        // Arrange
        $service = $this->createService(new Response(204));

        // Act
        $result = $service->sendEmbeds('', [['title' => 'An embed']]);

        // Assert
        self::assertFalse($result);
        self::assertNull($this->discord->getLastRequest());
        self::assertSame(['postWithoutWebhookUrl'], $this->events->names());
    }

    #[Test]
    public function sendEmbeds_givenDiscordDoesNotAnswer_returnsNullWithinTheTimeout(): void
    {
        // Arrange
        config(['keystoneguru.webhook.discord.timeout' => 0.3]);
        $webhookUrl = $this->openStalledServer();
        $service    = app(DiscordApiServiceInterface::class);

        // Act
        $startedAt = microtime(true);
        $result    = $service->sendEmbeds($webhookUrl, [['title' => 'An embed']]);
        $elapsed   = microtime(true) - $startedAt;

        // Assert
        self::assertNull($result);
        self::assertGreaterThanOrEqual(0.3, $elapsed, 'The post must have waited for Discord.');
        self::assertLessThan(1.5, $elapsed);
    }

    #[Test]
    #[DataProvider('lostAnswers')]
    public function sendEmbeds_givenAnswerIsLost_returnsNull(int $curlError): void
    {
        // Arrange
        $service = $this->createService(new RequestException(
            'The answer was lost',
            new Request('POST', self::WEBHOOK_URL),
            handlerContext: ['errno' => $curlError, 'error' => 'The answer was lost'],
        ));

        // Act
        $result = $service->sendEmbeds(self::WEBHOOK_URL, [['title' => 'An embed']]);

        // Assert
        self::assertNull($result);
        self::assertSame(['postFailed'], $this->events->names());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function lostAnswers(): array
    {
        return [
            'empty reply'      => [CURLE_GOT_NOTHING],
            'connection reset' => [CURLE_RECV_ERROR],
        ];
    }

    private function createService(Response|Throwable $answer): DiscordApiService
    {
        $this->discord = new MockHandler([$answer]);

        $log          = $this->createStubPublic(DiscordApiServiceLoggingInterface::class);
        $this->events = LoggingFixtures::recordEvents($log);

        return new DiscordApiService(new Client(['handler' => HandlerStack::create($this->discord)]), $log);
    }

    /**
     * @return array<string, mixed>
     */
    private function sentPayload(): array
    {
        $request = $this->discord->getLastRequest();
        self::assertNotNull($request);
        self::assertSame(self::WEBHOOK_URL, (string)$request->getUri());

        return json_decode((string)$request->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }
}
