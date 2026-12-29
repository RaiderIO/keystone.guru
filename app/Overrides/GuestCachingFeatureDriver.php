<?php

namespace App\Overrides;

use App\Service\Cache\CacheServiceInterface;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Cache;
use Laravel\Pennant\Drivers\DatabaseDriver;
use Override;

/**
 * Pennant's database store, with the values of the null scope (a guest) in the cache: they are the same for every
 * guest, and the site's header asks for some on every page. Every write through Pennant forgets the cached value; an
 * edit of the features table itself shows for guests once the TTL has passed.
 */
class GuestCachingFeatureDriver extends DatabaseDriver
{
    public const string DRIVER = 'guest_caching_database';

    public function __construct(
        DatabaseManager                        $db,
        Dispatcher                             $events,
        Repository                             $config,
        string                                 $name,
        private readonly CacheServiceInterface $cacheService,
    ) {
        parent::__construct($db, $events, $config, $name, []);
    }

    /**
     * @param array<string, array<int, mixed>> $features
     *
     * @return array<string, array<int, mixed>>
     */
    #[Override]
    public function getAll($features): array
    {
        $values       = [];
        $storedScopes = [];
        foreach ($features as $feature => $scopes) {
            // Pennant matches the values to the scopes by position, so every scope keeps its place
            $values[$feature] = array_fill_keys(array_keys($scopes), null);
            foreach ($scopes as $index => $scope) {
                if ($scope === null) {
                    $values[$feature][$index] = $this->get($feature, null);
                } else {
                    $storedScopes[$feature][$index] = $scope;
                }
            }
        }

        return $storedScopes === [] ? $values : array_replace_recursive($values, parent::getAll($storedScopes));
    }

    /**
     * @param string $feature
     */
    #[Override]
    public function get($feature, $scope): mixed
    {
        // Inside a transaction the stored value may still be rolled back
        if ($scope !== null || $this->connection()->transactionLevel() > 0) {
            return parent::get($feature, $scope);
        }

        return $this->cacheService->remember(
            $this->getCacheKey($feature),
            fn(): mixed => parent::get($feature, null),
            config('keystoneguru.cache.guest_feature_value.ttl'),
        );
    }

    /**
     * @param string $feature
     */
    #[Override]
    public function set($feature, $scope, $value): void
    {
        parent::set($feature, $scope, $value);

        $this->forgetGuestValues([$feature]);
    }

    /**
     * @param list<array{feature: string, scope: mixed, value: mixed}> $features
     */
    #[Override]
    public function setAll(array $features): void
    {
        parent::setAll($features);

        $this->forgetGuestValues(array_column($features, 'feature'));
    }

    /**
     * @param string $feature
     */
    #[Override]
    public function setForAllScopes($feature, $value): void
    {
        parent::setForAllScopes($feature, $value);

        $this->forgetGuestValues([$feature]);
    }

    /**
     * @param string $feature
     */
    #[Override]
    public function delete($feature, $scope): void
    {
        parent::delete($feature, $scope);

        $this->forgetGuestValues([$feature]);
    }

    /**
     * @param array<int, string>|null $features Null purges every feature.
     */
    #[Override]
    public function purge($features): void
    {
        $purgedFeatures = $features ?? $this->stored();

        parent::purge($features);

        $this->forgetGuestValues($purgedFeatures);
    }

    /**
     * After the commit, or a guest's request in between would cache the old value again.
     *
     * @param array<int, string> $features
     */
    private function forgetGuestValues(array $features): void
    {
        $this->connection()->afterCommit(function () use ($features): void {
            foreach (array_unique($features) as $feature) {
                Cache::forget($this->getCacheKey($feature));
            }
        });
    }

    private function getCacheKey(string $feature): string
    {
        return sprintf('guest_feature_value:%s', $feature);
    }
}
