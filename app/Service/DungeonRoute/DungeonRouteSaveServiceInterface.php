<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;

interface DungeonRouteSaveServiceInterface
{
    /**
     * @param array<string, mixed> $validated
     */
    public function save(DungeonRoute $dungeonRoute, array $validated, User $user): bool;

    /**
     * @param array<string, mixed> $validated
     */
    public function saveTemporary(DungeonRoute $dungeonRoute, array $validated, ?User $user): bool;

    /**
     * @param User $author The user the copy belongs to.
     */
    public function cloneRoute(DungeonRoute $source, User $author, bool $unpublished = true): DungeonRoute;
}
