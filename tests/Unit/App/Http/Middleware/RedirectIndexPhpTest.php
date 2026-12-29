<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\RedirectIndexPhp;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Middleware')]
#[Group('RedirectIndexPhp')]
final class RedirectIndexPhpTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('indexPhpAddresses')]
    public function handle_givenIndexPhpAddress_returnsPermanentRedirectToTheAddressWithoutIt(
        string $method,
        string $uri,
        string $expectedLocation,
    ): void {
        // Arrange
        $request = $this->createRequest($method, $uri);

        // Act
        $response = new RedirectIndexPhp()->handle($request, static fn() => new Response('from next'));

        // Assert
        self::assertSame(301, $response->getStatusCode());
        self::assertSame($expectedLocation, $response->headers->get('Location'));
    }

    /** @return array<string, array{string, string, string}> */
    public static function indexPhpAddresses(): array
    {
        return [
            'path'                              => ['GET', '/index.php/routes/retail', '/routes/retail'],
            'path and query, exactly as sent'   => ['GET', '/index.php/search?title=a%20b&x[]=1&x[]=2', '/search?title=a%20b&x[]=1&x[]=2'],
            'HEAD'                              => ['HEAD', '/index.php/about?x=1', '/about?x=1'],
            'front page'                        => ['GET', '/index.php', '/'],
            'front page with query'             => ['GET', '/index.php?x=1', '/?x=1'],
            'repeated'                          => ['GET', '/index.php/index.php/about', '/about'],
            'leading slashes'                   => ['GET', '//index.php/about', '/about'],
            'path that would name another host' => ['GET', '/index.php//example.com/about', '/example.com/about'],
            'the same with a backslash'         => ['GET', '/index.php/\\example.com/about', '/example.com/about'],
        ];
    }

    #[Test]
    #[DataProvider('otherRequests')]
    public function handle_givenAnyOtherRequest_returnsTheResponseOfNext(string $method, string $uri): void
    {
        // Arrange
        $request = $this->createRequest($method, $uri);

        // Act
        $response = new RedirectIndexPhp()->handle($request, static fn() => new Response('from next'));

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('from next', $response->getContent());
    }

    /** @return array<string, array{string, string}> */
    public static function otherRequests(): array
    {
        return [
            'POST'                       => ['POST', '/index.php/login'],
            'PUT'                        => ['PUT', '/index.php/ajax/abc'],
            'DELETE'                     => ['DELETE', '/index.php/ajax/abc'],
            'OPTIONS'                    => ['OPTIONS', '/index.php/api/v1/route'],
            'address without index.php'  => ['GET', '/about'],
            'name that only starts so'   => ['GET', '/index.phpx/about'],
            'index.php inside the path'  => ['GET', '/about/index.php/about'],
            'index.php inside the query' => ['GET', '/about?from=/index.php/about'],
        ];
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenIndexPhpAddressOfAPage_redirectsBeforeThePageIsServed(): void
    {
        // Arrange
        $uri = '/index.php/about?x=1';

        // Act
        $response = $this->get($uri);

        // Assert
        $response->assertStatus(301);
        self::assertSame('/about?x=1', $response->headers->get('Location'));
    }

    private function createRequest(string $method, string $uri): Request
    {
        $request = Request::create('/', $method);
        // Request::create() normalizes the address, a web server passes it on as it was sent
        $request->server->set('REQUEST_URI', $uri);

        return $request;
    }
}
