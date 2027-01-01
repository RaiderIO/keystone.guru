<?php

namespace Tests\Unit\App\Http;

use App\Http\CrawlerUserAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('PageView')]
final class CrawlerUserAgentTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('matches_givenACrawler_returnsTrue_dataProvider')]
    public function matches_givenACrawler_returnsTrue(?string $userAgent): void
    {
        // Act
        $result = CrawlerUserAgent::matches($userAgent);

        // Assert
        $this->assertTrue($result);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function matches_givenACrawler_returnsTrue_dataProvider(): array
    {
        return [
            'KeenableBot'      => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; KeenableBot/1.0; +https://keenable.ai/bot)'],
            'Googlebot'        => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'SemrushBot'       => ['Mozilla/5.0 (compatible; SemrushBot/7~bl; +http://www.semrush.com/bot.html)'],
            'bingbot'          => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm) Chrome/139.0.0.0 Safari/537.36'],
            'AhrefsBot'        => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'],
            'Meta AI'          => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/159.0.0.0 Safari/537.36 (compatible; meta-webindexer/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler))'],
            'AdSense'          => ['Mediapartners-Google'],
            'Discord preview'  => ['Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)'],
            'HTTP library'     => ['python-requests/2.34.2'],
            'headless Chrome'  => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/139.0.0.0 Safari/537.36'],
            'empty user agent' => [' '],
            'no user agent'    => [null],
        ];
    }

    #[Test]
    #[DataProvider('matches_givenABrowser_returnsFalse_dataProvider')]
    public function matches_givenABrowser_returnsFalse(string $userAgent): void
    {
        // Act
        $result = CrawlerUserAgent::matches($userAgent);

        // Assert
        $this->assertFalse($result);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function matches_givenABrowser_returnsFalse_dataProvider(): array
    {
        return [
            'Chrome'          => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36'],
            'Firefox'         => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:142.0) Gecko/20100101 Firefox/142.0'],
            'Safari'          => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15'],
            'Edge'            => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Safari/537.36 Edg/139.0.0.0'],
            'Opera'           => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Safari/537.36 OPR/121.0.0.0'],
            'Safari on iOS'   => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1'],
            'Android'         => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/139.0.0.0 Mobile Safari/537.36'],
            'Discord desktop' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) discord/1.0.9205 Chrome/134.0.6998.205 Electron/35.3.0 Safari/537.36'],
        ];
    }
}
