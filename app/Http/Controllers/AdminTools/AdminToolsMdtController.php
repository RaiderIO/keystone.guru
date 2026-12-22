<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsMdtDiffApplyChangeRequest;
use App\Logic\MDT\Data\MDTDungeon;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\GameVersion\GameVersionRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\MDTImportRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcTypeRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\MDTExportStringServiceInterface;
use App\Service\MDT\MDTImportStringServiceInterface;
use App\Service\MDT\MDTMappingExportServiceInterface;
use App\Service\MDT\MDTMappingImportServiceInterface;
use App\Service\MDT\MDTMappingVersionServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Throwable;
use UnexpectedValueException;

class AdminToolsMdtController extends Controller
{
    public function mdtview(): View
    {
        return view('admin.tools.mdt.string');
    }

    public function mdtviewsubmit(
        Request                         $request,
        MDTImportStringServiceInterface $mdtImportStringService,
    ): JsonResponse {
        try {
            $decoded = $mdtImportStringService
                ->setEncodedString($request->get('import_string'))
                ->getDecoded();
        } catch (MDTStringPasteDefectException) {
            $decoded = null;
        }

        return response()->json($decoded);
    }

    public function mdtviewasdungeonroute(): View
    {
        return view('admin.tools.mdt.string', ['asDungeonroute' => true]);
    }

    public function mdtImportList(MDTImportRepositoryInterface $mdtImportRepository): View
    {
        return view('admin.tools.mdt.list', [
            'mdtImports' => $mdtImportRepository->paginateFailedNewestFirst(50),
        ]);
    }

    /**
     * @return never|void
     *
     * @throws Throwable
     */
    public function mdtviewasdungeonroutesubmit(
        Request                         $request,
        MDTImportStringServiceInterface $mdtImportStringService,
    ): void {
        try {
            $dungeonRoute = $mdtImportStringService
                ->setEncodedString($request->get('import_string'))
                ->getDungeonRoute(
                    collect(),
                    collect(),
                    user: $request->user(),
                    region: GameServerRegion::getUserOrDefaultRegion($request->user()),
                    gameVersion: app(RequestViewContextInterface::class)->getCurrentUserGameVersion(),
                );
            $dungeonRoute->makeVisible([
                'affixes',
                'killZones',
            ]);

            dd($dungeonRoute);
        } catch (InvalidMDTStringException) {
            abort(400, __('controller.admintools.error.mdt_string_format_not_recognized')); // @phpstan-ignore controllerValidation.abort (only decoding the string finds out it is no MDT string)
        } catch (Exception $ex) {
            // Different message based on our deployment settings
            if (config('app.debug')) {
                $message = sprintf(__('controller.admintools.error.invalid_mdt_string_exception'), $ex->getMessage());
            } else {
                $message = __('controller.admintools.error.invalid_mdt_string');
            }

            abort(400, $message); // @phpstan-ignore controllerValidation.abort (only decoding the string finds out it does not read)
        } catch (Throwable $error) {
            if ($error->getMessage() === "Class 'Lua' not found") {
                abort(500, __('controller.admintools.error.mdt_importer_not_configured')); // @phpstan-ignore controllerValidation.abort (only running the importer finds out the Lua extension is missing)
            }

            throw $error;
        }
    }

    public function mdtviewasstring(): View
    {
        return view('admin.tools.mdt.dungeonroute');
    }

