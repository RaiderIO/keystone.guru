<?php
/**
 * Created by PhpStorm.
 * User: wouterk
 * Date: 18-2-2019
 * Time: 17:51
 */

namespace App\Http\Controllers\Traits;

use App\Logic\Structs\LatLng;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\HasPolylineInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Polyline;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

trait SavesPolylines
{
    use ChangesDungeonRoute;

    /** The decimals Leaflet's toGeoJSON() sends a vertex with. */
    private const int VERTEX_PRECISION = 6;

    /**
     * @param  Floor|null                                                                        $facadeFloor      The facade floor the vertices were drawn on, if any
     * @param  array{color: string, color_animated: string, weight?: int, vertices_json: string} $data
     * @param  bool                                                                              $requireRealFloor Whether facade vertices must resolve to exactly one real floor
     * @param  Floor|null                                                                        $storedFloor      The real floor the owner is stored on, used when no vertex lies in a floor union area
     * @throws Exception
     * @throws ValidationException
     */
    private function savePolylineToModel(
        CoordinatesServiceInterface $coordinatesService,
        ?DungeonRoute               $dungeonRoute,
        ?MappingVersion             $mappingVersion,
        ?Floor                      $facadeFloor,
        Polyline                    $polyline,
        HasPolylineInterface&Model  $ownerModel,
        array                       $data,
        bool                        $requireRealFloor = false,
        ?Floor                      $storedFloor = null,
    ): Polyline {
        $beforePolyline = clone $polyline;
        $changedFloor   = null;

        // Vertices drawn on the facade floor must be converted back onto the floors they belong to
        if ($facadeFloor !== null && $mappingVersion !== null) {
            $vertices     = json_decode($data['vertices_json'], true);
            $realVertices = [];

            if ($requireRealFloor) {
                $changedFloor = $this->getRealFloorForFacadeVertices($coordinatesService, $mappingVersion, $facadeFloor, $vertices, $storedFloor);
            }

            foreach ($vertices as $vertex) {
                $latLng = $coordinatesService->convertFacadeMapLocationToMapLocation(
                    $mappingVersion,
                    new LatLng($vertex['lat'], $vertex['lng'], $facadeFloor),
                    $changedFloor,
                );

                $realVertices[] = [
                    'lat' => $latLng->getLat(self::VERTEX_PRECISION),
                    'lng' => $latLng->getLng(self::VERTEX_PRECISION),
                ];
                // Assume the floor of the first vertex in the list
                if ($changedFloor === null) {
                    $changedFloor = $latLng->getFloor();
                }
            }

            $data['vertices_json'] = json_encode($realVertices, JSON_THROW_ON_ERROR);

            // The submitted vertices were validated against this limit, but their real-floor equivalents can be longer
            if (strlen($data['vertices_json']) > Polyline::VERTICES_JSON_MAX_LENGTH) {
                // @phpstan-ignore controllerValidation.exception (only the facade conversion inside the save transaction finds this; a Form Request would have to repeat it)
                throw ValidationException::withMessages([
                    'polyline.vertices_json' => __('validation.max.string', [
                        'attribute' => 'polyline.vertices_json',
                        'max'       => Polyline::VERTICES_JSON_MAX_LENGTH,
                    ]),
                ]);
            }
        }

        $polyline = Polyline::updateOrCreate([
            'id' => $polyline->id,
        ], [
            'model_id'       => $ownerModel->getKey(),
            'model_class'    => $ownerModel::class,
            'color'          => $data['color'],
            'color_animated' => Auth::user()?->hasPatreonBenefit(PatreonBenefit::ANIMATED_POLYLINES) ?
                    $data['color_animated'] : null,
            'weight'        => (int)($data['weight'] ?? 3),
            'vertices_json' => $data['vertices_json'],
        ]);

        if ($dungeonRoute !== null) {
            $this->dungeonRouteChanged($dungeonRoute, $beforePolyline->exists ? $beforePolyline : null, $polyline);
        }

        // Couple the model to the newly created/updated polyline
        $ownerModel->update([
            'polyline_id' => $polyline->id,
            'floor_id'    => $changedFloor === null ? $ownerModel->getAttribute('floor_id') : $changedFloor->id,
        ]);
        $ownerModel->setRelation('polyline', $polyline);

        if ($changedFloor !== null) {
            $ownerModel->setRelation('floor', $changedFloor);
        }

        return $polyline;
    }

    /**
     * Vertices outside every floor union area follow the floor of the vertices that are inside one.
     *
     * @param  array<int, array{lat: float|int|string, lng: float|int|string}> $vertices
     * @throws ValidationException                                             When the vertices lie in the areas of several floors, or of none and there is no stored floor
     */
    private function getRealFloorForFacadeVertices(
        CoordinatesServiceInterface $coordinatesService,
        MappingVersion              $mappingVersion,
        Floor                       $facadeFloor,
        array                       $vertices,
        ?Floor                      $storedFloor,
    ): Floor {
        /** @var array<int, Floor> $realFloors */
        $realFloors = [];
        foreach ($vertices as $vertex) {
            $floor = $coordinatesService->convertFacadeMapLocationToMapLocation(
                $mappingVersion,
                new LatLng((float)$vertex['lat'], (float)$vertex['lng'], $facadeFloor),
            )->getFloor();

            if ($floor !== null && !$floor->facade) {
                $realFloors[$floor->id] = $floor;
            }
        }

        if (count($realFloors) > 1) {
            // @phpstan-ignore controllerValidation.exception (only the facade conversion inside the save transaction finds this; a Form Request would have to repeat it)
            throw ValidationException::withMessages([
                'polyline.vertices_json' => __('validation.custom.facade_location.straddles_floor_union_areas'),
            ]);
        }

        if ($storedFloor !== null && $mappingVersion->getFloorUnionsForFloor($storedFloor)->isEmpty()) {
            $storedFloor = null;
        }

        $realFloor = array_values($realFloors)[0] ?? $storedFloor;
        if ($realFloor === null) {
            // @phpstan-ignore controllerValidation.exception (only the facade conversion inside the save transaction finds this; a Form Request would have to repeat it)
            throw ValidationException::withMessages([
                'polyline.vertices_json' => __('validation.custom.facade_location.outside_floor_union_areas'),
            ]);
        }

        return $realFloor;
    }
}
