<?php

namespace App\Providers;

use App\Service\Discord\DiscordApiService;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\RequestOptions;
use Illuminate\Support\ServiceProvider;
use MarvinLabs\DiscordLogger\Contracts\DiscordWebHook;
use MarvinLabs\DiscordLogger\Discord\GuzzleWebHook;
use Override;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Gives everything that talks to Discord an HTTP client with timeouts that does not follow redirects: Guzzle repeats a
 * redirected post as a GET, which delivers nothing and still succeeds. The client is not bound as Guzzle's Client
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
            static fn(DiscordWebHook $webHook): DiscordWebHook => new GuzzleWebHook(self::createLogClient(), $webHook->getUrl()),
        );
    }

    /**
     * The logger package only takes a 4xx or 5xx as a failure.
     */
    private static function createLogClient(): Client
    {
        $handler = HandlerStack::create();
        $handler->push(Middleware::mapResponse(static function (ResponseInterface $response): ResponseInterface {
            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400) {
                throw new RuntimeException(sprintf('Discord answered with a redirect (%d)', $status));
            }

            return $response;
        }));

        return self::createClient(['handler' => $handler]);
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function createClient(array $options = []): Client
    {
        return new Client([
            ...$options,
            RequestOptions::CONNECT_TIMEOUT => config('keystoneguru.webhook.discord.connect_timeout'),
            RequestOptions::TIMEOUT         => config('keystoneguru.webhook.discord.timeout'),
            RequestOptions::ALLOW_REDIRECTS => false,
        ]);
    }
}
