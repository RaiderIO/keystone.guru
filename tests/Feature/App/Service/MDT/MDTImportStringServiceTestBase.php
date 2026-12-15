<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Polyline;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use ArrayObject;
use Illuminate\Support\Collection;
use Tests\Feature\Traits\GeneratesDungeonRoutes;

abstract class MDTImportStringServiceTestBase extends MDTExportStringServiceTestBase
{
    use GeneratesDungeonRoutes;

    /**
     * Binds a logging stub that records the decode events with their arguments and ignores every other log event.
     * It must be bound before the service is resolved, since the service receives it through its constructor.
     *
     * @return ArrayObject<string, list<array<int, mixed>>> Arguments per call, by decode event name
     */
    protected function bindDecodeEventRecorder(): ArrayObject
    {
        /** @var ArrayObject<string, list<array<int, mixed>>> $decodeEvents */
        $decodeEvents = new ArrayObject();
        $log          = $this->createStub(MDTImportStringServiceLoggingInterface::class);
        foreach (['decodeFailed', 'decodePasteDefectFailed', 'decodeUnexpectedExceptionFailed', 'decodeInvalidStringFailed'] as $decodeEvent) {
            $log->method($decodeEvent)->willReturnCallback(static function (mixed ...$arguments) use ($decodeEvents, $decodeEvent): void {
                $decodeEvents[$decodeEvent] = [...($decodeEvents[$decodeEvent] ?? []), array_values($arguments)];
            });
        }

        $this->app->instance(MDTImportStringServiceLoggingInterface::class, $log);

        return $decodeEvents;
    }

    /**
     * @param ArrayObject<string, list<array<int, mixed>>> $decodeEvents
     * @param array<int, mixed>                            $expectedArguments Expected values by argument position
     */
    protected function assertDecodeEventLogged(ArrayObject $decodeEvents, string $decodeEvent, array $expectedArguments = []): void
    {
        $this->assertArrayHasKey($decodeEvent, $decodeEvents);
        foreach ($expectedArguments as $position => $expectedArgument) {
            $this->assertSame($expectedArgument, $decodeEvents[$decodeEvent][0][$position] ?? null);
        }
    }

    /**
     * @param Collection<int, ImportWarning>|null $warnings
     */
    protected function exportDungeonRouteToString(DungeonRoute $dungeonRoute, ?Collection $warnings = null): string
    {
        /** @var Collection<int, ImportWarning> $warningsCollection */
        $warningsCollection = $warnings ?? new Collection();

        return app()->make(MDTExportStringServiceInterface::class)
            ->setDungeonRoute($dungeonRoute)
            ->getEncodedString($warningsCollection);
    }

    protected function importStringToDungeonRoute(string $encodedString, bool $assignNotesToPulls = false): DungeonRoute
    {
        return app()->make(MDTImportStringServiceInterface::class)
            ->setEncodedString($encodedString)
            ->getDungeonRoute(
                warnings: new Collection(),
                errors: new Collection(),
                sandbox: true,
                save: false,
                assignNotesToPulls: $assignNotesToPulls,
                region: GameServerRegion::getDefaultRegion(),
            );
    }

    protected function createBrushlineForRoute(DungeonRoute $dungeonRoute): Brushline
    {
        $floor = $dungeonRoute->dungeon->floors()->firstOrFail();

        $brushline = Brushline::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'polyline_id'      => -1,
        ]);

        $polyline = Polyline::create([
            'model_id'      => $brushline->id,
            'model_class'   => Brushline::class,
            'color'         => '#FF0000',
            'weight'        => 2,
            'vertices_json' => json_encode([
                ['lat' => -100.0, 'lng' => 200.0],
                ['lat' => -150.0, 'lng' => 250.0],
            ]),
        ]);

        $brushline->update(['polyline_id' => $polyline->id]);

        return $brushline;
    }

    protected function createArrowForRoute(DungeonRoute $dungeonRoute): Arrow
    {
        $floor = $dungeonRoute->dungeon->floors()->firstOrFail();

        $arrow = Arrow::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'polyline_id'      => -1,
        ]);

        $polyline = Polyline::create([
            'model_id'      => $arrow->id,
            'model_class'   => Arrow::class,
            'color'         => '#FF0032',
            'weight'        => 2,
            'vertices_json' => json_encode([
                ['lat' => -100.0, 'lng' => 200.0],
                ['lat' => -150.0, 'lng' => 250.0],
            ]),
        ]);

        $arrow->update(['polyline_id' => $polyline->id]);

        return $arrow;
    }
}
