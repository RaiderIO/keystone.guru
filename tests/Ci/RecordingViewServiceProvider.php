<?php

namespace Tests\Ci;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\ViewFinderInterface;
use Illuminate\View\ViewServiceProvider;
use LogicException;

/**
 * Replaces the application's view factory with one that reports to $recorder.
 */
final class RecordingViewServiceProvider extends ViewServiceProvider
{
    private static ?RenderedViewRecorder $recorder = null;

    /**
     * Applies to every application booted from here on, until Laravel's own test tear down flushes the
     * merged providers: call it again after each test.
     */
    public static function recordTo(RenderedViewRecorder $recorder): void
    {
        self::$recorder = $recorder;
        RegisterProviders::merge([self::class]);
    }

    #[\Override]
    public function register(): void
    {
        if ($this->app->resolved('view')) {
            throw new LogicException('The view factory was resolved before the recording one could replace it');
        }

        $this->registerFactory();
    }

    /**
     * @param EngineResolver      $resolver
     * @param ViewFinderInterface $finder
     * @param Dispatcher          $events
     */
    #[\Override]
    protected function createFactory($resolver, $finder, $events): RecordingViewFactory
    {
        return new RecordingViewFactory(
            $resolver,
            $finder,
            $events,
            self::$recorder ?? throw new LogicException('No recorder was set with recordTo()'),
        );
    }
}
