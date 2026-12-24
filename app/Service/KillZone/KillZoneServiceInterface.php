<?php

namespace App\Service\KillZone;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\KillZone\Exceptions\KillZoneDeleteRefusedException;
use App\Service\KillZone\Exceptions\KillZoneNotFoundException;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;

interface KillZoneServiceInterface
{
    /**
     * Creates or updates a kill zone of the route from validated kill zone data (the shape of APIKillZoneFormRequest),
     * including its enemies and spells. Data without an id creates one. Opens no transaction of its own: the caller
     * wraps it in a (retried) one.
     *
     * @param array<string, mixed> $data
     * @param ?User                $user                 The user making the change; collaborators are told about it only when set, and
     *                                                   not about an existing kill zone that the save leaves as it was.
     * @param bool                 $enemiesSavedByCaller Whether the caller writes the enemies itself after this call, in the same
     *                                                   transaction. The save then counts as a change.
     *
     * @throws KillZoneNotFoundException when the data names a kill zone the route does not have (any more)
     * @throws HttpException             when the route's kill zone limit is reached, or a facade location belongs to no floor
     * @throws Exception
     */
    public function saveKillZone(
        DungeonRoute $dungeonRoute,
        array        $data,
        ?User        $user,
        bool         $recalculateEnemyForces = true,
        bool         $enemiesSavedByCaller = false,
    ): KillZone;

    /**
     * Creates a kill zone of the route in its own transaction. Called again with the same key it updates the kill zone
     * of the first call instead, for a client that never got the answer to that call.
     *
     * @param array<string, mixed> $data        See saveKillZone(), without an id.
     * @param ?User                $user        The user making the change; collaborators are told about it only when set.
     * @param string               $creationKey Chosen by the client, unique within the route.
     *
     * @throws HttpException when the route's kill zone limit is reached, or a facade location belongs to no floor
     * @throws Exception
     */
    public function createKillZoneOnce(DungeonRoute $dungeonRoute, array $data, ?User $user, string $creationKey): KillZone;

    /**
     * Deletes a single kill zone of the route in its own transaction and returns the route's new enemy forces.
     *
     * @param ?User $user The user making the change; collaborators are told about it only when set.
     *
     * @throws KillZoneDeleteRefusedException when the model refused the delete
     * @throws Exception                      when the kill zone does not exist (any more), or the delete failed
     */
    public function deleteKillZone(DungeonRoute $dungeonRoute, KillZone $killZone, ?User $user): int;
}
