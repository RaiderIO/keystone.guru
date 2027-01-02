<?php

namespace Tests\Feature\View;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Each theme carries a full Bootstrap build in a stylesheet of its own, so a page must link its own theme's and no other.
 */
#[Group('View')]
#[Group('Layout')]
#[Group(Tier::FULL)]
final class ThemeStylesheetTest extends PublicTestCase
{
    /**
     * @param string|array<int, string>|null $cookie
     */
    #[Test]
    #[DataProvider('themeCookies')]
    public function appLayout_givenThemeCookie_linksOnlyThatThemesStylesheet(string|array|null $cookie, string $expectedTheme): void
    {
        // Act
        $html = $this->getWithThemeCookie(route('misc.credits'), $cookie, 200);

        // Assert
        $this->assertSame([$expectedTheme], $this->linkedThemes($html));
        $this->assertStringContainsString(sprintf('class="theme %s"', $expectedTheme), $html);
    }

    /**
     * @return array<string, array{string|array<int, string>|null, string}>
     */
    public static function themeCookies(): array
    {
        return [
            'no cookie'       => [null, User::DEFAULT_THEME],
            'darkly'          => [User::THEME_DARKLY, User::THEME_DARKLY],
            'lux'             => [User::THEME_LUX, User::THEME_LUX],
            'vapor'           => [User::THEME_XALATATH, User::THEME_XALATATH],
            'unknown theme'   => ['superhero', User::DEFAULT_THEME],
            'array of themes' => [[User::THEME_LUX], User::DEFAULT_THEME],
        ];
    }

    #[Test]
    public function errorPage_givenThemeCookie_linksOnlyThatThemesStylesheet(): void
    {
        // Act
        $html = $this->getWithThemeCookie('/this-page-does-not-exist', User::THEME_LUX, 404);

        // Assert
        $this->assertSame([User::THEME_LUX], $this->linkedThemes($html));
    }

    #[Test]
    public function appLayout_givenAnyTheme_linksTheThemeBeforeTheSharedStylesheets(): void
    {
        // Act
        $html = $this->getWithThemeCookie(route('misc.credits'), User::THEME_LUX, 200);

        // Assert: the shared rules override Bootstrap at equal specificity, so they have to come later
        preg_match_all('#<link[^>]*href="[^"]*/css/([a-z-]+?)-(?:lux-)?[^"/]*\.css#', $html, $matches);
        $this->assertSame(['bootstrap', 'app'], array_slice($matches[1], 0, 2));
    }

    /**
     * @param string|array<int, string>|null $cookie
     */
    private function getWithThemeCookie(string $url, string|array|null $cookie, int $expectedStatus): string
    {
        $this->actingAsGuest();
        $originalCookies = $_COOKIE;

        try {
            unset($_COOKIE['theme']);
            if ($cookie !== null) {
                $_COOKIE['theme'] = $cookie;
            }

            return (string)$this->get($url)->assertStatus($expectedStatus)->getContent();
        } finally {
            $_COOKIE = $originalCookies;
        }
    }

    /**
     * @return array<int, string>
     */
    private function linkedThemes(string $html): array
    {
        preg_match_all('#<link[^>]*/css/bootstrap-([a-z]+)-[^>]*rel="stylesheet"#', $html, $matches);

        return $matches[1];
    }
}