    /**
     * @return never|void
     *
     * @throws Throwable
     */
    public function mdtviewasstringsubmit(
        Request                         $request,
        MDTImportStringServiceInterface $mdtImportStringService,
        MDTExportStringServiceInterface $mdtExportStringService,
        DungeonRouteRepositoryInterface $dungeonRouteRepository,
    ): void {
        $dungeonRoute = $dungeonRouteRepository->findByIdOrPublicKeyOrFail($request->get('public_key'));

        try {
            $warnings = new Collection();

            $exportString = $mdtExportStringService
                ->setDungeonRoute($dungeonRoute)
                ->getEncodedString($warnings);

            $stringContents = $mdtImportStringService
                ->setEncodedString($exportString)
                ->getDecoded();

            dd($exportString, $stringContents);
        } catch (Exception $ex) {
            // Different message based on our deployment settings
            if (config('app.debug')) {
                $message = sprintf(__('controller.admintools.error.invalid_mdt_string_exception'), $ex->getMessage());
            } else {
                $message = __('controller.admintools.error.invalid_mdt_string');
            }

            abort(400, $message); // @phpstan-ignore controllerValidation.abort (only decoding the string finds out it does not read)
        } catch (Throwable $error) {
            if ($error->getMessage() === "Class 'Lua' not found") {
                abort(500, __('controller.admintools.error.mdt_importer_not_configured')); // @phpstan-ignore controllerValidation.abort (only running the importer finds out the Lua extension is missing)
            }

            throw $error;
        }
    }

    public function mdtdungeonmappinghash(): View
    {
        return view('admin.tools.mdt.dungeonmappinghash');
    }

    /**
     * @throws Throwable
     */
    public function mdtdungeonmappinghashsubmit(
        Request                          $request,
        MDTMappingImportServiceInterface $mdtMappingService,
        DungeonRepositoryInterface       $dungeonRepository,
    ): void {
        $dungeon = $dungeonRepository->findOrFail((int)$request->get('dungeon_id'));

        dd($mdtMappingService->getMDTMappingHash($dungeon));
    }

    public function dungeonmappingversiontomdtmapping(
        MappingVersionRepositoryInterface $mappingVersionRepository,
        DungeonRepositoryInterface        $dungeonRepository,
    ): View {
        return view('admin.tools.mdt.dungeonmappingversiontomdtmapping', [
            'mappingVersionsSelect' => $mappingVersionRepository->getAllOrderedByDungeonId()
                ->groupBy('dungeon_id')
                ->mapWithKeys(static function (Collection $mappingVersionByDungeon, int $id) use ($dungeonRepository) {
                    $dungeon = $dungeonRepository->findOrFail($id);

                    return [
                        __($dungeon->name) => $mappingVersionByDungeon->mapWithKeys(static fn(
                            MappingVersion $mappingVersion,
                        ) => [
                            $mappingVersion->id => $mappingVersion->getPrettyName(),
                        ]),
                    ];
                }),
        ]);
    }

    /**
     * @throws Throwable
     */
    public function dungeonmappingversiontomdtmappingsubmit(
        Request                           $request,
        MDTMappingExportServiceInterface  $mdtMappingService,
        MappingVersionRepositoryInterface $mappingVersionRepository,
    ): void {
        $mappingVersion = $mappingVersionRepository->findOrFail((int)$request->get('mapping_version_id'));

        echo $mdtMappingService->getMDTMappingAsLuaString($mappingVersion);
        dd();
    }

    public function dungeonMappingVersionAccuracy(
        Request                           $request,
        MDTMappingVersionServiceInterface $mappingVersionService,
        DungeonRepositoryInterface        $dungeonRepository,
    ): View {
        /** @var Collection<int, Dungeon> $allDungeons */
        $allDungeons = $dungeonRepository->getAllWithMappingVersions();

        $dungeonAccuracyByFloor = collect();
        foreach ($allDungeons as $dungeon) {
            /**
             * @var MappingVersion $latestMappingVersion I load the latest mapping version for this dungeon regardless
             *                     of game version because we want to compare to the latest MDT version. The newest mapping version will
             *                     generally be the mapping version that was used in the most recent version of MDT.
             */
            $latestMappingVersion = $dungeon->mappingVersions->first();

            $dungeonAccuracyByFloor->put(
                $dungeon->id,
                $mappingVersionService->getMappingVersionAccuracy(
                    $latestMappingVersion,
                ),
            );
        }

        return view('admin.tools.mdt.dungeonmappingversionaccuracy', [
            'dungeonAccuracyByFloor' => $dungeonAccuracyByFloor,
            'dungeonsById'           => $allDungeons->keyBy('id'),
        ]);
    }

