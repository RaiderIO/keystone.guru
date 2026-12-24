<?php

namespace Tests\Unit\App\Logic\Utils;

use App\Logic\Utils\ApiRequestPath;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('ApiRequestPath')]
final class ApiRequestPathTest extends TestCase
{
    #[Test]
    #[DataProvider('matches_givenApiSurfacePath_returnsTrue_dataProvider')]
    public function matches_givenApiSurfacePath_returnsTrue(string $pathInfo): void
    {
        // Act
        $result = ApiRequestPath::matches($pathInfo);

        // Assert
        $this->assertTrue($result);
    }

    public static function matches_givenApiSurfacePath_returnsTrue_dataProvider(): Generator
    {
        yield ['/ajax/brushline'];
        yield ['/ajax/profile/adfree/1'];

        yield ['/api/v1/dungeon'];
        yield ['/api/v1/route'];

        // A bare '/api/' with nothing behind it, which Request::decodedPath() would trim to "api"
        yield ['/api/'];
        yield ['/ajax/'];

        // The whitelisted /ajax/ paths ARE API requests; that they additionally render a view is a
        // view-layer concern owned by ViewService::shouldLoadViewVariables(), not by this class
        yield ['/ajax/search'];
        yield ['/ajax/dungeonroute/search'];
        yield ['/ajax/view'];
    }

    #[Test]
    #[DataProvider('matches_givenNonApiPath_returnsFalse_dataProvider')]
    public function matches_givenNonApiPath_returnsFalse(string $pathInfo): void
    {
        // Act
        $result = ApiRequestPath::matches($pathInfo);

        // Assert
        $this->assertFalse($result);
    }

    public static function matches_givenNonApiPath_returnsFalse_dataProvider(): Generator
    {
        // The trailing slash on the '/api/' prefix is load bearing: these must all stay outside the
        // API surface, so '/api' without a trailing segment is a normal page that 404s in HTML
        yield ['/api'];
        yield ['/api.zip'];
        yield ['/apis/controllers/users.js'];
        yield ['/api_keys.json'];

        yield ['/'];
        yield ['/misc/legal'];
    }
}
