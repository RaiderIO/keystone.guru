<?php

namespace Tests\Tier;

use App\Providers\HorizonServiceProvider;
use App\Providers\OctaneServiceProvider;
use App\Providers\TelescopeServiceProvider;
use Carbon\Carbon;
use Faker\Factory as FakerFactory;
use Faker\Generator as FakerGenerator;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The application of a light test: providers are registered and never booted, so there are no routes, view composers
 * or package services, and what only the booted application has is refused with a message instead of being absent.
 *
 * One prototype is built per process and every test gets a clone of it. A container keeps its state in arrays, which
 * a clone copies, so nothing a test binds or resolves reaches the prototype or the next test.
 */
final class LightApplication extends Application
{
    private const array FRAMEWORK_PROVIDERS = [
        BusServiceProvider::class,
        CacheServiceProvider::class,
        EncryptionServiceProvider::class,
        FilesystemServiceProvider::class,
        HashServiceProvider::class,
        MailServiceProvider::class,
        NotificationServiceProvider::class,
        PipelineServiceProvider::class,
        QueueServiceProvider::class,
        TranslationServiceProvider::class,
        ValidationServiceProvider::class,
        ViewServiceProvider::class,
    ];

    /**
     * Set up a package or a server the light runtime does not have; Octane's also binds in-memory stores as objects,
     * which every clone would share. A provider added to bootstrap/providers.php is registered unless it is listed.
     */
    private const array EXCLUDED_APP_PROVIDERS = [
        HorizonServiceProvider::class,
        OctaneServiceProvider::class,
        TelescopeServiceProvider::class,
    ];

    /** Container abstract => what the message calls it. A double bound by the test is used instead of refusing. */
    private const array REFUSED = [
        HttpKernel::class       => 'an HTTP request',
        ConsoleKernel::class    => 'an Artisan command',
        BroadcastFactory::class => 'broadcasting',
        'auth'                  => 'authentication',
        'auth.driver'           => 'authentication',
        'cookie'                => 'cookies',
        'db.schema'             => 'the database (schema builder)',
        'redis'                 => 'Redis',
        'redis.connection'      => 'Redis',
        'request'               => 'the current request',
        'router'                => 'the router',
        'session'               => 'the session',
        'session.store'         => 'the session',
    ];

    private static ?self $prototype = null;

    /** @var array<string, mixed> */
    private static array $prototypeConfig = [];

    public static function forTest(): self
    {
        $prototype = self::$prototype ??= self::createPrototype();

        $app = clone $prototype;
        $app->instance('app', $app);
        $app->instance(Container::class, $app);
        $app->instance('config', new Repository(self::$prototypeConfig));

        // Bindings that read $this->app of their provider have to see the test's container, not the prototype
        $providerApp = new ReflectionProperty(ServiceProvider::class, 'app');
        foreach ($app->serviceProviders as $provider) {
            $providerApp->setValue($provider, $app);
        }

        $app->pointProcessStateHere();

        return $app;
    }

    /**
     * @param string       $abstract
     * @param array<mixed> $parameters
     * @param bool         $raiseEvents
     */
    #[\Override]
    protected function resolve($abstract, $parameters = [], $raiseEvents = true): mixed
    {
        $abstract = $this->getAlias($abstract);

        if (isset(self::REFUSED[$abstract]) && !$this->bound($abstract)) {
            throw NeedsFullApplicationException::refuse(self::REFUSED[$abstract]);
        }

        try {
            return parent::resolve($abstract, $parameters, $raiseEvents);
        } catch (BindingResolutionException $e) {
            if (str_contains($e->getMessage(), NeedsFullApplicationException::ADVICE)) {
                throw $e;
            }

            $failure = new BindingResolutionException(
                sprintf('%s This test runs on the light runtime, which boots no provider. %s', $e->getMessage(), NeedsFullApplicationException::ADVICE),
                $e->getCode(),
                $e,
            );
            NeedsFullApplicationException::record($failure);

            throw $failure;
        }
    }

    private static function createPrototype(): self
    {
        $app = new self(self::inferBasePath());
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);

        new LoadEnvironmentVariables()->bootstrap($app);
        new LoadConfiguration()->bootstrap($app);

        self::$prototypeConfig = self::isolateParallelProcess($app->make('config')->all());
        AliasLoader::getInstance(self::$prototypeConfig['app']['aliases'] ?? [])->register();

        /** @var array<int, class-string<ServiceProvider>> $appProviders */
        $appProviders = require $app->getBootstrapProvidersPath();
        foreach ([...self::FRAMEWORK_PROVIDERS, ...array_diff($appProviders, self::EXCLUDED_APP_PROVIDERS)] as $provider) {
            $app->register($provider);
        }

        // Bound by the constructor of every application
        unset($app['router']);

        $app->singleton('db', static fn(Application $app): DatabaseManager => new DatabaseManager($app, new LightConnectionFactory($app)));
        $app->singleton(HttpFactory::class, static fn(Application $app): LightHttpFactory => new LightHttpFactory($app->make(Dispatcher::class)));
        $app->singleton(FakerGenerator::class, static fn(Application $app): FakerGenerator => FakerFactory::create(
            $app->make('config')->get('app.faker_locale', 'en_US'),
        ));

        return $app;
    }

    /**
     * The one path of UsesParallelTestToken a light test can reach: two workers flushing one file cache.
     *
     * @param  array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function isolateParallelProcess(array $config): array
    {
        $path = TestCase::resolveParallelPath($config['cache']['stores']['tmp_file']['path'], TestCase::parallelTestToken());

        $config['cache']['stores']['tmp_file']['path']      = $path;
        $config['cache']['stores']['tmp_file']['lock_path'] = $path;

        return $config;
    }

    /**
     * Everything process-wide that points at an application or that booting one sets. A full test needs no
     * counterpart: booting its application sets all of it again.
     */
    private function pointProcessStateHere(): void
    {
        self::setInstance($this);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this);
        new HandleExceptions()->bootstrap($this);

        Model::clearBootedModels();
        Model::setConnectionResolver($this->make('db'));
        Model::preventLazyLoading();
        Model::handleLazyLoadingViolationUsing(null);

        date_default_timezone_set(self::$prototypeConfig['app']['timezone']);
        Carbon::setLocale(self::$prototypeConfig['app']['locale']);
    }
}
