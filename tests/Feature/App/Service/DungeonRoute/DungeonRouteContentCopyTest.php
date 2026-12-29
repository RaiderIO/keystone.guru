<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Jobs\RefreshEnemyForces;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteAttribute;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\Enemy;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\KillZone\KillZoneSpell;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\PublishedState;
use App\Models\RaidMarker;
use App\Models\RouteAttribute;
use App\Models\Season;
use App\Models\Spell\Spell;
use App\Models\Team;
use App\Models\User;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteServiceInterface;
use App\Service\DungeonRoute\DungeonRouteUpgradeDraftService;
use App\Service\DungeonRoute\Logging\DungeonRouteUpgradeDraftServiceLoggingInterface;
use App\Service\Mapping\MappingServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * A copy of a route, a draft of it and the route a draft was applied to hold everything the route itself holds. The
 * content is read from the database by table and column, and the two schema tests fail on one that is in no list below.
 */
#[Group('DungeonRoute')]
#[Group('full')]
final class DungeonRouteContentCopyTest extends DungeonRouteSaveServiceTestCase
{
    /** The columns of a route that say what the route is; a copy of the route gets them. */
    private const array CONTENT_COLUMNS = [
        'dungeon_id',
        'mapping_version_id',
        'season_id',
        'faction_id',
        'dungeon_start_id',
        'title',
        'description',
        'level_min',
        'level_max',
        'dungeon_difficulty',
        'seasonal_index',
        'enemy_forces',
        'teeming',
        'demo',
        'pull_gradient',
        'pull_gradient_apply_always',
    ];

    /** Identity, origin, owner, audience, thumbnails and dates belong to one route and not to its content. */
    private const array OTHER_COLUMNS = [
        'id',
        'public_key',
        'vanity_key',
        'clone_of',
        'upgrade_of_dungeon_route_id',
        'draft_source',
        'ai_client_name',
        'ai_provider',
        'ai_model',
        'ai_managed',
        'author_id',
        'team_id',
        'published_state_id',
        // A legacy column; dungeon_difficulty is the one in use
        'difficulty',
        'views',
        'views_embed',
        'popularity',
        'rating',
        'rating_count',
        'thumbnail_refresh_queued_at',
        'thumbnail_updated_at',
        'last_accessed_at',
        'last_hero_at',
        'created_at',
        'updated_at',
        'content_updated_at',
        'made_private_at',
        'published_at',
        'expires_at',
    ];

    /** The tables holding what is on the map of a route; a copy of the route and a route from a template get their own rows. */
    private const array MAP_TABLES = [
        'arrows',
        'brushlines',
        'dungeon_route_enemy_raid_markers',
        'kill_zones',
        'map_icons',
        'map_texts',
        'paths',
        'polygons',
    ];

    /** With the settings of a route that have their own table, which a route from a template gets from the form instead. */
    private const array CONTENT_TABLES = [
        ...self::MAP_TABLES,
        'dungeon_route_affix_groups',
        'dungeon_route_attributes',
        'dungeon_route_player_classes',
        'dungeon_route_player_races',
        'dungeon_route_player_specializations',
    ];

    /** What happened to one route, and what users did with it. */
    private const array OTHER_TABLES = [
        'dungeon_route_changes',
        'dungeon_route_collection_routes',
        'dungeon_route_favorites',
        'dungeon_route_ratings',
        'dungeon_route_scheduled_publishes',
        // The service that makes the copy handles the thumbnails
        'dungeon_route_thumbnail_jobs',
        'dungeon_route_thumbnails',
        'live_sessions',
        'mdt_imports',
        'simulation_craft_raid_events_options',
        'team_assigned_routes',
        'user_pinned_dungeon_routes',
    ];

    private const array KILL_ZONE_CONTENT_TABLES = [
        'kill_zone_enemies',
        'kill_zone_spells',
    ];

