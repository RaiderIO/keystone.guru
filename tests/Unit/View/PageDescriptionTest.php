<?php

namespace Tests\Unit\View;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every page a guest can open tells search engines and link previews what it has to offer. A page counts as public
 * until it is listed below, so a new one cannot be forgotten.
 */
#[Group('View')]
final class PageDescriptionTest extends TestCase
{
    /**
     * Pages that need no description, by view or by directory (with a trailing slash), and why. A page that a guest
     * can open and that is worth finding does not belong here.
     */
    private const array EXEMPT = [
        'admin/'                                       => 'admins only',
        'errors/'                                      => 'an error, not content',
        'auth/passwords/'                              => 'a step of a password reset, nothing to find or share',
        'collection/edit'                              => 'signed-in users only',
        'collection/index'                             => 'signed-in users only',
        'collection/new'                               => 'signed-in users only',
        'dungeon/explore/gameversion/embed'            => 'a frame in another website, the explore page has the description',
        'dungeon/heatmap/gameversion/embed'            => 'a frame in another website, the heatmap page has the description',
        'dungeon/heatmap/gameversion/embedunsupported' => 'a frame in another website, an error',
        'dungeonroute/compareembed'                    => 'a frame in another website, the compare page has the description',
        'dungeonroute/compareinvalid'                  => 'an error, not content',
        'dungeonroute/embed'                           => 'a frame in another website, the route page has the description',
        'dungeonroute/limitreached'                    => 'signed-in users only',
        'dungeonroute/livesession/view'                => 'signed-in users only',
        'dungeonroute/preview'                         => 'only opened by the thumbnail generator, behind a secret',
        'misc/embed'                                   => 'a test page for the embed',
        'misc/embedexplore'                            => 'a test page for the embed',
        'misc/embedheatmap'                            => 'a test page for the embed',
        'misc/status'                                  => 'read by monitoring',
        'misc/test'                                    => 'no route shows it',
        'notification/index'                           => 'signed-in users only',
        'oauth/authorize'                              => 'signed-in users only',
        'profile/edit'                                 => 'signed-in users only',
        'profile/favorites'                            => 'signed-in users only',
        'profile/leave'                                => 'a warning in front of a link to another website',
        'profile/overview'                             => 'signed-in users only',
        'profile/tags'                                 => 'signed-in users only',
        'team/edit'                                    => 'signed-in users only',
        'team/list'                                    => 'signed-in users only',
        'team/new'                                     => 'signed-in users only',
    ];

    private const string EXPLANATION = <<<'TEXT'
        %s is a page without a description of its own, so search engines and link previews show nothing about it.
        Give it one: a @section('linkpreview') that includes common.general.linkpreview with a 'title' and a
        'description' of 90 to 160 characters that says what this page offers (example: resources/views/misc/about.blade.php).
        Only when no guest can open the page, or it is no content: add it to PageDescriptionTest::EXEMPT with the reason.
        TEXT;

