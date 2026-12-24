<?php

namespace Tests\Feature\App\Providers;

use App\Service\Discord\DiscordApiService;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\Discord\Exceptions\MessageCouldNotBeSent;
use MarvinLabs\DiscordLogger\Discord\Message;
use MarvinLabs\DiscordLogger\ServiceProvider as DiscordLoggerServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Discord')]
final class DiscordServiceProviderTest extends PublicTestCase
{
    private const string WEBHOOK_URL = 'https://discord.example/api/webhooks/1/webhook-token';

    #[Test]
    public function register_givenLoggerPackageRegistersAgain_returnsWebHookWithClientOptions(): void
    {
        // Arrange - the package's provider binding after ours is the order that overwrites a plain bind()
        $this->app->register(DiscordLoggerServiceProvider::class, true);

        // Act
        $webHook = $this->app->make(DiscordWebHook::class, ['url' => self::WEBHOOK_URL]);

        // Assert
        self::assertSame(self::WEBHOOK_URL, $webHook->getUrl());
        $this->assertHasClientOptions($this->readClient($webHook, 'http'));
    }

    #[Test]
    public function register_givenDiscordApiService_returnsServiceWithClientOptions(): void
    {
        // Act
        $service = $this->app->make(DiscordApiService::class);

        // Assert
        $this->assertHasClientOptions($this->readClient($service, 'client'));
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function register_givenDiscordRedirectsTheLoggerPackage_throwsMessageCouldNotBeSent(): void
    {
        // Act
        $failure = $this->sendThroughLoggerPackage(new Response(302, ['Location' => 'https://discord.example/elsewhere']));

        // Assert
        self::assertSame('Discord answered with a redirect (302)', $failure?->getPrevious()?->getMessage());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function register_givenDiscordAcceptsTheLoggerPackage_sendsTheMessage(): void
    {
        // Act
        $failure = $this->sendThroughLoggerPackage(new Response(204));

        // Assert
        self::assertNull($failure);
    }

    #[Test]
    public function register_givenAnotherConsumerOfGuzzle_leavesItsClientAlone(): void
    {
        // Act & Assert - the scheduler picks up a bound Client for its pings
        self::assertFalse($this->app->bound(Client::class));
    }

    private function sendThroughLoggerPackage(Response $answer): ?MessageCouldNotBeSent
    {
        $webHook = $this->app->make(DiscordWebHook::class, ['url' => self::WEBHOOK_URL]);
        $this->readClient($webHook, 'http')->getConfig('handler')->setHandler(new MockHandler([$answer]));

        try {
            $webHook->send(Message::make('Something broke'));
        } catch (MessageCouldNotBeSent $e) {
            return $e;
        }

        return null;
    }

    private function assertHasClientOptions(Client $client): void
    {
        self::assertSame(2, $client->getConfig('connect_timeout'));
        self::assertSame(5, $client->getConfig('timeout'));
        self::assertFalse($client->getConfig('allow_redirects'));
    }

    private function readClient(object $owner, string $property): Client
    {
        return new ReflectionProperty($owner, $property)->getValue($owner);
    }
}
