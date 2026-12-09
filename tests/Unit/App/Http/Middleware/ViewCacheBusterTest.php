<?php

namespace Tests\Unit\App\Http\Middleware;

use App\Http\Middleware\ViewCacheBuster;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Middleware')]
#[Group('ViewCacheBuster')]
final class ViewCacheBusterTest extends PublicTestCase
{
    #[Test]
    public function handle_givenDebugEnabled_returnsNextResponseAndDeletesCompiledViews(): void
    {
        // Arrange
        config(['app.debug' => true]);
        [$storagePath, $viewsPath, $originalStoragePath] = $this->createFakeStorage();

        try {
            // Act
            $response = new ViewCacheBuster()->handle(Request::create('/'), static fn() => new Response('ok', 200));

            // Assert
            self::assertSame('ok', $response->getContent());
            self::assertFileDoesNotExist(sprintf('%s/compiled.php', $viewsPath));
        } finally {
            app()->instance('path.storage', $originalStoragePath);
            File::deleteDirectory($storagePath);
        }
    }

    #[Test]
    public function handle_givenDebugDisabled_returnsNextResponseAndKeepsCompiledViews(): void
    {
        // Arrange
        config(['app.debug' => false]);
        [$storagePath, $viewsPath, $originalStoragePath] = $this->createFakeStorage();

        try {
            // Act
            $response = new ViewCacheBuster()->handle(Request::create('/'), static fn() => new Response('ok', 200));

            // Assert
            self::assertSame('ok', $response->getContent());
            self::assertFileExists(sprintf('%s/compiled.php', $viewsPath));
        } finally {
            app()->instance('path.storage', $originalStoragePath);
            File::deleteDirectory($storagePath);
        }
    }

    /**
     * @return array{string, string, string}
     */
    private function createFakeStorage(): array
    {
        $originalStoragePath = app('path.storage');
        $storagePath         = sprintf('%s/view-cache-buster-%s', sys_get_temp_dir(), uniqid());
        $viewsPath           = sprintf('%s/views', $storagePath);
        mkdir(sprintf('%s/subdirectory', $viewsPath), 0777, true);
        file_put_contents(sprintf('%s/compiled.php', $viewsPath), '<?php');
        app()->instance('path.storage', $storagePath);

        return [$storagePath, $viewsPath, $originalStoragePath];
    }
}
