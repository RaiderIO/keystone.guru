<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Override;
use Throwable;

class LoggingServiceProvider extends ServiceProvider
{
    /**
     * Logging directories occur at varying depths below app/, e.g. app/Jobs/Logging, app/Service/Patreon/Logging
     * and app/Service/CombatLog/Builders/Logging.
     */
    private const array LOGGING_DIRECTORY_DEPTHS = ['*', '*/*', '*/*/*', '*/*/*/*'];

    /**
     * Keyed by app path. Holds class names derived from the files on disk or from the manifest only, so every request
     * a process serves sees the same list.
     *
     * @var array<string, array<int, class-string>>
     */
    private static array $loggingInterfacesByAppPath = [];

    #[Override]
    public function register(): void
    {
        parent::register();

        // Every {Name}LoggingInterface is bound to its {Name}Logging implementation by convention - a new Logging
        // class needs no registration here as long as it follows the naming convention (see the structured-logging skill)
        foreach (self::getLoggingInterfaces() as $loggingInterface) {
            $this->app->bind($loggingInterface, str_replace('LoggingInterface', 'Logging', $loggingInterface));
        }
    }

    public function boot(): void
    {
        $this->optimizes(optimize: 'logging:cache', clear: 'logging:clear', key: 'logging');
    }

    /**
     * A web process with a cached configuration reads the manifest that logging:cache wrote when there is one. Without
     * a cached configuration this is a development checkout, where a leftover manifest misses the interfaces added since.
     * A console process always reads the disk: with an interface missing from the manifest artisan cannot boot, so nor
     * could logging:cache and logging:clear.
     *
     * @return array<int, class-string>
     */
    public static function getLoggingInterfaces(): array
    {
        return self::$loggingInterfacesByAppPath[app_path()] ??= (self::usesManifest() ? self::readManifest() : null)
            ?? self::discoverLoggingInterfaces();
    }

    /**
     * Always reads the disk, never the manifest.
     *
     * @return array<int, class-string>
     */
    public static function discoverLoggingInterfaces(): array
    {
        $appPath = app_path();
        $result  = [];

        foreach (self::LOGGING_DIRECTORY_DEPTHS as $depth) {
            foreach (glob(sprintf('%s/%s/Logging/*LoggingInterface.php', $appPath, $depth)) ?: [] as $filePath) {
                /** @var class-string $className */
                $className = sprintf(
                    'App\\%s',
                    str_replace('/', '\\', substr($filePath, strlen($appPath) + 1, -strlen('.php'))),
                );

                $result[] = $className;
            }
        }

        return $result;
    }

    public static function getManifestPath(): string
    {
        return app()->bootstrapPath('cache/logging.php');
    }

    private static function usesManifest(): bool
    {
        return !app()->runningInConsole() && app()->configurationIsCached();
    }

    /** @return array<int, class-string>|null Null when there is no usable manifest */
    private static function readManifest(): ?array
    {
        $manifestPath = self::getManifestPath();

        if (!is_readable($manifestPath)) {
            return null;
        }

        try {
            $loggingInterfaces = require $manifestPath;
        } catch (Throwable) {
            // Throwing here would fail every request, the globs only make it slower
            return null;
        }

        return is_array($loggingInterfaces) && $loggingInterfaces !== [] ? $loggingInterfaces : null;
    }
}
