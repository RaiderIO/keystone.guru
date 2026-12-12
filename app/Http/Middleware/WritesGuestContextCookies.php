<?php

namespace App\Http\Middleware;

use App\Service\Cookies\GuestContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes the guest context cookies that changed while handling the request onto the response. Runs as global
 * middleware, outside EncryptCookies, so the cookies stay readable by the front-end as they always were.
 */
class WritesGuestContextCookies
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (!app()->resolved(GuestContext::class)) {
            return $response;
        }

        foreach (app(GuestContext::class)->getChangedCookies() as $name => $value) {
            $response->headers->setCookie(Cookie::create(
                $name,
                $value,
                0,
                '/',
                null,
                config('app.env') !== 'local',
                false,
                false,
                null,
            ));
        }

        return $response;
    }
}
