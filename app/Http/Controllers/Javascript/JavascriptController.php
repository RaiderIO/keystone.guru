<?php

namespace App\Http\Controllers\Javascript;

use App\Http\Requests\Javascript\MapContextStaticDataFormRequest;
use App\Models\Dungeon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\Traits\RemembersToFile;
use App\Service\MapContext\MapContextServiceInterface;
use Illuminate\Http\Response;
use Psr\SimpleCache\InvalidArgumentException;

class JavascriptController
{
    use RemembersToFile;

    /**
     * @throws InvalidArgumentException
     */
    public function mapContextMappingVersionData(
        MapContextServiceInterface $mapContextService,
        Dungeon                    $dungeon,
        MappingVersion             $mappingVersion,
        MapFacadeStyle             $mapFacadeStyle,
    ): Response {
        $mapContextMappingVersionData = $mapContextService->createMapContextMappingVersionData(
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
        );

        $content = sprintf(
            'let mapContextMappingVersionData = %s;',
            json_encode($mapContextMappingVersionData->toArray(), JSON_PRETTY_PRINT),
        );

        return response($content, 200)
            ->header('Content-Type', 'application/javascript; charset=UTF-8');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function mapContextDungeonData(
        MapContextServiceInterface $mapContextService,
        Dungeon                    $dungeon,
        string                     $locale,
    ): Response {
        $mapContextDungeonData = $mapContextService->createMapContextDungeonData(
            $dungeon,
            $locale,
        );

        $content = sprintf(
            'let mapContextDungeonData = %s;',
            json_encode($mapContextDungeonData->toArray(), JSON_PRETTY_PRINT),
        );

        return response($content, 200)
            ->header('Content-Type', 'application/javascript; charset=UTF-8');
    }

    /**
     * @throws InvalidArgumentException
     */
    public function mapContextStaticData(
        MapContextStaticDataFormRequest $request,
        MapContextServiceInterface      $mapContextService,
    ): Response {
        $mapContextStaticData = $mapContextService->createMapContextStaticData(
            $request->getLocale(),
        );

        $content = sprintf(
            'let mapContextStaticData = %s;',
            json_encode($mapContextStaticData->toArray(), JSON_PRETTY_PRINT),
        );

        return response($content, 200)
            ->header('Content-Type', 'application/javascript; charset=UTF-8');
    }
}
