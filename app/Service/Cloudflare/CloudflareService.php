<?php

namespace App\Service\Cloudflare;

use App\Service\Cache\CacheServiceInterface;
use App\Service\Cloudflare\Logging\CloudflareServiceLoggingInterface;
use App\Service\Traits\Curl;
use Psr\SimpleCache\InvalidArgumentException;
use RedisException;
use RuntimeException;

/**
 * https://www.cloudflare.com/ips/
 */
class CloudflareService implements CloudflareServiceInterface
{
    use Curl;

    private const string CLOUDFLARE_BASE_URL = 'https://cloudflare.com';

    /**
     * getIpRanges() runs inline in TrustProxies on every production request on a cache miss, so this
     * fetch must fail fast rather than sit on the Curl trait's 120s default and pile up requests (#3914).
     */
    private const int FETCH_TIMEOUT_SECONDS = 5;

    private const int PUBLISHED_TTL_SECONDS = 86400;

    /** How long the configured ranges stand in for the published ones before the next attempt to fetch those. */
    private const int FALLBACK_TTL_SECONDS = 300;

    public function __construct(
        private readonly CacheServiceInterface             $cacheService,
        private readonly CloudflareServiceLoggingInterface $log,
    ) {
    }

    /**
     * @return array<int, mixed>
     */
    public function getIpRanges(bool $useCache = true): array
    {
        return array_merge($this->getIpRangesV4($useCache), $this->getIpRangesV6($useCache));
    }

    /**
     * @return array<int, mixed>
     */
    public function getIpRangesV4(bool $useCache = true): array
    {
        /** @var array<int, string> $fallbackIpRanges */
        $fallbackIpRanges = config('keystoneguru.trusted_proxies.cloudflare_fallback_ranges.v4');

        return $this->resolveIpRanges($useCache, 'v4', FILTER_FLAG_IPV4, $fallbackIpRanges);
    }

    /**
     * @return array<int, mixed>
     */
    public function getIpRangesV6(bool $useCache = true): array
    {
        /** @var array<int, string> $fallbackIpRanges */
        $fallbackIpRanges = config('keystoneguru.trusted_proxies.cloudflare_fallback_ranges.v6');

        return $this->resolveIpRanges($useCache, 'v6', FILTER_FLAG_IPV6, $fallbackIpRanges);
    }

    /**
     * @param  string            $version          The list to resolve, as Cloudflare names it in the URL: v4 or v6
     * @param  int               $addressFamily    FILTER_FLAG_IPV4 or FILTER_FLAG_IPV6
     * @param  array<int, mixed> $fallbackIpRanges
     * @return array<int, mixed>
     */
    private function resolveIpRanges(bool $useCache, string $version, int $addressFamily, array $fallbackIpRanges): array
    {
        $url = sprintf('%s/ips-%s', self::CLOUDFLARE_BASE_URL, $version);

        if (!$useCache) {
            return $this->fetchIpRanges($url, $addressFamily) ?: $fallbackIpRanges;
        }

        // Not `cloudflare:ip-ranges-<version>`: entries under that key have no expiry
        $cacheKey       = sprintf('cloudflare:ip-ranges:%s', $version);
        $cachedIpRanges = $this->cacheService->get($cacheKey);
        if (is_array($cachedIpRanges) && $cachedIpRanges !== []) {
            return $cachedIpRanges;
        }

        // Stored ahead of the fetch: requests that arrive during it use the fallback instead of waiting for a fetch
        // too, and without a working cache every request would fetch
        if (!$this->cacheIpRanges($cacheKey, $fallbackIpRanges, self::FALLBACK_TTL_SECONDS)) {
            return $fallbackIpRanges;
        }

        $ipRanges = $this->fetchIpRanges($url, $addressFamily);
        if ($ipRanges === []) {
            return $fallbackIpRanges;
        }

        $this->cacheIpRanges($cacheKey, $ipRanges, self::PUBLISHED_TTL_SECONDS);

        return $ipRanges;
    }

    /**
     * @param array<int, mixed> $ipRanges
     */
    private function cacheIpRanges(string $cacheKey, array $ipRanges, int $ttlSeconds): bool
    {
        try {
            return $this->cacheService->set($cacheKey, $ipRanges, $ttlSeconds);
        } catch (InvalidArgumentException|RedisException $e) {
            $this->log->getIpRangesCacheFailed(key: $cacheKey, e: $e);

            return false;
        }
    }

    /**
     * @param  int                $addressFamily FILTER_FLAG_IPV4 or FILTER_FLAG_IPV6
     * @return array<int, string> Empty when the published list could not be fetched
     */
    private function fetchIpRanges(string $url, int $addressFamily): array
    {
        try {
            $response = $this->curlGet($url, [
                CURLOPT_CONNECTTIMEOUT => self::FETCH_TIMEOUT_SECONDS,
                CURLOPT_TIMEOUT        => self::FETCH_TIMEOUT_SECONDS,
                // An error status has no body then, which curlGet() throws on
                CURLOPT_FAILONERROR => true,
            ]);
        } catch (RuntimeException $e) {
            $this->log->getIpRangesFetchFailed(url: $url, e: $e);

            return [];
        }

        $ipRanges = $this->validateIpAddressRanges($response, $addressFamily);
        if ($ipRanges === []) {
            $this->log->getIpRangesNoValidRanges(url: $url);
        }

        return $ipRanges;
    }

    /**
     * @param  int                $addressFamily FILTER_FLAG_IPV4 or FILTER_FLAG_IPV6; a range of the other family is rejected
     * @return array<int, string>
     */
    private function validateIpAddressRanges(string $ipAddresses, int $addressFamily): array
    {
        $result  = [];
        $invalid = [];

        // Comes from the internet - so don't use PHP_EOL, filter to remove empty lines
        $ipRanges = array_filter(explode("\n", $ipAddresses));

        foreach ($ipRanges as $ipRange) {
            if ($this->validateCidr($ipRange, $addressFamily)) {
                $result[] = $ipRange;
            } else {
                $invalid[] = $ipRange;
            }
        }

        // An answer without a single range is another document, which would be logged line by line
        if ($result !== []) {
            foreach ($invalid as $ipRange) {
                $this->log->getIpRangesInvalidIpAddress(ipAddress: $ipRange);
            }
        }

        return $result;
    }

    /**
     * https://gist.github.com/pavinjosdev/cb1d636ea9dc2bd201d54107d10650c5
     *
     * @param int $addressFamily FILTER_FLAG_IPV4 or FILTER_FLAG_IPV6
     */
    private function validateCidr(string $cidr, int $addressFamily): bool
    {
        $parts = explode('/', $cidr);
        if (count($parts) != 2) {
            return false;
        }

        $ip      = $parts[0];
        $netmask = $parts[1];

        if (!preg_match("/^\d+$/", $netmask)) {
            return false;
        }

        $netmask = intval($parts[1]);

        if ($netmask < 0) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, $addressFamily) === false) {
            return false;
        }

        return $netmask <= ($addressFamily === FILTER_FLAG_IPV4 ? 32 : 128);
    }
}