    #[Test]
    #[DataProvider('publicPageProvider')]
    public function page_givenAGuestCanOpenIt_hasItsOwnDescription(string $view): void
    {
        // Act
        $hasDescription = self::hasDescription(self::readView($view));

        // Assert
        self::assertTrue($hasDescription, sprintf(self::EXPLANATION, self::toPath($view)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPageProvider(): array
    {
        $pages = array_filter(self::findPages(), static fn(string $view): bool => self::findExemption($view) === null);

        return array_combine($pages, array_map(static fn(string $view): array => [$view], $pages));
    }

    #[Test]
    #[DataProvider('exemptionProvider')]
    public function exemption_givenItsPages_isStillNeeded(string $exemption): void
    {
        // Act
        $exemptPages = array_filter(
            self::findPages(),
            static fn(string $view): bool => self::findExemption($view) === $exemption && !self::hasDescription(self::readView($view)),
        );

        // Assert
        self::assertNotEmpty($exemptPages, sprintf('No page without a description matches "%s": remove it from PageDescriptionTest::EXEMPT.', $exemption));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function exemptionProvider(): array
    {
        $exemptions = array_keys(self::EXEMPT);

        return array_combine($exemptions, array_map(static fn(string $exemption): array => [$exemption], $exemptions));
    }

    #[Test]
    #[DataProvider('sourceProvider')]
    public function hasDescription_givenSource_returnsWhetherThePageDescribesItself(string $source, bool $expected): void
    {
        // Act
        $hasDescription = self::hasDescription($source);

        // Assert
        self::assertSame($expected, $hasDescription);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function sourceProvider(): array
    {
        $page = "@extends('layouts.sitepage', ['title' => 'A'])\n%s\n@section('content')\n'description' => 'b'\n@endsection";

        return [
            'no link preview'                    => [sprintf($page, ''), false],
            'link preview without a description' => [sprintf($page, "@section('linkpreview')\n@include('common.general.linkpreview', ['title' => 'A'])\n@endsection"), false],
            'link preview with an empty one'     => [sprintf($page, "@section('linkpreview')\n@include('common.general.linkpreview', ['title' => 'A', 'description' => ''])\n@endsection"), false],
            'link preview with a description'    => [sprintf($page, "@section('linkpreview')\n@include('common.general.linkpreview', ['title' => 'A (b)', 'description' => 'c'])\n@endsection"), true],
            'description in its own partial'     => [sprintf($page, "@section('linkpreview')\n@include('dungeonroute.sections.linkpreview')\n@endsection"), true],
            'page with its own head'             => ["<html lang=\"en\"><head>@include('common.general.linkpreview', ['description' => 'c'])</head></html>", true],
        ];
    }

    /**
     * The views that are a whole page: they extend the site's layout, directly or not, or bring their own html tag.
     *
     * @return list<string>
     */
    private static function findPages(): array
    {
        static $pages = null;

        return $pages ??= array_values(array_filter(
            array_map(
                static fn(string $path): string => substr($path, 0, -strlen('.blade.php')),
                array_map(
                    static fn(\SplFileInfo $file): string => substr($file->getPathname(), strlen(self::viewsPath()) + 1),
                    iterator_to_array(Finder::create()->files()->in(self::viewsPath())->exclude(['layouts', 'vendor/mail'])->name('*.blade.php')->sortByName(), false),
                ),
            ),
            static fn(string $view): bool => self::isPage($view),
        ));
    }

    private static function isPage(string $view): bool
    {
        $source = self::readView($view);
        $parent = self::findParent($source);

        return $parent === null ? preg_match('/<html[\s>]/i', $source) === 1 : $parent === 'layouts/app' || self::isPage($parent);
    }

    private static function hasDescription(string $source): bool
    {
        if (preg_match('/@section\(\'linkpreview\'\)(.*?)@endsection/s', $source, $section) === 1) {
            return self::includesDescription($section[1]);
        }

        $parent = self::findParent($source);

        return $parent === null ? self::includesDescription($source) : !str_starts_with($parent, 'layouts/') && self::hasDescription(self::readView($parent));
    }

    private static function includesDescription(string $source): bool
    {
        // The brackets are matched in pairs, so the arguments end where the include does
        preg_match_all('/@include\(\'([\w.\-\/]*linkpreview)\'((?:[^()]++|\((?2)\))*)\)/', $source, $includes, PREG_SET_ORDER);
        foreach ($includes as [, $view, $arguments]) {
            $described = $view === 'common.general.linkpreview'
                ? preg_match('/\'description\'\s*=>\s*+(?!\'\'|""|null\b)/', $arguments) === 1
                : self::includesDescription(self::readView(str_replace('.', '/', $view)));
            if ($described) {
                return true;
            }
        }

        return false;
    }

    private static function findParent(string $source): ?string
    {
        return preg_match('/@extends\(\s*\'([^\']+)\'/', $source, $extends) === 1 ? str_replace('.', '/', $extends[1]) : null;
    }

    private static function findExemption(string $view): ?string
    {
        foreach (array_keys(self::EXEMPT) as $exemption) {
            if ($view === $exemption || (str_ends_with($exemption, '/') && str_starts_with($view, $exemption))) {
                return $exemption;
            }
        }

        return null;
    }

    private static function readView(string $view): string
    {
        return (string)file_get_contents(sprintf('%s/%s.blade.php', self::viewsPath(), $view));
    }

    private static function toPath(string $view): string
    {
        return sprintf('resources/views/%s.blade.php', $view);
    }

    private static function viewsPath(): string
    {
        return sprintf('%s/resources/views', dirname(__DIR__, 3));
    }
}
