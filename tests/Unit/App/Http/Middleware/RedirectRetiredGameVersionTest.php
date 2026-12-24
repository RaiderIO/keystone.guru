<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\RedirectRetiredGameVersion;
use App\Models\GameVersion\GameVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Middleware')]
#[Group('RedirectRetiredGameVersion')]
#[Group(Tier::FULL)]
final class RedirectRetiredGameVersionTest extends PublicTestCase
{
    #[Test]
    public function handle_givenUnboundRetiredGameVersionKey_returnsRedirectToTheRetiredIntoGameVersion(): void
    {
        // Arrange
        $request = $this->createRequestWithGameVersionParameter(
            sprintf('/unbound-test/%s/page?a=1', GameVersion::GAME_VERSION_WRATH),
            GameVersion::GAME_VERSION_WRATH,
        );

        // Act
        $response = new RedirectRetiredGameVersion()->handle($request, static fn() => new Response('from next', 200));

        // Assert
        self::assertSame(301, $response->getStatusCode());
        self::assertSame(
            sprintf('%s?a=1', url(sprintf('unbound-test/%s/page', GameVersion::GAME_VERSION_RETAIL))),
            $response->headers->get('Location'),
        );
    }

    #[Test]
    public function handle_givenUnboundActiveGameVersionKey_returnsTheResponseOfNext(): void
    {
        // Arrange
        $request = $this->createRequestWithGameVersionParameter(
            sprintf('/unbound-test/%s/page', GameVersion::GAME_VERSION_RETAIL),
            GameVersion::GAME_VERSION_RETAIL,
        );

        // Act
        $response = new RedirectRetiredGameVersion()->handle($request, static fn() => new Response('from next', 200));

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('from next', $response->getContent());
    }

    #[Test]
    public function handle_givenRetiredGameVersionWhoseTargetDoesNotExist_returnsTheResponseOfNext(): void
    {
        // Arrange
        $gameVersion = new GameVersion([
            'key'                          => 'retired-into-nothing',
            'retired_into_game_version_id' => 999999,
        ]);
        $request = $this->createRequestWithGameVersionParameter('/unbound-test/retired-into-nothing/page', $gameVersion);

        // Act
        $response = new RedirectRetiredGameVersion()->handle($request, static fn() => new Response('from next', 200));

        // Assert
        self::assertTrue($gameVersion->isRetired());
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('from next', $response->getContent());
    }

    private function createRequestWithGameVersionParameter(string $uri, GameVersion|string $gameVersion): Request
    {
        $request = Request::create($uri);
        $route   = new Route('GET', 'unbound-test/{gameVersion}/page', static fn() => null);
        $route->bind($request);
        $route->setParameter('gameVersion', $gameVersion);
        $request->setRouteResolver(static fn() => $route);

        return $request;
    }
}
