<?php

namespace App\Service\BattleNet;

interface BattleNetApplicationTokenServiceInterface
{
    /**
     * An access token of the application itself (client credentials), which reads public profiles without any user. It
     * is kept in the cache, encrypted, for as long as Blizzard says it is valid.
     *
     * @return string|null Null when the application has no credentials or Blizzard gives no token; the reason is logged.
     */
    public function getToken(): ?string;

    /** Drops the cached token, for when Blizzard rejects it before it expires. */
    public function forgetToken(): void;
}
