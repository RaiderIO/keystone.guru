<?php

namespace App\Service\BattleNet\Dtos;

/** How linking a Battle.net account ended. Only Linked changes anything. */
enum AccountLinkOutcome
{
    case Linked;

    /** The user did not allow reading their characters */
    case ScopeMissing;

    /** A region only answers once the user has logged out of Battle.net and back in */
    case NeedsRelog;

    /** A region could not be read, so the list of characters would be incomplete */
    case RegionFailed;

    /** Battle.net returned characters, but none of them could be read */
    case CharactersUnreadable;
}
