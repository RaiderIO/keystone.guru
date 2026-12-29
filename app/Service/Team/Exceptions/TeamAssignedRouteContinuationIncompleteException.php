<?php

namespace App\Service\Team\Exceptions;

use App\Models\DungeonRoute\DungeonRoute;
use Exception;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The copy for the current season is there, but cannot be published as it is: the dungeon changed in such a way that it
 * misses enemies that have to be killed. The copy stays, for its author to complete.
 */
class TeamAssignedRouteContinuationIncompleteException extends Exception
{
    public function __construct(
        public readonly DungeonRoute $copy,
    ) {
        parent::__construct('The continued route misses required enemies');
    }

    /**
     * An expected outcome, not an error.
     */
    public function report(): void
    {
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message'  => __('services.team.assigned_route.continuation_incomplete'),
            'edit_url' => $this->copy->getEditUrl(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
