<?php

namespace Tests\Feature\Environment;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Blizzard compares the callback URL character by character with the registered one, and `APP_URL` ends with a slash in
 * some environments.
 */
#[Group('Environment')]
#[Group('BattleNet')]
final class BattleNetLinkRedirectConfigTest extends TestCase
{
    #[Test]
    #[DataProvider('appUrlProvider')]
    public function linkRedirect_givenAppUrl_returnsTheUrlWithoutADoubleSlash(string $appUrl): void
    {
        // Arrange
        $originalEnv    = $_ENV['APP_URL'] ?? null;
        $originalServer = $_SERVER['APP_URL'] ?? null;

        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $appUrl;

        // Act
        try {
            $services = require config_path('services.php');
        } finally {
            if ($originalEnv === null) {
                unset($_ENV['APP_URL']);
            } else {
                $_ENV['APP_URL'] = $originalEnv;
            }

            if ($originalServer === null) {
                unset($_SERVER['APP_URL']);
            } else {
                $_SERVER['APP_URL'] = $originalServer;
            }
        }

        // Assert
        $this->assertSame('https://example.com/profile/battlenet/callback', $services['battlenet']['link_redirect']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function appUrlProvider(): array
    {
        return [
            'without a slash at the end' => ['https://example.com'],
            'with a slash at the end'    => ['https://example.com/'],
        ];
    }
}
