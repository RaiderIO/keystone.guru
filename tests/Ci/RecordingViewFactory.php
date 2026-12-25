<?php

namespace Tests\Ci;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\View;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\ViewFinderInterface;

/**
 * Every view goes through viewInstance() with its resolved file: pages, includes, layouts, components, mail
 * and error views alike.
 */
final class RecordingViewFactory extends Factory
{
    public function __construct(
        EngineResolver                        $engines,
        ViewFinderInterface                   $finder,
        Dispatcher                            $events,
        private readonly RenderedViewRecorder $recorder,
    ) {
        parent::__construct($engines, $finder, $events);
    }

    /**
     * @param string               $view
     * @param string               $path
     * @param array<string, mixed> $data
     */
    #[\Override]
    protected function viewInstance($view, $path, $data): View
    {
        $this->recorder->record($path);

        return parent::viewInstance($view, $path, $data);
    }
}
