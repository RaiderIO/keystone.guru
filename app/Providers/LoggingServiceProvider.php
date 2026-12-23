<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Override;

class LoggingServiceProvider extends ServiceProvider
{
    /**
     * Logging directories occur at varying depths below app/, e.g. app/Jobs/Logging, app/Service/Patreon/Logging
     * and app/Service/CombatLog/Builders/Logging.
     */
    private const array LOGGING_DIRECTORY_DEPTHS = ['*', '*/*', '*/*/*', '*/*/*/*'];

    /**
     * Keyed by app path. Holds class names derived from the files on disk only, so every request a process serves
     * sees the same list.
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

    /** @return array<int, class-string> */
    public static function getLoggingInterfaces(): array
    {
        $appPath = app_path();

        return self::$loggingInterfacesByAppPath[$appPath] ??= self::discoverLoggingInterfaces($appPath);
    }

    /** @return array<int, class-string> */
    private static function discoverLoggingInterfaces(string $appPath): array
    {
        $result = [];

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
}
