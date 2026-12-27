<?php

namespace App\Service\MDT\Export;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapText;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\FacadeFloorHint;
use Illuminate\Support\Collection;

/**
 * Writes a text on the map as MDT's text object: a note with an extra flag, so that an MDT without texts still shows
 * it as a note.
 */
class MapTextExporter implements MDTObjectExporterInterface
{
    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
        private readonly FacadeFloorHint             $facadeFloorHint,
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
                5 => $this->escapePipes($mapText->text),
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
                ...$this->facadeFloorHint->export($mappingVersion, $mapText->floor, [$latLng]),
            ];
        }

        return $objects;
    }

    /**
     * The game reads a single pipe as the start of an escape code and hides it along with the character behind it, while
     * the site shows every pipe that is not part of a colour run. Those go out escaped, so that MDT shows them as well.
     * Has to agree with maptextmarkup.ts on which ones they are: both are tested with tests/Fixtures/map_text_pipes.json.
     */
    private function escapePipes(string $text): string
    {
        $isInColorRun = false;

        return (string)preg_replace_callback('/\|\||\|c[0-9a-fA-F]{8}|\|r|\|/', static function (array $match) use (&$isInColorRun): string {
            $isMarkup = match ($match[0]) {
                '|'     => false,
                '|r'    => $isInColorRun,
                default => true,
            };

            $isInColorRun = match ($match[0]) {
                '|', '||' => $isInColorRun,
                '|r'      => false,
                default   => true,
            };

            return $isMarkup ? $match[0] : sprintf('|%s', $match[0]);
        }, $text);
    }
}
