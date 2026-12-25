<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Heatmap\AjaxGetDataFormRequest;
use App\Models\GameServerRegion;
use App\Service\CombatLogEvent\Exceptions\MappingVersionMissingTimerException;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Http\JsonResponse;
use function response;
use Teapot\StatusCode;

class AjaxHeatmapController extends Controller
{
    //    public function getData(
    //        GetDataFormRequest             $request,
    //        CombatLogEventServiceInterface $combatLogEventService
    //    ): JsonResponse {
    //        return \response()->json(
    //            $combatLogEventService->getCombatLogEvents(
    //                CombatLogEventFilter::fromArray($request->validated())
    //            )->toArray(),
    //            StatusCode::OK
    //        );
    //    }

    public function getData(
        AjaxGetDataFormRequest      $request,
        RaiderIOApiServiceInterface $raiderIOApiService,
    ): JsonResponse {
        $heatmapDataFilter = HeatmapDataFilter::fromArray(
            $request->validated(),
            GameServerRegion::getUserOrDefaultRegion($request->user()),
        );
        $heatmapDataFilter->setMappingVersion($heatmapDataFilter->getDungeon()->getCurrentMappingVersion(app(RequestViewContextInterface::class)->getCurrentUserGameVersion(), $request->user()));

        try {
            return response()->json(
                $raiderIOApiService->getHeatmapData(
                    $heatmapDataFilter,
                    app(RequestViewContextInterface::class)->getMapFacadeStyle(),
                    $request->user(),
                )->toArray(),
                StatusCode::OK,
            );
        } catch (InvalidApiResponseException $exception) {
            abort(StatusCode::INTERNAL_SERVER_ERROR, $exception->getMessage()); // @phpstan-ignore controllerValidation.abort (only asking Raider.IO finds out it does not answer)
        } catch (MappingVersionMissingTimerException $exception) {
            return response()->json(
                ['message' => $exception->getMessage()],
                StatusCode::BAD_REQUEST,
            );
        }
    }
}
