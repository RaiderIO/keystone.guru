<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\Polyline;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use Illuminate\Support\Collection;
use Tests\Feature\Traits\GeneratesDungeonRoutes;

abstract class MDTImportStringServiceTestBase extends MDTExportStringServiceTestBase
{
    use GeneratesDungeonRoutes;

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
