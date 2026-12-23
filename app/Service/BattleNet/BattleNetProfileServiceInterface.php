<?php

namespace App\Service\BattleNet;

use App\Models\GameServerRegion;
use App\Models\UserCharacter;
use App\Service\BattleNet\Dtos\AccountCharactersResult;
use App\Service\BattleNet\Dtos\CharacterTimedRunsResult;
use SensitiveParameter;

interface BattleNetProfileServiceInterface
{
    /**
     * The GameServerRegion::BATTLE_NET_REGIONS whose account profile can be read. China is a separate Battle.net
     * account partition, and Blizzard's API reference lists the account profile as unavailable there.
     *
     * @var list<string>
     */
    public const array ACCOUNT_PROFILE_REGIONS = [
        GameServerRegion::AMERICAS,
        GameServerRegion::EUROPE,
        GameServerRegion::TAIWAN,
        GameServerRegion::KOREA,
    ];

    /**
     * Reads the World of Warcraft characters of a Battle.net account, in every given region.
     *
     * Never throws for a region that fails: it is reported in the result, next to the characters of the others. A
     * character that cannot be read is reported as skipped.
     *
     * @param string        $accessToken A user's access token with the wow.profile scope; it is not stored or logged.
     * @param array<string> $regions     GameServerRegion keys. A region outside ACCOUNT_PROFILE_REGIONS is reported as failed without a request.
     */
    public function getAccountCharacters(#[SensitiveParameter] string $accessToken, array $regions): AccountCharactersResult;

    /**
     * Reads the best run a character completed within the time limit, for every dungeon of one season.
     *
     * Never throws: a failure is in the result. Asks for the character by name, as Blizzard has no other way, and leaves
     * out runs that Blizzard's character id is not on.
     *
     * @param int    $blizzardSeasonId One of Season::BLIZZARD_SEASON_IDS
     * @param string $accessToken      The application's own token; it is not stored or logged.
     */
    public function getCharacterTimedRuns(
        UserCharacter $userCharacter,
        int           $blizzardSeasonId,
        #[SensitiveParameter]
        string        $accessToken,
    ): CharacterTimedRunsResult;
}
