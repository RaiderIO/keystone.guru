<?php

namespace App\Http\Controllers\Traits;

use App\Http\CrawlerUserAgent;
use App\Models\Interfaces\TracksPageViewInterface;
use Illuminate\Http\Request;
use function Illuminate\Support\defer;

trait TracksPageViews
{
    /**
     * Counts the view of this page once the response is sent, so the visitor does not wait for the writes. A crawler's
     * request is not a view. Neither is a request that redirects: call this only where the page itself is returned.
     */
    protected function trackPageViewAfterResponse(Request $request, TracksPageViewInterface $model, int $source): void
    {
        $user    = $request->user();
        $session = $request->session();

        $sessionId    = $session->getId();
        $isNewSession = !$request->cookies->get($session->getName());
        $userAgent    = $request->userAgent();

        // Laravel's defer(): the global one is Swoole's, which is a fatal error outside a coroutine
        defer(static fn(): bool => !CrawlerUserAgent::matches($userAgent)
            && $model->trackPageView($user, $sessionId, $source, $isNewSession));
    }
}
