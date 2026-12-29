<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\MapIcon\MapIconDeleteFormRequest;
use App\Http\Requests\MapIcon\MapIconFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Http\Response;
use Throwable;

class AjaxMapIconController extends Controller
{
    /**
     * @return array<string, mixed>|Response
     *
     * @throws Throwable
     */
    public function delete(
        MapIconDeleteFormRequest  $request,
        MapObjectServiceInterface $mapObjectService,
        ?DungeonRoute             $dungeonRoute,
        MapIcon                   $mapIcon,
    ): array|Response {
        if (!$mapObjectService->deleteMapObject($mapIcon, $mapIcon->dungeonRoute, $request->user())) {
            return ['result' => 'error'];
        }

        return response()->noContent();
    }

    /**
     * @throws Throwable
     */
    public function dungeonRouteStore(
        MapObjectServiceInterface $mapObjectService,
        MapIconFormRequest        $request,
        DungeonRoute              $dungeonRoute,
        ?MapIcon                  $mapIcon = null,
    ): MapIcon {
        return $this->storeMapIcon($mapObjectService, $request, null, $mapIcon);
    }

    /**
     * @throws Throwable
     */
    public function adminStore(
        MapObjectServiceInterface $mapObjectService,
        MapIconFormRequest        $request,
        MappingVersion            $mappingVersion,
        ?MapIcon                  $mapIcon = null,
    ): MapIcon {
        return $this->storeMapIcon($mapObjectService, $request, $mappingVersion, $mapIcon);
    }

    /**
     * @return array<string, mixed>|Response
     *
     * @throws Throwable
     */
    public function adminDelete(
        MapIconDeleteFormRequest  $request,
        MapObjectServiceInterface $mapObjectService,
        MappingVersion            $mappingVersion,
        MapIcon                   $mapIcon,
    ): array|Response {
        return $this->delete($request, $mapObjectService, null, $mapIcon);
    }

    /**
     * @param MappingVersion|null $mappingVersion Set for the admin endpoint, which edits the mapping itself
     *
     * @throws Throwable
     */
    private function storeMapIcon(
        MapObjectServiceInterface $mapObjectService,
        MapIconFormRequest        $request,
        ?MappingVersion           $mappingVersion,
        ?MapIcon                  $mapIcon,
    ): MapIcon {
        // Only a team the user may share icons with, whichever one was posted
        $data = array_merge($request->validated(), ['team_id' => $request->getAssignableTeam()?->id]);

        return $mapObjectService->saveMapObject(
            MapIcon::class,
            $mapIcon,
            $data,
            $mappingVersion,
            $request->getDungeonRoute(),
            $request->user(),
        );
    }
}
