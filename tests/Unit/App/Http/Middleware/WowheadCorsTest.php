<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\WowheadCors;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Middleware')]
#[Group('WowheadCors')]
final class WowheadCorsTest extends PublicTestCase
{
    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenOptionsPreflight_returnsNoContentWithoutCallingNext(): void
    {
        // Arrange
        $middleware = new WowheadCors();
        $request    = Request::create('/webhook/wowhead/spell', 'OPTIONS');
        $nextCalled = false;

        // Act
        $response = $middleware->handle($request, static function () use (&$nextCalled) {
            $nextCalled = true;

            return new Response('from next', 200);
        });

        // Assert
        self::assertFalse($nextCalled);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    #[Test]
    public function handle_givenPost_returnsTheResponseOfNext(): void
    {
        // Arrange
        $middleware = new WowheadCors();
        $request    = Request::create('/webhook/wowhead/spell', 'POST');

        // Act
        $response = $middleware->handle($request, static fn() => new Response('from next', 201));

        // Assert
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('from next', $response->getContent());
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('allowedOriginProvider')]
    public function handle_givenAllowedOrigin_returnsCorsHeadersForThatOrigin(string $method, string $origin): void
    {
        // Arrange
        $middleware = new WowheadCors();
        $request    = Request::create('/webhook/wowhead/spell', $method, [], [], [], ['HTTP_ORIGIN' => $origin]);

        // Act
        $response = $middleware->handle($request, static fn() => new Response('from next', 200));

        // Assert
        self::assertSame($origin, $response->headers->get('Access-Control-Allow-Origin'));
        self::assertSame('Origin', $response->headers->get('Vary'));
        self::assertSame('POST, OPTIONS', $response->headers->get('Access-Control-Allow-Methods'));
        self::assertSame('Content-Type, X-Import-Token', $response->headers->get('Access-Control-Allow-Headers'));
        self::assertSame('86400', $response->headers->get('Access-Control-Max-Age'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function allowedOriginProvider(): array
    {
        return [
            'preflight from www.wowhead.com' => ['OPTIONS', 'https://www.wowhead.com'],
            'post from wowhead.com'          => ['POST', 'https://wowhead.com'],
        ];
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('disallowedOriginProvider')]
    public function handle_givenDisallowedOrMissingOrigin_returnsNoCorsHeaders(?string $origin): void
    {
        // Arrange
        $middleware = new WowheadCors();
        $server     = $origin === null ? [] : ['HTTP_ORIGIN' => $origin];
        $request    = Request::create('/webhook/wowhead/spell', 'OPTIONS', [], [], [], $server);

        // Act
        $response = $middleware->handle($request, static fn() => new Response('from next', 200));

        // Assert
        self::assertSame(204, $response->getStatusCode());
        self::assertFalse($response->headers->has('Access-Control-Allow-Origin'));
        self::assertFalse($response->headers->has('Access-Control-Allow-Methods'));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function disallowedOriginProvider(): array
    {
        return [
            'no origin'                => [null],
            'other site'               => ['https://evil.example'],
            'http wowhead'             => ['http://www.wowhead.com'],
            'wowhead lookalike suffix' => ['https://www.wowhead.com.evil.example'],
        ];
    }
}
