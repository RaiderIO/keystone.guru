<?php

namespace App\Http\View;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Creator\Enums\CreatorDirectorySort;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Str;

/**
 * Names the one address a page has, on the host of APP_URL, whatever address it was requested under.
 *
 * A page with a wrong canonical address disappears from search engines, so a query parameter this class does not know
 * stays in the address. Add a parameter to one of the lists below only when the page is the same page without it.
 */
readonly class CanonicalUrlBuilder
{
    /** Pages that are personal, hold a one-time code in their address, or exist only to be rendered to an image. */
    private const array ROUTES_WITHOUT_CANONICAL_URL = [
        'dungeonroute.edit',
        'dungeonroute.edit.*',
        'dungeonroute.preview',
        'passport.*',
        'password.reset',
        'team.invite',
    ];

    private const array EMBED_ROUTES = [
        '*.embed',
        '*.embed.*',
    ];

    /** How the site that embeds a page wants it to look. The language, the floors as one map and filters are not here. */
    private const array EMBED_STYLING_QUERY_PARAMETERS = [
        'defaultZoom',
        'headerBackgroundColor',
        'mapBackgroundColor',
        'pullsDefaultState',
        'pullsHideOnMove',
        'show*',
        'style',
    ];

    /** Added to links by the sites and mail programs that point at us. */
    private const array TRACKING_QUERY_PARAMETERS = [
        'utm_*',
        '__cf_*',
        '_ga',
        '_gl',
        'dclid',
        'fbclid',
        'gad_source',
        'gbraid',
        'gclid',
        'gclsrc',
        'igshid',
        'li_fat_id',
        'mc_cid',
        'mc_eid',
        'msclkid',
        'ref',
        'ref_src',
        'ref_url',
        'srsltid',
        'ttclid',
        'twclid',
        'wbraid',
        'yclid',
    ];

    /** Where the visitor came from or is looking at, on a page that is the same page without it. */
    private const array STATE_QUERY_PARAMETERS = [
        // Where to go after logging in
        'redirect',
        // The position of the map
        'lat',
        'lng',
        'z',
        // The routes a visitor hid on the comparison
        'hidden',
        // The access token of a heatmap, and the secret of a preview
        'token',
        'secret',
        // The page size of the route search, which the page ignores
        'limit',
    ];

    /** The value a parameter has when it is left out. */
    private const array DEFAULT_QUERY_PARAMETERS = [
        'page'   => '1',
        'offset' => '0',
        'sort'   => CreatorDirectorySort::ActiveThisSeason->value,
    ];

    public function __construct(
        private UrlGenerator $urlGenerator,
    ) {
    }

    /**
     * @return string|null Null when the page should not name an address.
     */
    public function getCanonicalUrl(Request $request): ?string
    {
        $route = $request->route();
        if (!$route instanceof Route || !$this->hasCanonicalUrl($request, $route)) {
            return null;
        }

        $queryString = $this->getQueryString($request, $route);

        return $this->toCanonicalHost(sprintf(
            '%s%s',
            $this->getPath($route),
            $queryString === '' ? '' : sprintf('?%s', $queryString),
        ));
    }

    /**
     * The address to share a page under, which every page has.
     */
    public function getShareUrl(Request $request): string
    {
        return $this->getCanonicalUrl($request) ?? $this->getRequestedUrl($request);
    }

    /**
     * The address as it was requested, without its query, which says nothing the visitor did not already know.
     */
    public function getRequestedUrl(Request $request): string
    {
        return $this->toCanonicalHost($request->getPathInfo());
    }

    private function hasCanonicalUrl(Request $request, Route $route): bool
    {
        return in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true) &&
            !$route->isFallback &&
            !$route->named(...self::ROUTES_WITHOUT_CANONICAL_URL) &&
            !$this->requiresLogin($route);
    }

    private function requiresLogin(Route $route): bool
    {
        return array_any(
            $route->gatherMiddleware(),
            static fn(mixed $middleware): bool => is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:')),
        );
    }

    /**
     * The path as the site itself links to it: from the route and its models, not from what was requested. The database
     * matches slugs case-insensitively, so `/user/NAME` and `/user/name` are the same page.
     */
    private function getPath(Route $route): string
    {
        $parameters   = array_intersect_key($route->parametersWithoutNulls(), array_flip($route->parameterNames()));
        $dungeon      = $parameters['dungeon'] ?? null;
        $dungeonRoute = $parameters['dungeonroute'] ?? null;

        // A route is found by its key alone, so its page also opens under the name of any other dungeon
        if ($dungeon instanceof Dungeon && $dungeonRoute instanceof DungeonRoute && $dungeonRoute->dungeon_id !== $dungeon->id) {
            $parameters['dungeon'] = $dungeonRoute->dungeon;
        }

        // An embed opens under any title, also one the route had before
        if (isset($parameters['title']) && $dungeonRoute instanceof DungeonRoute) {
            $parameters['title'] = $dungeonRoute->getTitleSlug();
        }

        return $this->urlGenerator->toRoute($route, $parameters, false);
    }

    private function getQueryString(Request $request, Route $route): string
    {
        $ignoredParameters = [
            ...self::TRACKING_QUERY_PARAMETERS,
            ...self::STATE_QUERY_PARAMETERS,
            ...($route->named(...self::EMBED_ROUTES) ? self::EMBED_STYLING_QUERY_PARAMETERS : []),
        ];

        $queryParameters = array_filter(
            $request->query->all(),
            static fn(mixed $value, int|string $name): bool => $value !== null && $value !== '' &&
                !Str::is($ignoredParameters, (string)$name) &&
                $value !== (self::DEFAULT_QUERY_PARAMETERS[$name] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );
        ksort($queryParameters);

        return http_build_query($queryParameters, encoding_type: PHP_QUERY_RFC3986);
    }

    private function toCanonicalHost(string $uri): string
    {
        return sprintf('%s/%s', rtrim((string)config('app.url'), '/'), ltrim($uri, '/'));
    }
}
