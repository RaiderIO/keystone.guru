<?php

namespace App\SeederHelpers\RelationImport\Parsers\Relation;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Polygon;
use App\Models\Polyline;

/**
 * Imports the drawings on a route that keep their points and colours in a polyline of their own.
 */
class DungeonRoutePolylineModelsRelationParser implements RelationParserInterface
{
    /**
     * @param string                                $relationName The JSON key of the relation on the route
     * @param class-string<Arrow|Brushline|Polygon> $modelClass   The model the rows are saved as
     */
    public function __construct(
        private readonly string $relationName,
        private readonly string $modelClass,
    ) {
    }

    public function canParseModel(string $modelClassName): bool
    {
        return $modelClassName === DungeonRoute::class;
    }

    /**
     * @param array<string, mixed> $value
     */
    public function canParseRelation(string $name, array $value): bool
    {
        return $name === $this->relationName;
    }

    /**
     * @param  array<string, mixed> $modelData
     * @param  array<string, mixed> $value
     * @return array<string, mixed>
     */
    public function parseRelation(string $modelClassName, array $modelData, string $name, array $value): array
    {
        foreach ($value as $drawingData) {
            // We now know the dungeon route ID, set it back to the drawing
            $drawingData['dungeon_route_id'] = $modelData['id'];
            // Set a default value
            $drawingData['polyline_id'] = -1;

            // Unset the relation data, otherwise the save function will complain that the column doesn't exist,
            // but keep a reference to it as we still need it later on
            $polyline = $drawingData['polyline'];
            unset($drawingData['polyline']);

            // Gotta save the drawing in order to get an ID
            $drawing = new ($this->modelClass)($drawingData);
            $drawing->save();

            $polyline['model_class'] = $drawing::class;
            $polyline['model_id']    = $drawing->id;

            // Insert polyline, while capturing the result and coupling to the drawing
            $drawing->polyline_id = Polyline::insertGetId($polyline);
            $drawing->save();
        }

        // Didn't really change anything so just return the value.
        return $modelData;
    }
}
