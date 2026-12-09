<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\PoweredBySwoole;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Swoole\Http\Server;
use Tests\TestCases\PublicTestCase;

#[Group('Middleware')]
#[Group('PoweredBySwoole')]
final class PoweredBySwooleTest extends PublicTestCase
{
    #[Test]
    public function handle_givenSwooleServerBound_returnsPoweredBySwooleHeader(): void
    {
        // Arrange
        if (!extension_loaded('swoole') && !extension_loaded('openswoole')) {
            self::markTestSkipped('The swoole extension is not loaded');
        }

        app()->instance(Server::class, new \stdClass());
        $middleware = new PoweredBySwoole();

        try {
            // Act
            $response = $middleware->handle(Request::create('/'), static fn() => new Response('ok', 200));

            // Assert
            self::assertSame('Swoole', $response->headers->get('X-Powered-By'));
            self::assertSame('ok', $response->getContent());
        } finally {
            app()->forgetInstance(Server::class);
        }
    }

    #[Test]
    public function handle_givenNoSwooleServer_returnsNoPoweredByHeader(): void
    {
        // Arrange
        app()->forgetInstance(Server::class);
        $middleware = new PoweredBySwoole();

        // Act
        $response = $middleware->handle(Request::create('/'), static fn() => new Response('ok', 200));

        // Assert
        self::assertFalse($response->headers->has('X-Powered-By'));
        self::assertSame('ok', $response->getContent());
    }
}
