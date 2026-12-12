<?php

namespace App\Http\Controllers\Api\V1\Public\Route;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Route\DungeonRouteThumbnailJobRequest;
use App\Http\Resources\DungeonRouteThumbnailJob\DungeonRouteThumbnailJobResource;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;

class APIDungeonRouteThumbnailJobController extends Controller
{
    /**
     * @OA\Get(
     *      operationId="getThumbnailJob",
     *      path="/api/v1/route/thumbnailJob/{thumbnailJobId}",
     *      summary="Return the status of a thumbnail job",
     *      tags={"Route Thumbnails"},
     *
     *      @OA\Parameter(
     *          description="The ID of the thumbnail job you want to retrieve",
     *          in="path",
     *          name="thumbnailJobId",
     *          required=true,
     *
     *          @OA\Schema(
     *              type="integer"
     *          )
     *      ),
     *
     *     @OA\Response(response=200, description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/RouteThumbnailJobEnvelope")
     *     )
     * )
     */
    public function show(
        DungeonRouteThumbnailJobRequest $request,
        DungeonRouteThumbnailJob        $dungeonRouteThumbnailJob,
    ): DungeonRouteThumbnailJobResource {
        return new DungeonRouteThumbnailJobResource($dungeonRouteThumbnailJob);
    }
}
