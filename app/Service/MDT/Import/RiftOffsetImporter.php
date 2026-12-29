<?php

namespace App\Service\MDT\Import;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Path;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\MapIconRepositoryInterface;
use App\Repositories\Interfaces\PathRepositoryInterface;
use App\Repositories\Interfaces\PolylineRepositoryInterface;
use App\Service\MDT\Models\ImportStringRiftOffsets;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class RiftOffsetImporter
{
    public function __construct(
        private readonly EnemyRepositoryInterface    $enemyRepository,
        private readonly MapIconRepositoryInterface  $mapIconRepository,
        private readonly PathRepositoryInterface     $pathRepository,
        private readonly PolylineRepositoryInterface $polylineRepository,
    ) {
    }

    /**
     * @throws ImportWarning
     */
    public function parseRiftOffsets(ImportStringRiftOffsets $importStringRiftOffsets, ?User $user = null): ImportStringRiftOffsets
    {
        // Build an array with a structure that makes more sense. No week at all (some MDT strings
        // don't carry one) means there's no way to know which rift offsets apply.
        $week  = $importStringRiftOffsets->getWeek();
        $rifts = $week === null ? [] : ($importStringRiftOffsets->getRiftOffsets()[$week] ?? []);

        if (empty($rifts)) {
            return $importStringRiftOffsets;
        }

        // Loaded for the comment import
        $floorIds = $importStringRiftOffsets->getDungeon()->floors->pluck('id');

        try {
            $seasonalIndex = $importStringRiftOffsets->getSeasonalIndex() ?? 1;

            $npcIdToMapIconMapping = [
                161124 => $this->mapIconRepository->findByTypeOnFloorsOrFail(
                    MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_BRUTAL], // Urg'roth, Brutal spire
                    $floorIds,
                    $seasonalIndex,
                ),
                161241 => $this->mapIconRepository->findByTypeOnFloorsOrFail(
                    MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_CURSED], // Cursed spire
                    $floorIds,
                    $seasonalIndex,
                ),
                161244 => $this->mapIconRepository->findByTypeOnFloorsOrFail(
                    MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_DEFILED], // Blood of the Corruptor, Defiled spire
                    $floorIds,
                    $seasonalIndex,
                ),
                161243 => $this->mapIconRepository->findByTypeOnFloorsOrFail(
                    MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_ENTROPIC], // Samh'rek, Entropic spire
                    $floorIds,
                    $seasonalIndex,
                ),
            ];
        } catch (Exception) {
            throw new ImportWarning(
                __('services.mdt.io.import_string.category.awakened_obelisks'),
                __('services.mdt.io.import_string.unable_to_find_awakened_obelisks'),
            );
        }

        // From the built array, construct our map icons / paths
        foreach ($rifts as $npcId => $mdtXy) {
            // $npcId comes straight from the user-supplied import string and isn't constrained to
            // the 4 hardcoded obelisk ids above - an arbitrary id would otherwise hit an undefined
            // array key below and throw an uncaught Error (the same failure mode as #3915, just a
            // different exception class than the catch further down handles).
            $npcId = (int)$npcId;
            if (!isset($npcIdToMapIconMapping[$npcId])) {
                continue;
            }

            /** @var MapIcon $obeliskMapIcon */
            $obeliskMapIcon = $npcIdToMapIconMapping[$npcId];

            try {
                // Find out the floor where the NPC is standing on. Anchored to the obelisk map
                // icon's own floor rather than filtered by enemy_pack_id: some dungeons only carry
                // an unpacked Enemy row for this NPC on their current mapping version (packed rows
                // exist only on older ones - #3935), and the same npc_id can additionally be placed
                // on multiple floors of the same dungeon, so the obelisk icon's floor is the only
                // reliable disambiguator between those duplicates.
                $enemy = $this->enemyRepository->findByNpcIdOnFloorOrFail(
                    $importStringRiftOffsets->getMappingVersion(),
                    $npcId,
                    $obeliskMapIcon->floor_id,
                );

                if (isset($mdtXy['sublevel'])) {
                    throw new ImportWarning(
                        __('services.mdt.io.import_string.category.awakened_obelisks'),
                        __(
                            'services.mdt.io.import_string.unable_to_find_awakened_obelisk_different_floor',
                            ['name' => __($obeliskMapIcon->mapIconType->name)],
                        ),
                    );
                }

                $mapIconEndAttributes = array_merge([
                    'mapping_version_id' => null,
                    'floor_id'           => $enemy->floor_id,
                    'map_icon_type_id'   => MapIconType::ALL[MapIconType::MAP_ICON_TYPE_GATEWAY],
                    'comment'            => __($obeliskMapIcon->mapIconType->name),
                    'permanent_tooltip'  => 0,
                    'obelisk_map_icon'   => $obeliskMapIcon,
                    // MDT has the x and y inverted here
                ], Conversion::convertMDTCoordinateToLatLng([
                    'x' => $mdtXy['x'],
                    'y' => $mdtXy['y'],
                ], $enemy->floor)->toArray());

                $hasAnimatedLines = $user?->hasPatreonBenefit(PatreonBenefit::ANIMATED_POLYLINES) === true;

                $pathAttributes = [
                    'floor_id' => $enemy->floor_id,
                    'polyline' => [
                        'model_class'    => Path::class,
                        'color'          => '#80FF1A',
                        'color_animated' => $hasAnimatedLines ? '#244812' : null,
                        'weight'         => 3,
                        'vertices_json'  => json_encode([
                            [
                                'lat' => $obeliskMapIcon->lat,
                                'lng' => $obeliskMapIcon->lng,
                            ],
                            [
                                'lat' => $mapIconEndAttributes['lat'],
                                'lng' => $mapIconEndAttributes['lng'],
                            ],
                        ]),
                    ],
                ];

                $importStringRiftOffsets->getMapIcons()->push($mapIconEndAttributes);

                $importStringRiftOffsets->getPaths()->push($pathAttributes);
            } catch (ImportWarning $warning) {
                $importStringRiftOffsets->getWarnings()->add($warning);
            } catch (ModelNotFoundException) {
                // No enemy matching this NPC on the obelisk icon's floor resolved for this mapping
                // version - the clone genuinely isn't seeded there (e.g. #3935: several BFA
                // dungeons never carry this NPC at all). Skip this one obelisk skip rather than
                // 500ing the whole import.
                $importStringRiftOffsets->getWarnings()->add(new ImportWarning(
                    __('services.mdt.io.import_string.category.awakened_obelisks'),
                    __(
                        'services.mdt.io.import_string.unable_to_find_awakened_obelisk_enemy',
                        ['name' => __($obeliskMapIcon->mapIconType->name)],
                    ),
                ));
            }
        }

        return $importStringRiftOffsets;
    }

    /**
     * Wrapped in a retried transaction - concurrent imports bulk-inserting into the shared
     * `polylines` table can hit a MySQL lock wait timeout under contention (#4239).
     */
    public function applyRiftOffsetsToDungeonRoute(
        ImportStringRiftOffsets $importStringRiftOffsets,
        DungeonRoute            $dungeonRoute,
    ): void {
        DB::transaction(fn() => $this->doApplyRiftOffsetsToDungeonRoute($importStringRiftOffsets, $dungeonRoute), 3);
    }

    private function doApplyRiftOffsetsToDungeonRoute(
        ImportStringRiftOffsets $importStringRiftOffsets,
        DungeonRoute            $dungeonRoute,
    ): void {
        $now = now();

        // Assign map objects to the route
        $mapIconsAttributes = [];
        /**
         * The obelisk each map icon links back to, indexed the same way as $mapIconsAttributes.
         * parseRiftOffsets() carries this model along inside the map icon attributes, but
         * `map_icons` has no such column and insert() bypasses $fillable - leaving it in the
         * payload threw "Unknown column 'obelisk_map_icon'" on every rift offset import (#4255).
         *
         * @var array<int, MapIcon> $linkedObeliskMapIcons
         */
        $linkedObeliskMapIcons = [];
        foreach ($importStringRiftOffsets->getMapIcons() as $mapIcon) {
            $linkedObeliskMapIcons[] = $mapIcon['obelisk_map_icon'];

            $mapIconsAttributes[] = array_merge(Arr::except($mapIcon, ['obelisk_map_icon']), [
                'dungeon_route_id'   => $dungeonRoute->id,
                'mapping_version_id' => $mapIcon['mapping_version_id'],
                'floor_id'           => $mapIcon['floor_id'],
                'map_icon_type_id'   => $mapIcon['map_icon_type_id'],
                'comment'            => $mapIcon['comment'],
            ]);
        }

        $this->mapIconRepository->insert($mapIconsAttributes);

        $polyLinesAttributes = [];

        $pathsAttributes = [];
        foreach ($importStringRiftOffsets->getPaths() as $path) {
            $pathsAttributes[] = [
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $path['floor_id'],
                'polyline_id'      => -1,
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
            $polyLinesAttributes[] = $path['polyline'];
        }

        $this->pathRepository->insert($pathsAttributes);

        // Get only the paths that have no assigned polyline for this route
        $polyLineIndex = 0;
        $paths         = $dungeonRoute->paths()
            ->where('polyline_id', -1)
            ->orderBy('id')
            ->get();

        foreach ($paths as $path) {
            /** @var Path $path */
            $polyLinesAttributes[$polyLineIndex]['model_id'] = $path->id;
            $path->setLinkedAwakenedObeliskByMapIconId($linkedObeliskMapIcons[$polyLineIndex]->id);

            $polyLineIndex++;
        }

        $polylineIds = $this->polylineRepository->insertAndGetIds($polyLinesAttributes, [Path::class => $paths->pluck('id')]);

        // Assign the polylines back to the brushlines/paths
        $polyLineIndex = 0;
        foreach ($paths as $path) {
            $path->update(['polyline_id' => $polylineIds->get($polyLineIndex)]);

            $polyLineIndex++;
        }

        // Assign awakened obelisks
        $obeliskMapIcons = $dungeonRoute->mapIcons()
            ->whereIn('map_icon_type_id', [
                MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_BRUTAL],
                MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_CURSED],
                MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_DEFILED],
                MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_ENTROPIC],
            ])
            ->orderBy('id')
            ->get();

        $obeliskMapIconIndex = 0;
        foreach ($obeliskMapIcons as $obeliskMapIcon) {
            /** @var MapIcon $obeliskMapIcon */
            $obeliskMapIcon->setLinkedAwakenedObeliskByMapIconId($linkedObeliskMapIcons[$obeliskMapIconIndex]->id);

            $obeliskMapIconIndex++;
        }
    }
}
