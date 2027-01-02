<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * public/robots.txt, read the way RFC 9309 tells a crawler to read it.
 */
#[Group('RobotsTxt')]
final class RobotsTxtTest extends TestCase
{
    private const string ROBOTS_TXT_PATH = __DIR__ . '/../../public/robots.txt';

    /** @var list<string> */
    private const array PUBLIC_PATHS = [
        '/',
        '/compendium/retail/spell/196840-frost-shock',
        '/route/murder-row/abcdefg/my-route',
        '/routes/retail/murder-row/new',
    ];

    /** @var list<string> */
    private const array FORM_PATHS = [
        '/login',
        '/login?redirect=https%3A%2F%2Fkeystone.guru%2F',
        '/register',
        '/translate',
        '/translate/de_DE/spells',
        '/index.php/login',
        '/index.php/register',
        '/index.php/translate/de_DE',
    ];

    #[Test]
    #[DataProvider('welcomeCrawlerProvider')]
    public function robotsTxt_givenWelcomeCrawler_allowsThePublicPages(string $crawler): void
    {
        // Act
        $allowed = $this->getAllowedPaths($crawler, self::PUBLIC_PATHS);

        // Assert
        self::assertSame(self::PUBLIC_PATHS, $allowed);
    }

    #[Test]
    #[DataProvider('welcomeCrawlerProvider')]
    public function robotsTxt_givenWelcomeCrawler_disallowsTheFormPages(string $crawler): void
    {
        // Act
        $allowed = $this->getAllowedPaths($crawler, self::FORM_PATHS);

        // Assert
        self::assertSame([], $allowed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function welcomeCrawlerProvider(): array
    {
        return self::toDataSets([
            'Googlebot', 'Bingbot', 'Applebot', 'Baiduspider', 'DuckDuckBot', 'PetalBot', 'SeekportBot', 'YandexBot', 'YepBot',
            'Amzn-SearchBot', 'ChatGPT-User', 'Claude-SearchBot', 'Claude-User', 'DuckAssistBot',
            'Kimi-SearchBot', 'meta-webindexer', 'MistralAI-Index', 'OAI-SearchBot', 'PerplexityBot',
            'facebookexternalhit', 'CriteoBot', 'ias_crawler', 'proximic',
            'some-crawler-nobody-named',
        ]);
    }

    /**
     * Google's ad crawlers ignore the rules of *, so only a group that names them reaches them.
     */
    #[Test]
    #[DataProvider('googleAdCrawlerProvider')]
    public function robotsTxt_givenGoogleAdCrawler_disallowsOnlyTheFormPages(string $crawler): void
    {
        // Act
        $allowed = $this->getAllowedPaths($crawler, [...self::PUBLIC_PATHS, ...self::FORM_PATHS], false);

        // Assert
        self::assertSame(self::PUBLIC_PATHS, $allowed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function googleAdCrawlerProvider(): array
    {
        return self::toDataSets(['AdsBot-Google', 'AdsBot-Google-Mobile', 'Mediapartners-Google']);
    }

    #[Test]
    #[DataProvider('unwelcomeCrawlerProvider')]
    public function robotsTxt_givenUnwelcomeCrawler_disallowsEveryPage(string $crawler): void
    {
        // Act
        $allowed = $this->getAllowedPaths($crawler, [...self::PUBLIC_PATHS, ...self::FORM_PATHS]);

        // Assert
        self::assertSame([], $allowed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unwelcomeCrawlerProvider(): array
    {
        return self::toDataSets([
            'AI2Bot', 'Amazonbot', 'Applebot-Extended', 'Bytespider', 'CCBot', 'ClaudeBot', 'ClueWeb-Crawler', 'Cotoyogi',
            'ElevenlabsCrawler', 'GPTBot', 'ImagesiftBot', 'KimiBot', 'meta-externalagent', 'MistralAI-Training', 'omgili', 'omgilibot',
            'panscient.com', 'Reflectionbot', 'VelenPublicWebCrawler', 'Webzio', 'Webzio-Extended',
            'Epochal-Search', 'ExaSearchBot', 'KeenableBot', 'ShapBot',
            'AhrefsBot', 'AhrefsSiteAudit', 'barkrowler', 'BLEXBot', 'DataForSeoBot', 'dotbot', 'MJ12bot', 'rogerbot', 'RyteBot',
            'SemrushBot', 'SemrushBot-BA', 'SemrushBot-ESI', 'SemrushBot-FT', 'SemrushBot-OCOB', 'SemrushBot-SI', 'SemrushBot-SWA',
            'SEOkicks', 'SERankingBacklinksBot', 'serpstatbot', 'SiteAuditBot', 'SplitSignalBot',
            'carbon-umbrella-bot', 'MetadataScraper',
        ]);
    }

    #[Test]
    #[DataProvider('matcherProvider')]
    public function isAllowed_givenRobotsTxt_followsTheStandard(string $robotsTxt, string $crawler, string $path, bool $expected): void
    {
        // Act
        $allowed = self::isAllowed($robotsTxt, $crawler, $path);

        // Assert
        self::assertSame($expected, $allowed);
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function matcherProvider(): array
    {
        $groups = "User-agent: *\nDisallow: /form\n\nUser-agent: A-Bot\n# comment\nUser-agent: B-Bot\nAllow: /b/open\nDisallow: /b\n";

        return [
            'no group for the crawler falls back to *' => [$groups, 'C-Bot', '/form', false],
            'a group of its own replaces *'            => [$groups, 'A-Bot', '/form', true],
            'the first agent of a shared group'        => [$groups, 'A-Bot', '/b', false],
            'the token is compared without case'       => [$groups, 'b-bot', '/b', false],
            'the token is compared whole'              => [$groups, 'B', '/b', true],
            'a rule is a prefix'                       => [$groups, 'B-Bot', '/bcd?e=f', false],
            'a rule starts at the root'                => [$groups, 'B-Bot', '/a/b', true],
            'the longest rule wins'                    => [$groups, 'B-Bot', '/b/open/1', true],
            'an empty disallow allows everything'      => ["User-agent: *\nDisallow:\n", 'A-Bot', '/', true],
            'groups of the same crawler are one group' => ["User-agent: A\nDisallow: /a\n\nUser-agent: A\nDisallow: /b\n", 'A', '/a', false],
        ];
    }

    /**
     * @param  list<string> $paths
     * @return list<string>
     */
    private function getAllowedPaths(string $crawler, array $paths, bool $obeysRulesForAll = true): array
    {
        $robotsTxt = (string)file_get_contents(self::ROBOTS_TXT_PATH);

        return array_values(array_filter(
            $paths,
            static fn(string $path): bool => self::isAllowed($robotsTxt, $crawler, $path, $obeysRulesForAll),
        ));
    }

    /**
     * RFC 9309 without the * and $ wildcards in paths, which public/robots.txt does not use.
     */
    private static function isAllowed(string $robotsTxt, string $crawler, string $path, bool $obeysRulesForAll = true): bool
    {
        /** @var array<string, array<string, bool>> $rulesByAgent */
        $rulesByAgent  = [];
        $agents        = [];
        $readingAgents = false;
        foreach (preg_split('/\R/', $robotsTxt) ?: [] as $line) {
            if (preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#\s]*)/i', $line, $matches) !== 1) {
                continue;
            }

            [, $field, $value] = $matches;
            if (strcasecmp($field, 'user-agent') === 0) {
                $agents        = $readingAgents ? [...$agents, strtolower($value)] : [strtolower($value)];
                $readingAgents = true;

                $rulesByAgent[strtolower($value)] ??= [];
                continue;
            }

            $readingAgents = false;
            foreach ($agents as $agent) {
                $rulesByAgent[$agent][$value] = strcasecmp($field, 'allow') === 0;
            }
        }

        $rulesForAll   = $obeysRulesForAll ? $rulesByAgent['*'] ?? [] : [];
        $allowed       = true;
        $longestLength = 0;
        foreach ($rulesByAgent[strtolower($crawler)] ?? $rulesForAll as $prefix => $isAllow) {
            if (str_starts_with($path, $prefix) && strlen($prefix) > $longestLength) {
                $allowed       = $isAllow;
                $longestLength = strlen($prefix);
            }
        }

        return $allowed;
    }

    /**
     * @param  list<string>                 $crawlers
     * @return array<string, array{string}>
     */
    private static function toDataSets(array $crawlers): array
    {
        return array_combine($crawlers, array_map(static fn(string $crawler): array => [$crawler], $crawlers));
    }
}
