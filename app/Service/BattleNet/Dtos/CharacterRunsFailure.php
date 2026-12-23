<?php

namespace App\Service\BattleNet\Dtos;

/** Why the runs of one character could not be read. None of these says that the character has no runs. */
enum CharacterRunsFailure: string
{
    /** Blizzard has no such profile (404): no key in this season, or the character has another name or realm by now, or is hidden */
    case NotFound = 'not_found';

    /** The runs are of another character, which has this name by now */
    case OtherCharacter = 'other_character';

    /** The application's access token expired or was revoked (401) */
    case TokenRejected = 'token_rejected';

    /** Too many requests (429) */
    case RateLimited = 'rate_limited';

    /** Blizzard's API is having problems (5xx) */
    case ServerError = 'server_error';

    /** Blizzard did not answer in time, or could not be reached */
    case ConnectionFailed = 'connection_failed';

    /** A successful response that is not a Mythic Keystone season profile */
    case UnreadableAnswer = 'unreadable_answer';

    /** Any other status */
    case UnexpectedStatus = 'unexpected_status';

    /** Whether Blizzard did answer, so that asking again before the next daily refresh brings nothing new. */
    public function isAnswer(): bool
    {
        return $this === self::NotFound || $this === self::OtherCharacter;
    }

    /** Whether Blizzard refuses every character for now, not just this one. */
    public function isRefusal(): bool
    {
        return $this === self::TokenRejected || $this === self::RateLimited;
    }
}
