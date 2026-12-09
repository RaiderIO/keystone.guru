<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\DebugInfoContextLogger;
use App\Http\Middleware\Logging\DebugInfoContextLoggerLoggingInterface;
use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Middleware')]
#[Group('DebugInfoContextLogger')]
final class DebugInfoContextLoggerTest extends PublicTestCase
{
    #[Test]
    public function buildLogContext_givenProductionUrlWithSensitiveQueryParameters_redactsThem(): void
    {
        // Arrange
        config(['app.type' => 'production']);
        $middleware = new DebugInfoContextLogger($this->createStub(DebugInfoContextLoggerLoggingInterface::class));
        $request    = Request::create('https://keystone.guru/patreon-link', 'GET', [
            'code'  => 'oauthcode123',
            'state' => 'oauthstate456',
            'page'  => '2',
        ]);
        $previewRequest = Request::create('https://keystone.guru/route/x/abc/x/preview/4', 'GET', [
            'secret' => 'c0ffee',
            'z'      => '1',
        ]);

        // Act
        $context        = $middleware->buildLogContext($request);
        $previewContext = $middleware->buildLogContext($previewRequest);

        // Assert
        self::assertSame('https://keystone.guru/patreon-link?code=[Filtered]&page=2&state=[Filtered]', $context['url']);
        self::assertSame('https://keystone.guru/route/x/abc/x/preview/4?secret=[Filtered]&z=1', $previewContext['url']);
    }

    #[Test]
    public function buildLogContext_givenLocalAppType_omitsTheUrl(): void
    {
        // Arrange
        config(['app.type' => 'local']);
        $middleware = new DebugInfoContextLogger($this->createStub(DebugInfoContextLoggerLoggingInterface::class));
        $request    = Request::create('https://keystone.guru/patreon-link', 'GET', ['code' => 'oauthcode123']);

        // Act
        $context = $middleware->buildLogContext($request);

        // Assert
        self::assertArrayHasKey('correlationId', $context);
        self::assertArrayNotHasKey('url', $context);
    }

    #[Test]
    #[DataProvider('dungeonRouteParameterNameProvider')]
    public function buildLogContext_givenDungeonRouteRouteParameter_returnsItsPublicKeyAndMappingVersionId(string $parameterName): void
    {
        // Arrange
        $middleware   = new DebugInfoContextLogger($this->createStub(DebugInfoContextLoggerLoggingInterface::class));
        $dungeonRoute = new DungeonRoute();
        $dungeonRoute->forceFill([
            'public_key'         => 'abc1234',
            'mapping_version_id' => 4321,
        ]);
        $request = $this->createRequestWithRouteParameter($parameterName, $dungeonRoute);

        // Act
        $context = $middleware->buildLogContext($request);

        // Assert
        self::assertSame('abc1234', $context['publicKey'] ?? null);
        self::assertSame(4321, $context['mappingVersionId'] ?? null);
        self::assertArrayHasKey('correlationId', $context);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dungeonRouteParameterNameProvider(): array
    {
        return [
            'dungeonroute' => ['dungeonroute'],
            'dungeonRoute' => ['dungeonRoute'],
        ];
    }

    #[Test]
    public function buildLogContext_givenUnboundDungeonRouteRouteParameter_returnsNoDungeonRouteContext(): void
    {
        // Arrange
        $middleware = new DebugInfoContextLogger($this->createStub(DebugInfoContextLoggerLoggingInterface::class));
        $request    = $this->createRequestWithRouteParameter('dungeonroute', 'abc1234');

        // Act
        $context = $middleware->buildLogContext($request);

        // Assert
        self::assertArrayHasKey('correlationId', $context);
        self::assertArrayNotHasKey('publicKey', $context);
        self::assertArrayNotHasKey('mappingVersionId', $context);
    }

    private function createRequestWithRouteParameter(string $parameterName, DungeonRoute|string $value): Request
    {
        $request = Request::create('/route/abc1234');
        $route   = new Route('GET', sprintf('route/{%s}', $parameterName), static fn() => null);
        $route->bind($request);
        $route->setParameter($parameterName, $value);
        $request->setRouteResolver(static fn() => $route);

        return $request;
    }
}
