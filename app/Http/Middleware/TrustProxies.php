<?php

namespace App\Http\Middleware;

use App\Service\Cloudflare\CloudflareServiceInterface;
use Closure;
use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;
use Override;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class TrustProxies extends Middleware
{
    /**
     * The Swoole service puts an nginx in the same container in front of Octane, so its peer is loopback. Only that
     * nginx can connect from there.
     *
     * @var array<int, string>
     */
    private const array LOOPBACK_PROXIES = ['127.0.0.1', '::1'];

    /** @var array<int, string>|string|null */
    protected $proxies;

    /**
     * X-Forwarded-Host is deliberately absent. Neither CloudFlare nor the ALB sends an
     * authoritative forwarded host - Symfony's own HEADER_X_FORWARDED_AWS_ELB preset omits it for
     * that reason - so the header arrives exactly as the client sent it. Trusting it would let a
     * request that reaches the internet-facing ALB directly set getHost() to any domain, poisoning
     * every generated absolute URL (password reset links, the guest login redirect) with no host
     * allowlist to catch it.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    public function __construct(private readonly CloudflareServiceInterface $cloudflareService)
    {
    }

    /**
     * Requests arrive as visitor -> CloudFlare -> ALB -> here, and the ALB runs with
     * routing.http.xff_header_processing.mode=append, so what lands is
     * `X-Forwarded-For: <visitor>, <cloudflare edge>` with the ALB as the connecting peer.
     *
     * The ALB has to be trusted along with CloudFlare: an untrusted peer stops Symfony from reading the
     * forwarded headers at all, and $request->ip() then returns the load balancer's own ENI for every
     * request - collapsing every anonymous visitor into one bucket for rate limiting and IP
     * bans (#4536).
     */
    #[Override]
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction()) {
            // Prefer caching inside the service so this isn’t fetched every request.
            // https://khalilst.medium.com/get-real-client-ip-behind-cloudflare-in-laravel-189cb89059ff
            $cloudflareRanges = $this->cloudflareService->getIpRanges();

            /** @var array<int, string> $vpcCidrs */
            $vpcCidrs = config('keystoneguru.trusted_proxies.vpc_cidrs');
            $ownPeers = array_merge($vpcCidrs, self::LOOPBACK_PROXIES);

            $this->proxies = array_merge($cloudflareRanges, $ownPeers);

            $visitorIpAddress = $this->getCloudflareConnectingIp($request, $cloudflareRanges)
                ?? $this->getForwardedVisitorIp($request, $cloudflareRanges, $ownPeers);

            // Symfony returns the address of a chain of one as the visitor, also when it lies in a trusted range
            if ($visitorIpAddress !== null) {
                $request->headers->set('X-Forwarded-For', $visitorIpAddress);
            }
        } else {
            $this->proxies = null; // no trusted proxies locally
        }

        return parent::handle($request, $next);
    }

    /**
     * CloudFlare sends the real visitor IP in the CF-Connecting-IP header on every proxied request.
     *
     * The peer is checked against CloudFlare's ranges specifically rather than against the full
     * trusted-proxy list. The load balancer is also a trusted proxy, but it is internet-facing and
     * reachable without going through CloudFlare at all, so honouring a client-settable header on
     * that hop would let anyone reaching the origin directly claim any IP they like. Behind the ALB
     * this check therefore never passes, and the X-Forwarded-For chain resolves the visitor instead.
     *
     * @param array<int, string> $cloudflareRanges
     */
    private function getCloudflareConnectingIp(Request $request, array $cloudflareRanges): ?string
    {
        if (!IpUtils::checkIp((string)$request->server->get('REMOTE_ADDR', ''), $cloudflareRanges)) {
            return null;
        }

        return $this->parseIpAddress((string)$request->headers->get('CF-Connecting-IP', ''));
    }

    /**
     * Every hop appends the peer that connected to it, so the chain is read from the right: our own peers, then one
     * CloudFlare edge, then the visitor that connected to that edge - whichever range the visitor's address is in.
     * Without an edge the first address that is not ours is the client. Anything further left is the client's own claim.
     *
     * @param  array<int, string> $cloudflareRanges
     * @param  array<int, string> $ownPeers
     * @return string|null        The address of the furthest hop that is known; null when not even the peer is
     */
    private function getForwardedVisitorIp(Request $request, array $cloudflareRanges, array $ownPeers): ?string
    {
        $hops   = explode(',', implode(',', $request->headers->all('X-Forwarded-For')));
        $hops[] = (string)$request->server->get('REMOTE_ADDR', '');

        $visitorIpAddress = null;
        $isBehindEdge     = false;

        foreach (array_reverse($hops) as $hop) {
            $ipAddress = $this->parseIpAddress($hop);
            // A hop that hides its address does not vouch for what is on its left either
            if ($ipAddress === null) {
                break;
            }

            $visitorIpAddress = $ipAddress;

            if ($isBehindEdge) {
                break;
            }

            if (IpUtils::checkIp($ipAddress, $ownPeers)) {
                continue;
            }

            if (!IpUtils::checkIp($ipAddress, $cloudflareRanges)) {
                break;
            }

            $isBehindEdge = true;
        }

        return $visitorIpAddress;
    }

    /**
     * A hop may carry a port: `203.0.113.7:4711` or `[2001:db8::7]:4711`.
     */
    private function parseIpAddress(string $hop): ?string
    {
        $ipAddress = trim($hop);

        if (preg_match('/^\[([^\]]+)\](?::\d+)?$/D', $ipAddress, $matches) === 1
            || preg_match('/^([\d.]+):\d+$/D', $ipAddress, $matches) === 1) {
            $ipAddress = $matches[1];
        }

        return filter_var($ipAddress, FILTER_VALIDATE_IP) === false ? null : $ipAddress;
    }
}