    private const array KILL_ZONE_OTHER_TABLES = [
        'live_session_overpulled_enemies',
    ];

    /** @var array<class-string<Model>, string> The tables whose rows can be linked to an awakened obelisk */
    private const array OBELISK_LINKED_TABLES = [
        MapIcon::class => 'map_icons',
        Path::class    => 'paths',
    ];

    private const string OBELISK_LINKS_TABLE = 'map_object_to_awakened_obelisk_links';

    /** @var array<int, Model> Torn down newest first */
    private array $cleanup = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $model) {
            $model->newQuery()->whereKey($model->getKey())->first()?->delete();
        }

        parent::tearDown();
    }

    #[Test]
    public function schema_givenTheColumnsOfARoute_returnsEachAsContentOrNot(): void
    {
        // Act
        $columns = DB::getSchemaBuilder()->getColumnListing('dungeon_routes');

        // Assert
        $this->assertEqualsCanonicalizing(
            [...self::CONTENT_COLUMNS, ...self::OTHER_COLUMNS],
            $columns,
            'Is a new column part of the content of a route? Then add it to CONTENT_COLUMNS, and copy it in cloneRoute() and the draft service.',
        );
    }

    #[Test]
    public function schema_givenTheTablesOfARoute_returnsEachAsContentOrNot(): void
    {
        // Act
        $routeTables    = $this->tablesWithColumn('dungeon_route_id');
        $killZoneTables = $this->tablesWithColumn('kill_zone_id');

        // Assert
        $this->assertEqualsCanonicalizing(
            [...self::CONTENT_TABLES, ...self::OTHER_TABLES],
            $routeTables,
            'Is a new table part of the content of a route? Then add it to MAP_TABLES or CONTENT_TABLES, and copy and delete its rows with those of the route.',
        );
        $this->assertEqualsCanonicalizing(
            [...self::KILL_ZONE_CONTENT_TABLES, ...self::KILL_ZONE_OTHER_TABLES],
            $killZoneTables,
            'Is a new table part of a pull? Then add it to KILL_ZONE_CONTENT_TABLES, and copy and delete its rows with those of the pull.',
        );
    }

    #[Test]
    public function cloneRoute_givenARouteWithAllContent_returnsACopyWithTheSameContent(): void
    {
        // Arrange
        $source  = $this->createRouteWithAllContent();
        $content = $this->contentOf($source);

        // Act
        $clone           = $this->buildService()->cloneRoute($source, User::findOrFail(1));
        $this->cleanup[] = $clone;

        // Assert
        $this->assertSame([
            ...$content,
            // A copy says so in its title, and the example routes of the site are picked by an admin
            'title' => __('models.dungeonroute.title_clone', ['routeTitle' => $content['title']]),
            'demo'  => 0,
        ], $this->contentOf($clone));
        $this->assertSame($content, $this->contentOf($source), 'The source must keep its own content');
    }

    #[Test]
    public function apply_givenADraftOfARouteWithAllContent_returnsTheRouteWithTheSameContent(): void
    {
        // Arrange
        $original  = $this->createRouteWithAllContent();
        $content   = $this->contentOf($original);
        $rowCounts = $this->contentRowCounts();
        $service   = new DungeonRouteUpgradeDraftService(
            app(DungeonRouteServiceInterface::class),
            $this->thumbnailServiceAllowingRefresh(),
            $this->createStubPublic(DungeonRouteUpgradeDraftServiceLoggingInterface::class),
            app(MDTImportStringServiceInterface::class),
            app(MappingServiceInterface::class),
            app(DungeonStartRepositoryInterface::class),
        );

        // Act
        $draft               = $service->findOrCreateDraft($original);
        $this->cleanup[]     = $draft;
        $draftContent        = $this->contentOf($draft);
        $originalWithDraft   = $this->contentOf($original);
        $applied             = $service->apply($draft, enforcePublishInvariant: false);
        $appliedContent      = $this->contentOf($applied);
        $rowCountsAfterApply = $this->contentRowCounts();

        // Assert
        $this->assertSame($original->id, $applied->id);
        $this->assertSame($content, $draftContent, 'The draft');
        $this->assertSame($content, $originalWithDraft, 'The original, while it has a draft');
        $this->assertSame($content, $appliedContent, 'The original, after the draft was applied');
        $this->assertSame($rowCounts, $rowCountsAfterApply, 'Applying a draft must leave no rows of the draft or of the replaced content');
    }

    #[Test]
    public function save_givenATemplateWithAllContentOnATeam_returnsARouteWithEverythingOnItsMap(): void
    {
        // Arrange
        $template = $this->createRouteWithAllContent();
        $team     = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => 'Route template test team',
            'description' => 'Route template test team',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);
        $this->cleanup[] = $team;
        $this->cleanup[] = MapIcon::factory()->create([
            'mapping_version_id' => null,
            'dungeon_route_id'   => null,
            'team_id'            => $team->id,
            'floor_id'           => $template->routeMapIcons()->sole()->floor_id,
            'comment'            => 'Only for the team',
        ]);
        // Only a route that is not teeming is a template for a new route
        $template->update(['team_id' => $team->id, 'teeming' => 0]);
        new RefreshEnemyForces($template->id)->handle();
        $content = $this->contentOf($template);
        $this->assertGreaterThan(0, $content['enemy_forces']);

        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getUpcomingSeasonForDungeon')->willReturn(null);
        $seasonService->method('getMostRecentSeasonForDungeon')->willReturn(null);
        $newRoute        = new DungeonRoute();
        $this->cleanup[] = $newRoute;

        // Act
        $this->buildService(seasonService: $seasonService, thumbnailService: $this->thumbnailServiceAllowingRefresh())
            ->save($newRoute, ['dungeon_id' => $template->dungeon_id, 'template' => 1], User::findOrFail(1));

        // Assert
        $fromTemplate = array_flip([...self::MAP_TABLES, 'enemy_forces']);
        $this->assertSame(
            array_intersect_key($content, $fromTemplate),
            array_intersect_key($this->contentOf($newRoute), $fromTemplate),
        );
    }

    /**
     * Every content column and every content table of the route is filled, which is asserted here: a column left at its
     * default would be equal in every copy.
     */
    private function createRouteWithAllContent(): DungeonRoute
    {
        /** @var Enemy $enemy */
        [$dungeon, $mappingVersion, $enemy] = $this->findDungeon(
            challengeMode: true,
            gameVersion: GameVersion::getUserOrDefaultGameVersion(User::findOrFail(1)),
            // The first example route of a dungeon is its template
            constraint: static fn($query) => $query
                ->whereDoesntHave('dungeonRoutes', static fn($query) => $query->where('demo', true)),
            resolve: static fn($dungeon, MappingVersion $mappingVersion): ?Enemy => $mappingVersion->enemies()
                ->whereNotNull('mdt_id')
                ->whereNull('teeming')
                ->whereNull('seasonal_index')
                ->whereNull('seasonal_type')
                ->whereNull('enemy_forces_override')
                ->whereHas('npc.npcEnemyForces', static fn($query) => $query
                    ->where('mapping_version_id', $mappingVersion->id)
                    ->where('enemy_forces', '>', 0))
                ->first(),
        );
        $floorId = $enemy->floor_id;

        $dungeonStart    = $this->createDungeonStart($mappingVersion->id, $floorId, sprintf('content copy test %s', uniqid()));
        $this->cleanup[] = $dungeonStart;
        $obelisk         = MapIcon::factory()->create([
            'mapping_version_id' => $mappingVersion->id,
            'dungeon_route_id'   => null,
            'team_id'            => null,
            'floor_id'           => $floorId,
            'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_CURSED],
            'seasonal_index'     => 3,
        ]);
        $this->cleanup[] = $obelisk;

        $route = DungeonRoute::factory()->create([
            'dungeon_id'                 => $dungeon->id,
            'mapping_version_id'         => $mappingVersion->id,
            'season_id'                  => Season::query()->firstOrFail()->id,
            'faction_id'                 => 2,
            'dungeon_start_id'           => $dungeonStart->id,
            'title'                      => 'Route with all content',
            'description'                => 'Every setting and every kind of object',
            'level_min'                  => 7,
            'level_max'                  => 13,
            'dungeon_difficulty'         => 2,
            'seasonal_index'             => 1,
            'teeming'                    => 1,
            'pull_gradient'              => '#ff0000,#00ff00',
            'pull_gradient_apply_always' => 1,
            'expires_at'                 => null,
            'published_state_id'         => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $this->cleanup[] = $route;
        DungeonRoute::query()->whereKey($route->id)->update(['demo' => 1]);

        $ofRoute = ['dungeon_route_id' => $route->id];
        foreach (AffixGroup::query()->limit(2)->pluck('id') as $affixGroupId) {
            DungeonRouteAffixGroup::create([...$ofRoute, 'affix_group_id' => $affixGroupId]);
        }
        DungeonRouteAttribute::create([...$ofRoute, 'route_attribute_id' => RouteAttribute::query()->firstOrFail()->id]);
        DungeonRoutePlayerClass::create([...$ofRoute, 'character_class_id' => CharacterClass::query()->firstOrFail()->id]);
        DungeonRoutePlayerRace::create([...$ofRoute, 'character_race_id' => CharacterRace::query()->firstOrFail()->id]);
        DungeonRoutePlayerSpecialization::create([
            ...$ofRoute,
            'character_class_specialization_id' => CharacterClassSpecialization::query()->firstOrFail()->id,
        ]);

        $enemyReference = ['npc_id' => $enemy->npc_id, 'mdt_id' => $enemy->mdt_id, 'enemy_id' => $enemy->id];
        $killZone       = KillZone::create([
            ...$ofRoute,
            'floor_id'    => $floorId,
            'color'       => '#123456',
            'description' => 'Pull these first',
            'index'       => 1,
            'lat'         => -110,
            'lng'         => 110,
        ]);
        KillZoneEnemy::create(['kill_zone_id' => $killZone->id, ...$enemyReference]);
        KillZoneSpell::create(['kill_zone_id' => $killZone->id, 'spell_id' => Spell::query()->firstOrFail()->id]);
        DungeonRouteEnemyRaidMarker::create([
            ...$ofRoute,
            ...$enemyReference,
            'raid_marker_id' => RaidMarker::query()->firstOrFail()->id,
        ]);

        foreach ([Path::class, Brushline::class, Arrow::class] as $modelClass) {
            $line     = $modelClass::create([...$ofRoute, 'floor_id' => $floorId, 'polyline_id' => -1]);
            $polyline = Polyline::create([
                'model_id'       => $line->id,
                'model_class'    => $modelClass,
                'color'          => '#abcdef',
                'color_animated' => '#fedcba',
                'weight'         => 4,
                'vertices_json'  => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120}]',
            ]);
            $line->update(['polyline_id' => $polyline->id]);
            if ($line instanceof Path) {
                $line->setLinkedAwakenedObeliskByMapIconId($obelisk->id);
            }
        }
        Polygon::factory()->withPolyline()->create([...$ofRoute, 'floor_id' => $floorId, 'fill_opacity' => 70]);
        MapText::factory()->create([...$ofRoute, 'floor_id' => $floorId, 'rotation' => 45]);
        MapIcon::factory()->create([
            ...$ofRoute,
            'mapping_version_id' => null,
            'team_id'            => null,
            'floor_id'           => $floorId,
            'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_GATEWAY],
            'comment'            => 'To the obelisk',
            'permanent_tooltip'  => 1,
        ])->setLinkedAwakenedObeliskByMapIconId($obelisk->id);

        new RefreshEnemyForces($route->id)->handle();

        $content = $this->contentOf($route);
        foreach ([...self::CONTENT_COLUMNS, ...self::CONTENT_TABLES] as $columnOrTable) {
            $this->assertNotEmpty($content[$columnOrTable], sprintf('The route of this test has no %s', $columnOrTable));
        }
        foreach (self::KILL_ZONE_CONTENT_TABLES as $table) {
            $this->assertNotEmpty($content['kill_zones'][0][$table], sprintf('The pull of this test has no %s', $table));
        }
        foreach (self::OBELISK_LINKED_TABLES as $table) {
            $this->assertCount(1, $content[$table][0][self::OBELISK_LINKS_TABLE], sprintf('No link to an obelisk in %s', $table));
        }

        return DungeonRoute::findOrFail($route->id);
    }

    /**
     * The settings and the rows of a route as they are in the database, without the ids that differ in every copy.
     *
     * @return array<string, mixed>
     */
    private function contentOf(DungeonRoute $dungeonRoute): array
    {
        $content = (array)DB::table('dungeon_routes')->where('id', $dungeonRoute->id)->sole(self::CONTENT_COLUMNS);
        foreach (self::CONTENT_TABLES as $table) {
            $content[$table] = DB::table($table)->where('dungeon_route_id', $dungeonRoute->id)->orderBy('id')->get()
                ->map(fn(stdClass $row): array => $this->contentOfRow($table, $row))
                ->all();
        }

        return $content;
    }

    /**
     * @return array<string, mixed>
     */
    private function contentOfRow(string $table, stdClass $row): array
    {
        $content = $this->withoutKeys($row, ['id', 'dungeon_route_id', 'polyline_id', 'created_at', 'updated_at']);

        if (isset($row->polyline_id)) {
            $content['polyline'] = $this->withoutKeys(
                DB::table('polylines')->where('id', $row->polyline_id)->where('model_id', $row->id)->first() ?? new stdClass(),
                ['id', 'model_id'],
            );
        }

        if ($table === 'kill_zones') {
            foreach (self::KILL_ZONE_CONTENT_TABLES as $killZoneTable) {
                $content[$killZoneTable] = DB::table($killZoneTable)->where('kill_zone_id', $row->id)->orderBy('id')->get()
                    ->map(fn(stdClass $killZoneRow): array => $this->withoutKeys($killZoneRow, ['id', 'kill_zone_id']))
                    ->all();
            }
        }

        $obeliskLinkedClass = array_search($table, self::OBELISK_LINKED_TABLES, true);
        if ($obeliskLinkedClass !== false) {
            $content[self::OBELISK_LINKS_TABLE] = DB::table(self::OBELISK_LINKS_TABLE)
                ->where('source_map_object_id', $row->id)
                ->where('source_map_object_class_name', $obeliskLinkedClass)
                ->get()
                ->map(fn(stdClass $link): array => $this->withoutKeys($link, ['id', 'source_map_object_id']))
                ->all();
        }

        return $content;
    }

    /**
     * @param  array<int, string>   $keys
     * @return array<string, mixed>
     */
    private function withoutKeys(stdClass $row, array $keys): array
    {
        return array_diff_key((array)$row, array_flip($keys));
    }

    /**
     * @return array<string, int>
     */
    private function contentRowCounts(): array
    {
        $counts = [];
        foreach ([...self::CONTENT_TABLES, ...self::KILL_ZONE_CONTENT_TABLES, self::OBELISK_LINKS_TABLE, 'polylines'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }

    /**
     * @return array<int, string>
     */
    private function tablesWithColumn(string $column): array
    {
        return DB::table('information_schema.columns')
            ->whereRaw('table_schema = database()')
            ->where('column_name', $column)
            ->pluck('table_name as name')
            ->all();
    }
}
