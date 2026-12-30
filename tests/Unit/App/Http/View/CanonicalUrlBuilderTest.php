<?php

namespace Tests\Unit\App\Http\View;

use App\Http\View\CanonicalUrlBuilder;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\UrlGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('View')]
#[Group('CanonicalUrl')]
final class CanonicalUrlBuilderTest extends PublicTestCase
{
    private const string CANONICAL_HOST = 'https://canonical.example';

    protected function setUp(): void
    {
        parent::setUp();

        // The slash at the end is how some environments write it
        config(['app.url' => sprintf('%s/', self::CANONICAL_HOST)]);
    }

    #[Test]
    public function getCanonicalUrl_givenRequestOnAnotherHost_returnsTheAddressOnTheCanonicalHost(): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/about', 'about', 'misc.about');

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame('https://canonical.example/about', $canonicalUrl);
    }

    #[Test]
    #[DataProvider('queries')]
    public function getCanonicalUrl_givenQueryParameters_keepsOnlyThoseOfAnotherPage(string $query, string $expectedQuery): void
    {
        // Arrange
        $request = $this->createRequest(sprintf('http://other.example/list?%s', $query), 'list', 'some.list');

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame(sprintf('https://canonical.example/list%s', $expectedQuery), $canonicalUrl);
    }

    /** @return array<string, array{string, string}> */
    public static function queries(): array
    {
        return [
            'page number'                   => ['page=2', '?page=2'],
            'first page'                    => ['page=1', ''],
            'search and filters'            => ['search=big%20pull&category_id=3', '?category_id=3&search=big%20pull'],
            'filters left empty'            => ['search=&category_id=', ''],
            'default sorting'               => ['sort=season', ''],
            'other sorting'                 => ['sort=routes', '?sort=routes'],
            'week of the affixes'           => ['offset=-3', '?offset=-3'],
            'current week of the affixes'   => ['offset=0', ''],
            'language'                      => ['lang=de_DE_ai', '?lang=de_DE_ai'],
            'unknown'                       => ['minMythicLevel=10', '?minMythicLevel=10'],
            'order'                         => ['b=1&a=2', '?a=2&b=1'],
            'campaign'                      => ['utm_source=x&utm_medium=y&page=2', '?page=2'],
            'click id'                      => ['gclid=x&fbclid=y&msclkid=z&page=2', '?page=2'],
            'referrer'                      => ['ref=x&page=2', '?page=2'],
            'where to go after logging in'  => ['redirect=%2Fteams', ''],
            'position of the map'           => ['lat=1.5&lng=2.5&z=3', ''],
            'hidden routes of a comparison' => ['hidden=abc', ''],
            'access token'                  => ['token=abc', ''],
            'secret'                        => ['secret=abc', ''],
            'page size'                     => ['limit=10', ''],
        ];
    }

    #[Test]
    #[DataProvider('embedRouteNames')]
    public function getCanonicalUrl_givenEmbed_dropsTheStylingParameters(string $routeName): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/x/embed?style=compact&showTitle=0', 'x/embed', $routeName);

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame('https://canonical.example/x/embed', $canonicalUrl);
    }

    /** @return array<string, array{string}> */
    public static function embedRouteNames(): array
    {
        return [
            'route'            => ['dungeonroute.embed'],
            'floor of a route' => ['dungeonroute.embed.floor'],
        ];
    }

    #[Test]
    #[DataProvider('embedQueries')]
    public function getCanonicalUrl_givenEmbedWithQueryParameters_keepsThoseThatChangeWhatItShows(string $query, string $expectedQuery): void
    {
        // Arrange
        $request = $this->createRequest(sprintf('http://other.example/x/embed?%s', $query), 'x/embed', 'dungeon.heatmap.gameversion.embed');

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame(sprintf('https://canonical.example/x/embed%s', $expectedQuery), $canonicalUrl);
    }

    /** @return array<string, array{string, string}> */
    public static function embedQueries(): array
    {
        return [
            'floors apart'   => ['mapFacadeStyle=split_floors&showHeader=0', '?mapFacadeStyle=split_floors'],
            'language'       => ['locale=de&style=compact', '?locale=de'],
            'filter'         => ['minMythicLevel=20&defaultZoom=2', '?minMythicLevel=20'],
            'colours'        => ['headerBackgroundColor=%23fff&mapBackgroundColor=%23000', ''],
            'state of pulls' => ['pullsDefaultState=1&pullsHideOnMove=1', ''],
            'access token'   => ['token=abc', ''],
        ];
    }

    #[Test]
    public function getCanonicalUrl_givenEmbedUnderAnotherTitle_returnsTheAddressUnderItsOwnTitle(): void
    {
        // Arrange
        $dungeon      = new Dungeon()->forceFill(['id' => 1, 'slug' => 'own-dungeon']);
        $dungeonRoute = new DungeonRoute()->forceFill(['dungeon_id' => 1, 'public_key' => 'abcdefg', 'title' => 'New title'])->setRelation('dungeon', $dungeon);

        $request = $this->createRequest('http://other.example/route/own-dungeon/abcdefg/old-title/embed', 'route/{dungeon}/{dungeonroute}/{title?}/embed', 'dungeonroute.embed');
        $this->getRoute($request)->setParameter('dungeon', $dungeon);
        $this->getRoute($request)->setParameter('dungeonroute', $dungeonRoute);

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame('https://canonical.example/route/own-dungeon/abcdefg/new-title/embed', $canonicalUrl);
    }

    #[Test]
    #[DataProvider('pagesWithoutCanonicalUrl')]
    public function getCanonicalUrl_givenPageThatIsNotPublic_returnsNull(string $method, string $routeName, string $middleware): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/x', 'x', $routeName, $method, $middleware);

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertNull($canonicalUrl);
    }

    /** @return array<string, array{string, string, string}> */
    public static function pagesWithoutCanonicalUrl(): array
    {
        return [
            'logged in only'       => ['GET', 'profile.edit', 'auth'],
            'logged in by a guard' => ['GET', 'profile.edit', 'auth:web'],
            'edit page'            => ['GET', 'dungeonroute.edit', 'web'],
            'floor of edit page'   => ['GET', 'dungeonroute.edit.floor', 'web'],
            'preview'              => ['GET', 'dungeonroute.preview', 'web'],
            'app authorization'    => ['GET', 'passport.authorizations.authorize', 'web'],
            'password reset'       => ['GET', 'password.reset', 'web'],
            'team invite'          => ['GET', 'team.invite', 'web'],
            'answer to a form'     => ['POST', 'misc.about', 'web'],
        ];
    }

    #[Test]
    public function getCanonicalUrl_givenAddressThatMatchesNoRoute_returnsNull(): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/x', '{any}', 'fallback');
        $this->getRoute($request)->fallback();

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertNull($canonicalUrl);
    }

    #[Test]
    public function getCanonicalUrl_givenModelRequestedInAnotherCase_returnsTheAddressTheSiteLinksTo(): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/user/NAME', 'user/{user:slug}', 'profile.view');
        $this->getRoute($request)->setParameter('user', new User()->forceFill(['slug' => 'name']));

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame('https://canonical.example/user/name', $canonicalUrl);
    }

    #[Test]
    public function getCanonicalUrl_givenRouteUnderAnotherDungeon_returnsTheAddressUnderItsOwnDungeon(): void
    {
        // Arrange
        $ownDungeon   = new Dungeon()->forceFill(['id' => 1, 'slug' => 'own-dungeon']);
        $otherDungeon = new Dungeon()->forceFill(['id' => 2, 'slug' => 'other-dungeon']);
        $dungeonRoute = new DungeonRoute()->forceFill(['dungeon_id' => 1, 'public_key' => 'abcdefg'])->setRelation('dungeon', $ownDungeon);

        $request = $this->createRequest('http://other.example/route/other-dungeon/abcdefg', 'route/{dungeon}/{dungeonroute}', 'dungeonroute.view');
        $this->getRoute($request)->setParameter('dungeon', $otherDungeon);
        $this->getRoute($request)->setParameter('dungeonroute', $dungeonRoute);

        // Act
        $canonicalUrl = $this->getCanonicalUrl($request);

        // Assert
        self::assertSame('https://canonical.example/route/own-dungeon/abcdefg', $canonicalUrl);
    }

    #[Test]
    public function getShareUrl_givenPageWithoutCanonicalUrl_returnsItsPathOnTheCanonicalHost(): void
    {
        // Arrange
        $request = $this->createRequest('http://other.example/profile?tab=routes', 'profile', 'profile.edit', 'GET', 'auth');

        // Act
        $shareUrl = $this->createBuilder($request)->getShareUrl($request);

        // Assert
        self::assertSame('https://canonical.example/profile', $shareUrl);
    }

    private function getCanonicalUrl(Request $request): ?string
    {
        return $this->createBuilder($request)->getCanonicalUrl($request);
    }

    private function getRoute(Request $request): Route
    {
        $route = $request->route();
        self::assertInstanceOf(Route::class, $route);

        return $route;
    }

    private function createBuilder(Request $request): CanonicalUrlBuilder
    {
        return new CanonicalUrlBuilder(new UrlGenerator(new RouteCollection(), $request));
    }

    private function createRequest(
        string $url,
        string $uri,
        string $routeName,
        string $method = 'GET',
        string $middleware = 'web',
    ): Request {
        $request = Request::create($url, $method);
        $route   = new Route($method, $uri, ['uses' => static fn() => null, 'middleware' => [$middleware]])->name($routeName);
        $route->bind($request);
        $request->setRouteResolver(static fn() => $route);

        return $request;
    }
}
