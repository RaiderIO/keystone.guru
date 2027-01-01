<?php

namespace App\Service\Cache\Traits;

use Closure;
use Illuminate\Support\Facades\Cache;

trait RemembersToFile
{
    /**
     * @template T
     * @param  Closure(): T $compute
     * @return T
     */
    private function rememberLocal(string $key, int $ttl, Closure $compute, bool $cacheEnabled = true): mixed
    {
        if (!$cacheEnabled || config('app.env') === 'local') {
            return $compute();
        }

        // Use a local cache store to avoid issues with file names
        // This is useful for temporary or development purposes
        return Cache::store('tmp_file')->remember($this->getLocalKey($key), $ttl, $compute);
    }

    private function forgetLocal(string $key): void
    {
        Cache::store('tmp_file')->forget($this->getLocalKey($key));
    }

    private function getLocalKey(string $key): string
    {
        // The key is prefixed with "local:" to avoid filename issues
        return sprintf('local:%s', $key);
    }
}
