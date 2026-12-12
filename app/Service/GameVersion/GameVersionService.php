<?php

namespace App\Service\GameVersion;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Service\Cookies\GuestContext;
use App\Service\View\ViewServiceInterface;

class GameVersionService implements GameVersionServiceInterface
{
    public function __construct(
        private readonly ViewServiceInterface $viewService,
    ) {
    }

    public function setGameVersion(GameVersion $gameVersion, ?User $user, GuestContext $guestContext): void
    {
        $user?->update(['game_version_id' => $gameVersion->id]);

        $guestContext->setGameVersionKey($gameVersion->key);
    }

    public function getGameVersion(?User $user, GuestContext $guestContext): GameVersion
    {
        $gameVersion    = null;
        $gameVersionKey = $guestContext->getGameVersionKey();
        if ($user === null && $gameVersionKey !== null) {
            $gameVersionId = GameVersion::ALL[$gameVersionKey] ?? 0;

            // Every returning guest carries this cookie and the header asks on every page, so answer from
            // the cached list of active game versions before asking the database.
            $gameVersion = $gameVersionId === 0 ? null :
                ($this->viewService->getAllGameVersions()->whereNull('retired_into_game_version_id')->firstWhere('id', $gameVersionId) ??
                    GameVersion::query()->whereNull('retired_into_game_version_id')->find($gameVersionId));
        }

        if ($gameVersion === null) {
            $gameVersion = ($user === null ? null : GameVersion::getUserGameVersion($user)) ?? GameVersion::getDefaultGameVersion();

            $this->setGameVersion($gameVersion, $user, $guestContext);
        }

        return $gameVersion;
    }
}
