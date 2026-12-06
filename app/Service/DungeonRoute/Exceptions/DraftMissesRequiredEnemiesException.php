<?php

namespace App\Service\DungeonRoute\Exceptions;

/**
 * Thrown when applying a draft would leave a published route without every enemy its dungeon requires.
 */
class DraftMissesRequiredEnemiesException extends UpgradeDraftException
{
    public function __construct()
    {
        parent::__construct(__('policy.apply_draft_not_all_required_enemies_killed'));
    }
}
