<?php

namespace App\Service\BattleNet\Dtos;

use App\Service\BattleNet\BattleNetOAuthServiceInterface;
use SensitiveParameter;

/**
 * What a user granted on Battle.net. The access token is only here to read their characters right away: never store it,
 * log it or put it in the session.
 */
readonly class BattleNetGrant
{
    /**
     * @param int          $accountId Blizzard's account id
     * @param list<string> $scopes    The scopes Blizzard granted, which can be fewer than were asked for
     */
    public function __construct(
        #[SensitiveParameter]
        public string $accessToken,
        public int    $accountId,
        public string $battletag,
        public array  $scopes,
    ) {
    }

    public function mayReadCharacters(): bool
    {
        return in_array(BattleNetOAuthServiceInterface::SCOPE_WOW_PROFILE, $this->scopes, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'accountId' => $this->accountId,
            'scopes'    => $this->scopes,
        ];
    }
}
