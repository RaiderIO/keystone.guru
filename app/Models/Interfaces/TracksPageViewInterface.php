<?php

namespace App\Models\Interfaces;

use App\Models\User;

interface TracksPageViewInterface
{
    /**
     * @param User|null $user      The viewer, or null for a guest
     * @param string    $sessionId The viewer's session ID, which keeps track of guests
     */
    public function trackPageView(?User $user, string $sessionId, int $source): bool;
}
