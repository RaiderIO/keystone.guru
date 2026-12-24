<?php

namespace App\Service\MDT\Export;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapText;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Support\Collection;

/**
 * Writes a text on the map as MDT's text object: a note with an extra flag, so that an MDT without texts still shows
 * it as a note.
 */
class MapTextExporter implements MDTObjectExporterInterface
{
    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
    ) {
    }

    /**
     * @param  Collection<int, ImportWarning> $warnings
     * @return array<int, mixed>
     */
    public function export(DungeonRoute $dungeonRoute, Collection $warnings): array
    {
        $objects        = [];
        $mappingVersion = $dungeonRoute->getMappingVersionOrFail();

        foreach ($dungeonRoute->mapTexts()->with(['floor'])->get() as $mapText) {
            /** @var MapText $mapText */
            $latLng = $mapText->getLatLng();
            if ($mappingVersion->facade_enabled) {
                $latLng = $this->coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $latLng);
            }

            $mdtCoordinate = Conversion::convertLatLngToMDTCoordinate($latLng);

            $details = [
                1 => $mdtCoordinate['x'],
                2 => $mdtCoordinate['y'],
                3 => $latLng->getFloor()->mdt_sub_level ?? $latLng->getFloor()?->index,
                4 => true,
                5 => $mapText->text,
                6 => ltrim($mapText->color, '#'),
                7 => $mapText->font_size,
                8 => strtoupper($mapText->align->value),
            ];

            // Left out rather than false or 0, as MDT does
            if ($mapText->background) {
                $details[9] = true;
            }

            if ($mapText->rotation !== null) {
                $details[10] = $mapText->rotation;
            }

            $objects[] = [
                'n'  => true,
                'tx' => true,
                'd'  => $details,
            ];
        }

        return $objects;
    }
}
