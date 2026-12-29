<?php

namespace App\SeederHelpers\RelationImport\Mapping;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\MapText;
use App\Models\Polygon;
use App\SeederHelpers\RelationImport\Parsers\Relation\DungeonRouteEnemyRaidMarkersRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\DungeonRouteKillZoneRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\DungeonRouteMapIconsRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\DungeonRoutePathsRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\DungeonRoutePolylineModelsRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\NestedModelRelationParser;
use App\SeederHelpers\RelationImport\Parsers\Relation\PivotRelationParser;

class DungeonRouteRelationMapping extends RelationMapping
{
    /**
     * {@inheritDoc}
     */
    public function __construct()
    {
        parent::__construct('dungeonroutes.json', DungeonRoute::class);

        $this->setPreSaveRelationParsers(collect([
            new NestedModelRelationParser(),
        ]));

        $this->setPostSaveRelationParsers(collect([
            new PivotRelationParser(DungeonRoute::class, 'player_specializations', DungeonRoutePlayerSpecialization::class, 'dungeon_route_id'),
            new PivotRelationParser(DungeonRoute::class, 'player_races', DungeonRoutePlayerRace::class, 'dungeon_route_id'),
            new PivotRelationParser(DungeonRoute::class, 'player_classes', DungeonRoutePlayerClass::class, 'dungeon_route_id'),

            new PivotRelationParser(DungeonRoute::class, 'route_attributes_raw', DungeonRouteAttribute::class, 'dungeon_route_id'),

            new PivotRelationParser(DungeonRoute::class, 'affix_groups', DungeonRouteAffixGroup::class, 'dungeon_route_id'),

            new DungeonRoutePolylineModelsRelationParser('brush_lines', Brushline::class),
            new DungeonRoutePolylineModelsRelationParser('arrows', Arrow::class),
            new DungeonRoutePolylineModelsRelationParser('polygons', Polygon::class),
            new DungeonRoutePathsRelationParser(),

            new DungeonRouteKillZoneRelationParser(),

            new DungeonRouteEnemyRaidMarkersRelationParser(),

            new DungeonRouteMapIconsRelationParser(),

            new PivotRelationParser(DungeonRoute::class, 'map_texts', MapText::class, 'dungeon_route_id'),
        ]));
    }
}
