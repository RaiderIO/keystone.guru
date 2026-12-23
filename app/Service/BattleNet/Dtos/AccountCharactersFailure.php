<?php

namespace App\Service\BattleNet\Dtos;

/** Why the characters of one region could not be read. */
enum AccountCharactersFailure: string
{
    /** The account profile cannot be read in this region at all, so no request was made */
    case RegionNotSupported = 'region_not_supported';

    /** Blizzard refuses the profile until the user has logged out of Battle.net and back in (403) */
    case NeedsRelog = 'needs_relog';

    /** The access token expired or was revoked (401): the user has to authorize again */
    case TokenRejected = 'token_rejected';

    /** Too many requests per second (429) */
    case RateLimited = 'rate_limited';

    /** Blizzard's API is having problems (5xx) */
    case ServerError = 'server_error';

    /** Blizzard did not answer in time, or could not be reached */
    case ConnectionFailed = 'connection_failed';

    /** A successful response that is not an account profile, or any other status */
    case UnexpectedResponse = 'unexpected_response';
}
