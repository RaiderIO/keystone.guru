<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\User;

interface DungeonRouteSaveServiceInterface
{
    /**
     * @param array<string, mixed> $validated
     */
    public function save(DungeonRoute $dungeonRoute, array $validated, User $user): bool;

    /**
     * @param array<string, mixed> $validated
     * @param GameVersion          $gameVersion The game version the route is made for: the viewer's, a guest's included.
     */
    public function saveTemporary(DungeonRoute $dungeonRoute, array $validated, ?User $user, GameVersion $gameVersion): bool;

    /**
     * @param User $author      The user the copy belongs to.
     * @param bool $unpublished False gives the copy the published state of the source, up to and including TEAM.
     */
    public function cloneRoute(DungeonRoute $source, User $author, bool $unpublished = true): DungeonRoute;

    /**
     * Copies the passed rows, with everything that hangs below them, onto another route. The passed models become the
     * copies: read the source again to get its own rows.
     *
     * @param DungeonRoute      $dungeonRoute The route that receives the copies.
     * @param array<int, mixed> $relations    The rows to copy, one collection per relation.
     */
    public function cloneRelationsInto(DungeonRoute $dungeonRoute, array $relations): void;
}
