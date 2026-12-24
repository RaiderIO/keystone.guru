<?php

namespace App\Providers;

use App\Service\Discord\DiscordApiService;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\ServiceProvider;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\Discord\GuzzleWebHook;
use Override;

/**
 * Gives everything that talks to Discord an HTTP client with timeouts. The client is not bound as Guzzle's Client
 * itself: the scheduler's pings, for one, would pick it up as well.
 */
class DiscordServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->app->when(DiscordApiService::class)
            ->needs(Client::class)
            ->give(static fn(): Client => self::createClient());

        // An extender survives a later bind() of the same abstract, so this holds whether the logger package's own
        // provider registers before or after this one
        $this->app->extend(
            DiscordWebHook::class,
            static fn(DiscordWebHook $webHook): DiscordWebHook => new GuzzleWebHook(self::createClient(), $webHook->getUrl()),
        );
    }

    private static function createClient(): Client
    {
        return new Client([
            RequestOptions::CONNECT_TIMEOUT => config('keystoneguru.webhook.discord.connect_timeout'),
            RequestOptions::TIMEOUT         => config('keystoneguru.webhook.discord.timeout'),
        ]);
    }
}
