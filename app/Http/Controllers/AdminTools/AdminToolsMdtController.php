<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\MDTImportRepositoryInterface;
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
}
