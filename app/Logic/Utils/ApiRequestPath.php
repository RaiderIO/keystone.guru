<?php

namespace App\Logic\Utils;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApiRequestPath
{
    /**
     * Path prefixes that make up the API surface. The exact spelling is load bearing: '/api/' and
     * '/ajax/' carry a trailing slash so that a page like '/api_keys.json' or '/apis/config.js' is
     * NOT considered an API request.
     *
     * @var array<int, string>
     */
    private const array API_PATH_PREFIXES = [
        '/ajax/',
        '/api/',
    ];

    /**
     * Whether $pathInfo targets the API surface - the set of paths that only ever produce a
     * machine-readable (JSON) response and never render a Blade view.
     *
     * @param string $pathInfo The raw, slash-preserving request path as returned by
     *                         {@see Request::getPathInfo()}. Do NOT pass Request::path() or
     *                         Request::decodedPath() - both trim the trailing slash, which makes a
     *                         bare "/api/" request read as "api" and escape detection.
     */
    public static function matches(string $pathInfo): bool
    {
        return Str::startsWith($pathInfo, self::API_PATH_PREFIXES);
    }
}