    public function mdtdiff(
        CacheServiceInterface          $cacheService,
        CoordinatesServiceInterface    $coordinatesService,
        NpcRepositoryInterface         $npcRepository,
        DungeonRepositoryInterface     $dungeonRepository,
        GameVersionRepositoryInterface $gameVersionRepository,
        EnemyRepositoryInterface       $enemyRepository,
    ): View {
        $warnings          = new Collection();
        $npcs              = $npcRepository->getAllWithMdtDiffRelations()->keyBy('id');
        $retailGameVersion = $gameVersionRepository->findByKey(GameVersion::GAME_VERSION_RETAIL)
            ?? throw new UnexpectedValueException('The retail game version does not exist');

        // For each dungeon
        foreach ($dungeonRepository->all() as $dungeon) {
            /** @var Dungeon $dungeon */
            if (!$dungeon->mdt_supported) {
                continue;
            }

            $mdtNpcs = new MDTDungeon($cacheService, $coordinatesService, $dungeon)->getMDTNPCs();

            // Enemies and enemy forces are kept per mapping version, MDT only has the current state of the dungeon
            $mappingVersion   = $dungeon->getCurrentMappingVersionForGameVersion($retailGameVersion);
            $enemyCountPerNpc = $mappingVersion === null ? new Collection() : $enemyRepository->getEnemyCountPerNpc($mappingVersion);

            // For each NPC that is found in the MDT Dungeon
            foreach ($mdtNpcs as $mdtNpc) {
                // Ignore mobs we should ignore
                if (!$mdtNpc->isValid() || $mdtNpc->isAwakened()) {
                    continue;
                }

                // Find our own NPC
                /** @var Npc|null $npc */
                $npc = $npcs->get($mdtNpc->getId());

                // Not found..
                if ($npc === null) {
                    $warnings->push(
                        new ImportWarning(
                            'missing_npc',
                            sprintf(__('controller.admintools.error.mdt_unable_to_find_npc_for_id'), $mdtNpc->getId()),
                            [
                                'dungeon' => $dungeon,
                                'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                'npc'     => $npc,
                            ],
                        ),
                    );
                } // Found, compare
                else {
                    // Match health
                    $npcHealth = $npc->getHealthByGameVersion($retailGameVersion);
                    if ($npcHealth?->health !== $mdtNpc->getHealth()) {
                        $warnings->push(
                            new ImportWarning(
                                'mismatched_health',
                                sprintf(__('controller.admintools.error.mdt_mismatched_health'), $mdtNpc->getId(), $mdtNpc->getHealth(), $npcHealth?->health),
                                [
                                    'dungeon' => $dungeon,
                                    'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                    'npc'     => $npc,
                                    'old'     => $npcHealth?->health,
                                    'new'     => $mdtNpc->getHealth(),
                                ],
                            ),
                        );
                    }

                    // Match npc type, should be equal
                    if ($npc->type->type !== $mdtNpc->getCreatureType()) {
                        $warnings->push(
                            new ImportWarning(
                                'mismatched_enemy_type',
                                sprintf(
                                    __('controller.admintools.error.mdt_mismatched_enemy_type'),
                                    $mdtNpc->getId(),
                                    $mdtNpc->getCreatureType(),
                                    $npc->type->type,
                                ),
                                [
                                    'dungeon' => $dungeon,
                                    'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                    'npc'     => $npc,
                                    'old'     => $npc->type->type,
                                    'new'     => $mdtNpc->getCreatureType(),
                                ],
                            ),
                        );
                    }

                    // The rest can only be compared with a mapping
                    if ($mappingVersion === null) {
                        continue;
                    }

                    // Match enemy forces, an NPC that gives none has no row
                    $npcEnemyForces = $npc->enemyForcesByMappingVersion($mappingVersion->id);
                    if (($npcEnemyForces->enemy_forces ?? 0) !== $mdtNpc->getCount()) {
                        $warnings->push(
                            new ImportWarning(
                                'mismatched_enemy_forces',
                                sprintf(__('controller.admintools.error.mdt_mismatched_enemy_forces'), $mdtNpc->getId(), $mdtNpc->getCount(), $npcEnemyForces?->enemy_forces),
                                [
                                    'dungeon' => $dungeon,
                                    'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                    'npc'     => $npc,
                                    'old'     => $npcEnemyForces?->enemy_forces,
                                    'new'     => $mdtNpc->getCount(),
                                ],
                            ),
                        );
                    }

                    // Match enemy forces teeming, -1 when MDT has no separate value for it
                    if ($mdtNpc->getCountTeeming() !== -1 && $npcEnemyForces?->enemy_forces_teeming !== $mdtNpc->getCountTeeming()) {
                        $warnings->push(
                            new ImportWarning(
                                'mismatched_enemy_forces_teeming',
                                sprintf(__('controller.admintools.error.mdt_mismatched_enemy_forces_teeming'), $mdtNpc->getId(), $mdtNpc->getCountTeeming(), $npcEnemyForces?->enemy_forces_teeming),
                                [
                                    'dungeon' => $dungeon,
                                    'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                    'npc'     => $npc,
                                    'old'     => $npcEnemyForces?->enemy_forces_teeming,
                                    'new'     => $mdtNpc->getCountTeeming(),
                                ],
                            ),
                        );
                    }

                    // Match clone count, should be equal
                    $enemyCount = $enemyCountPerNpc->get($mdtNpc->getId(), 0);
                    if ($enemyCount !== count($mdtNpc->getClones())) {
                        $warnings->push(
                            new ImportWarning(
                                'mismatched_enemy_count',
                                sprintf(
                                    __('controller.admintools.error.mdt_mismatched_enemy_count'),
                                    $mdtNpc->getId(),
                                    count($mdtNpc->getClones()),
                                    $enemyCount,
                                ),
                                [
                                    'dungeon' => $dungeon,
                                    'mdt_npc' => (object)$mdtNpc->getRawMdtNpc(),
                                    'npc'     => $npc,
                                ],
                            ),
                        );
                    }
                }
            }
        }

        return view('admin.tools.mdt.diff', ['warnings' => $warnings]);
    }

