<?php

namespace App\Models\Interfaces;

use App\Models\User;

interface TracksPageViewInterface
{
    /**
     * @param User|null $user         The viewer, or null for a guest
     * @param string    $sessionId    The viewer's session ID, which keeps track of guests
     * @param bool      $isNewSession True when this request started the session, so it cannot have viewed anything before
     */
    public function trackPageView(?User $user, string $sessionId, int $source, bool $isNewSession = false): bool;
}
