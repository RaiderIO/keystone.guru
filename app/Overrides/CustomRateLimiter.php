<?php

namespace App\Overrides;

use Illuminate\Cache\RateLimiter as BaseRateLimiter;
use Override;

class CustomRateLimiter extends BaseRateLimiter
{
    #[Override]
    public function cleanRateLimiterKey($key): string
    {
        // Add a custom prefix specifically for rate limiter keys
        $prefix = 'rate-limiter:';

        return $prefix . parent::cleanRateLimiterKey($key);
    }
}
