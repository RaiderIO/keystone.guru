<?php

namespace App\Service\BattleNet\Dtos;

/**
 * One pass over the linked characters, handed from one queued batch to the next: whose characters, since when, and what
 * came of it so far.
 */
class BestRunsPass
{
    /**
     * @param int|null $userId    Only this user's characters, null for everyone's
     * @param int      $startedAt Unix time. A pass tries every character once: the ones not tried since then are left.
     */
    public function __construct(
        public readonly ?int $userId,
        public readonly int  $startedAt,

        /** How many times in a row it had to wait for Blizzard without reading a character in between */
        public int           $pauses = 0,

        /** Characters that Blizzard answered for, also when it has no runs of them */
        public int           $answered = 0,

        /** Characters of which at least one season got no answer that can be read */
        public int           $failed = 0,

        /** Characters that Blizzard was not asked about: the feature is off for the user, or no season is known */
        public int           $skipped = 0,

        /** Characters with a timed run we could store, whether or not it was higher than the stored one */
        public int           $usable = 0,

        /** Characters that Blizzard lists runs of, or that it answered for, but nothing of it could be used */
        public int           $unusable = 0,
    ) {
    }

    public static function forEveryone(): self
    {
        return new self(null, now()->getTimestamp());
    }

    public static function forUser(int $userId): self
    {
        return new self($userId, now()->getTimestamp());
    }
}
