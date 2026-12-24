<?php

namespace Tests\Feature\App\Providers;

use App\Service\Discord\DiscordApiService;
use GuzzleHttp\Client;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\ServiceProvider as DiscordLoggerServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCases\PublicTestCase;

#[Group('Discord')]
final class DiscordServiceProviderTest extends PublicTestCase
{
    private const string WEBHOOK_URL = 'https://discord.example/api/webhooks/1/webhook-token';

    #[Test]
    public function register_givenLoggerPackageRegistersAgain_returnsWebHookWithTimeouts(): void
    {
        // Arrange - the package's provider binding after ours is the order that overwrites a plain bind()
        $this->app->register(DiscordLoggerServiceProvider::class, true);

        // Act
        $webHook = $this->app->make(DiscordWebHook::class, ['url' => self::WEBHOOK_URL]);

        // Assert
        self::assertSame(self::WEBHOOK_URL, $webHook->getUrl());
        $this->assertHasTimeouts($this->readClient($webHook, 'http'));
    }

    #[Test]
    public function register_givenDiscordApiService_returnsServiceWithTimeouts(): void
    {
        // Act
        $service = $this->app->make(DiscordApiService::class);

        // Assert
        $this->assertHasTimeouts($this->readClient($service, 'client'));
    }

    #[Test]
    public function register_givenAnotherConsumerOfGuzzle_leavesItsClientAlone(): void
    {
        // Act & Assert - the scheduler picks up a bound Client for its pings
        self::assertFalse($this->app->bound(Client::class));
    }

    private function assertHasTimeouts(Client $client): void
    {
        self::assertSame(2, $client->getConfig('connect_timeout'));
        self::assertSame(5, $client->getConfig('timeout'));
    }

    private function readClient(object $owner, string $property): Client
    {
        return new ReflectionProperty($owner, $property)->getValue($owner);
    }
}