    /**
     * @return array<string, mixed>
     */
    public function applyChange(
        AdminToolsMdtDiffApplyChangeRequest $request,
        NpcRepositoryInterface              $npcRepository,
        DungeonRepositoryInterface          $dungeonRepository,
        GameVersionRepositoryInterface      $gameVersionRepository,
        NpcTypeRepositoryInterface          $npcTypeRepository,
    ): array {
        $category  = $request->validated('category');
        $npcId     = $request->validated('npc_id');
        $dungeonId = $request->validated('dungeon_id');
        $value     = $request->validated('value');

        /** @var Npc $npc */
        $npc     = $npcRepository->findWithEnemyForces((int)$npcId);
        $dungeon = $dungeonRepository->findOrFail((int)$dungeonId);

        // MDT only has retail
        $retailGameVersion = $gameVersionRepository->findByKey(GameVersion::GAME_VERSION_RETAIL)
            ?? throw new UnexpectedValueException('The retail game version does not exist');

        switch ($category) {
            case AdminToolsMdtDiffApplyChangeRequest::CATEGORY_MISMATCHED_HEALTH:
                $npc->getHealthByGameVersion($retailGameVersion)?->update([
                    'health' => $value,
                ]);
                break;
            case AdminToolsMdtDiffApplyChangeRequest::CATEGORY_MISMATCHED_ENEMY_FORCES:
                $npc->setEnemyForces($value, $dungeon->getCurrentMappingVersionOrFail($retailGameVersion, $request->user()));

                break;
                // Teeming is deprecated pretty much
            //            case 'mismatched_enemy_forces_teeming':
            //                $npc->enemyForces->enemy_forces_teeming = $value;
            //                $npc->enemyForces->save();
            //                break;
            case AdminToolsMdtDiffApplyChangeRequest::CATEGORY_MISMATCHED_ENEMY_TYPE:
                $npcType          = $npcTypeRepository->findByType($value) ?? throw new UnexpectedValueException(sprintf('Unknown npc type %s', $value));
                $npc->npc_type_id = $npcType->id;
                $npc->save();
                break;
        }

        // Whatever
        return [];
    }
}
