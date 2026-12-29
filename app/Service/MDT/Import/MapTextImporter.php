<?php

namespace App\Service\MDT\Import;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\MapTextAlign;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\FacadeFloorHint;
use App\Service\MDT\Import\Traits\NormalizesMdtColor;
use App\Service\MDT\Models\ImportStringObjects;
use Illuminate\Support\Collection;

/**
 * Reads the texts on the map out of the objects of an MDT string. Any field can be missing or of another type: like
 * MDT itself, a text without a usable style falls back to the default style.
 */
class MapTextImporter
{
    use NormalizesMdtColor;

    private const string DEFAULT_COLOR = '#ffffff';

    private const int DEFAULT_FONT_SIZE = 12;

    /** @var int Text objects of one string that are looked at, the ones MDT does not show included */
    private const int MAX_OBJECTS_READ = 500;

    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
        private readonly FacadeFloorHint             $facadeFloorHint,
    ) {
    }

    public function isMapText(mixed $mdtObject): bool
    {
        return is_array($mdtObject) && ($mdtObject['tx'] ?? false) !== false;
    }

    /**
     * @param Collection<int, mixed> $mdtMapTexts
     * @param Collection<int, Floor> $floors      The floors MDT's sublevels can refer to
     */
    public function parseMapTexts(ImportStringObjects $importStringObjects, Collection $mdtMapTexts, Collection $floors): void
    {
        $limit          = config('keystoneguru.dungeon_route_limits.map_texts');
        $leftOutCount   = 0;
        $shortenedCount = 0;
        $overLimitCount = max(0, $mdtMapTexts->count() - self::MAX_OBJECTS_READ);

        foreach ($mdtMapTexts->take(self::MAX_OBJECTS_READ) as $mdtMapText) {
            $details = $this->getDetails($mdtMapText);
            $text    = $this->parseText($details[5] ?? '');

            // MDT does not show these either
            if (($details[4] ?? false) === false || ($text !== null && !$this->hasVisibleText($text))) {
                continue;
            }

            if ($importStringObjects->getMapTexts()->count() >= $limit) {
                $overLimitCount++;

                continue;
            }

            $latLng = $text === null ? null : $this->parseLatLng($importStringObjects->getMappingVersion(), $mdtMapText, $details, $floors);
            if ($text === null || $latLng === null) {
                $leftOutCount++;

                continue;
            }

            if (mb_strlen($text) > MapText::TEXT_MAX_LENGTH) {
                $text = mb_substr($text, 0, MapText::TEXT_MAX_LENGTH);
                $shortenedCount++;
            }

            $importStringObjects->getMapTexts()->push(array_merge([
                'floor_id'   => $latLng->getFloor()?->id,
                'text'       => $text,
                'color'      => $this->parseColor($details[6] ?? null),
                'font_size'  => $this->parseFontSize($details[7] ?? null),
                'align'      => $this->parseAlign($details[8] ?? null)->value,
                'background' => ($details[9] ?? null) === true,
                'rotation'   => $this->parseRotation($details[10] ?? null),
            ], $latLng->toArray()));
        }

        $this->pushWarning($importStringObjects, 'map_texts_left_out', $leftOutCount);
        $this->pushWarning($importStringObjects, 'map_texts_shortened', $shortenedCount, ['max' => MapText::TEXT_MAX_LENGTH]);
        $this->pushWarning($importStringObjects, 'map_texts_over_limit', $overLimitCount, ['limit' => $limit]);
    }

    /**
     * MDT leaves the background and the rotation out of an unadorned text, so the details can have gaps: only their
     * own keys tell which field is which.
     *
     * @param  array<int|string, mixed> $mdtMapText
     * @return array<int|string, mixed> Keyed from 1, as in MDT
     */
    private function getDetails(array $mdtMapText): array
    {
        $details = $mdtMapText['d'] ?? null;
        if (!is_array($details) || $details === []) {
            return [];
        }

        return array_is_list($details) ? array_combine(range(1, count($details)), $details) : $details;
    }

    /** @return string|null Null when it is not a text at all */
    private function parseText(mixed $text): ?string
    {
        return is_string($text) || is_int($text) || is_float($text) ? mb_scrub((string)$text) : null;
    }

    private function hasVisibleText(string $text): bool
    {
        return trim((string)preg_replace('/\|c[0-9a-fA-F]{8}|\|r/', '', $text)) !== '';
    }

    /**
     * @param array<int|string, mixed> $mdtMapText
     * @param array<int|string, mixed> $details
     * @param Collection<int, Floor>   $floors
     */
    private function parseLatLng(MappingVersion $mappingVersion, array $mdtMapText, array $details, Collection $floors): ?LatLng
    {
        $x        = $this->parseNumber($details[1] ?? null);
        $y        = $this->parseNumber($details[2] ?? null);
        $subLevel = $this->parseNumber($details[3] ?? null);
        $floor    = $floors->first(static fn(Floor $floor): bool => (float)($floor->mdt_sub_level ?? $floor->index) === $subLevel);

        if ($x === null || $y === null || $floor === null) {
            return null;
        }

        // Before the conversion, which only copes with numbers that fit in an integer
        $maxMdtCoordinate = Conversion::convertLatLngToMDTCoordinate(new LatLng(MapText::MAX_COORDINATE, MapText::MAX_COORDINATE))['x'];
        if (max(abs($x), abs($y)) > $maxMdtCoordinate) {
            return null;
        }

        $latLng = Conversion::convertMDTCoordinateToLatLng(['x' => $x, 'y' => $y], $floor);

        // A text next to the rooms stays on the facade, as it does when it is placed there in the route editor
        return $floor->facade ?
            $this->coordinatesService->convertFacadeMapLocationToMapLocation(
                $mappingVersion,
                $latLng,
                $this->facadeFloorHint->import($mappingVersion, $floor, $mdtMapText, $x, $y),
            ) :
            $latLng;
    }

    private function parseColor(mixed $color): string
    {
        $color = $this->normalizeMdtColor($color, null);

        return $color !== null && strlen($color) === strlen(self::DEFAULT_COLOR) ? $color : self::DEFAULT_COLOR;
    }

    /** @return int The size in MapText::FONT_SIZES nearest to it */
    private function parseFontSize(mixed $fontSize): int
    {
        $fontSize = min(max(MapText::FONT_SIZES), max(min(MapText::FONT_SIZES), $this->parseNumber($fontSize) ?? self::DEFAULT_FONT_SIZE));

        return (int)collect(MapText::FONT_SIZES)->sortBy(static fn(int $candidate): float => abs($candidate - $fontSize))->first();
    }

    private function parseAlign(mixed $align): MapTextAlign
    {
        return match ($align) {
            'CENTER' => MapTextAlign::Center,
            'RIGHT'  => MapTextAlign::Right,
            default  => MapTextAlign::Left,
        };
    }

    /** @return int|null Null when upright, which MDT also takes anything over a full turn for */
    private function parseRotation(mixed $rotation): ?int
    {
        $rotation = $this->parseNumber($rotation) ?? 0.0;
        if (abs($rotation) > 360) {
            return null;
        }

        return new MapText(['rotation' => (int)round($rotation)])->rotation;
    }

    private function parseNumber(mixed $value): ?float
    {
        return is_numeric($value) && is_finite((float)$value) ? (float)$value : null;
    }

    /** @param array<string, int> $replace */
    private function pushWarning(ImportStringObjects $importStringObjects, string $key, int $count, array $replace = []): void
    {
        if ($count === 0) {
            return;
        }

        $importStringObjects->getWarnings()->push(new ImportWarning(
            __('services.mdt.io.import_string.category.map_texts'),
            trans_choice(sprintf('services.mdt.io.import_string.%s', $key), $count, $replace),
        ));
    }
}
