<?php

namespace App\Service\GameVersion;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Service\Cookies\GuestContext;

interface GameVersionServiceInterface
{
    /**
     * Saves $gameVersion on $user and records it in $guestContext, which the request layer writes back as a cookie.
     */
    public function setGameVersion(GameVersion $gameVersion, ?User $user, GuestContext $guestContext): void;

    /**
     * The user's game version, or for a guest (null) the one in $guestContext, or the default game version - which is
     * then saved as theirs.
     */
    public function getGameVersion(?User $user, GuestContext $guestContext): GameVersion;
}
