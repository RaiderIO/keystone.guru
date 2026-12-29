<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends `/index.php/<path>` to `/<path>`. The front controller answers to both, and a page opened under `/index.php/`
 * gets all of its links under `/index.php/` as well, because the URL generator starts from the base URL of the request.
 */
class RedirectIndexPhp
{
    private const string INDEX_PHP_PREFIX_REGEX = '#^(?:/+index\.php)+(?=[/?]|$)#';

    public function handle(Request $request, Closure $next): Response
    {
        // A 301 turns a POST into a GET without its body, so anything but a read is served where it arrived
        if (!in_array($request->getMethod(), [Request::METHOD_GET, Request::METHOD_HEAD], true)) {
            return $next($request);
        }

        $requestUri = $request->getRequestUri();
        $target     = preg_replace(self::INDEX_PHP_PREFIX_REGEX, '', $requestUri);
        if ($target === null || $target === $requestUri) {
            return $next($request);
        }

        // Built by hand and relative: url() and redirect()->to() would put the /index.php of this request back in front.
        // Browsers read a target that starts with two slashes or backslashes as another host
        return new RedirectResponse(sprintf('/%s', ltrim($target, '/\\')), Response::HTTP_MOVED_PERMANENTLY);
    }
}
