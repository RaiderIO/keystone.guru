<?php

namespace App\Service\BattleNet;

use App\Service\BattleNet\Dtos\BattleNetGrant;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Asks a user for permission to read their World of Warcraft characters. Separate from logging in with Battle.net, which
 * asks for no scope and has its own callback.
 */
interface BattleNetOAuthServiceInterface
{
    public const string SCOPE_WOW_PROFILE = 'wow.profile';

    /**
     * @param string $region GameServerRegion::*
     * @param string $state  Comes back on the callback; the caller checks it.
     */
    public function redirectToConsent(string $region, string $state): RedirectResponse;

    /**
     * Trades the code of the callback for what the user granted.
     *
     * Never throws: an exception from here could carry the token.
     *
     * @param string $region The region the user was sent to; a code only works there.
     *
     * @return BattleNetGrant|null Null when Battle.net refused the code or could not be reached.
     */
    public function getGrant(string $region, #[SensitiveParameter] string $code): ?BattleNetGrant;
}
