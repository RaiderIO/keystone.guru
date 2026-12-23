<?php

namespace App\Http\Requests\BattleNet;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * A Battle.net link that was started and waits for its callback. It lives in the session under its own key, so the
 * state of a Battle.net login can never finish a link, or the other way around.
 */
readonly class PendingBattleNetLink
{
    public const string SESSION_KEY = 'battlenet_pending_link';

    private function __construct(
        public string $state,
        public string $region,
        public int    $userId,
    ) {
    }

    /** Replaces a link that was started earlier in this session. */
    public static function start(Session $session, User $user, string $region): self
    {
        $pendingLink = new self(Str::random(40), $region, $user->id);

        $session->put(self::SESSION_KEY, [
            'state'   => $pendingLink->state,
            'region'  => $pendingLink->region,
            'user_id' => $pendingLink->userId,
        ]);

        return $pendingLink;
    }

    /** Takes the pending link out of the session, so its state works once. */
    public static function pull(Session $session): ?self
    {
        $values = $session->pull(self::SESSION_KEY);

        return is_array($values) ? new self($values['state'], $values['region'], $values['user_id']) : null;
    }

    public function isFor(User $user, mixed $state): bool
    {
        return $this->userId === $user->id && is_string($state) && hash_equals($this->state, $state);
    }
}
