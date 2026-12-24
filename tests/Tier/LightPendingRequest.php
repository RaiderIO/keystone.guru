<?php

namespace Tests\Tier;

use Illuminate\Http\Client\PendingRequest;

final class LightPendingRequest extends PendingRequest
{
    /**
     * Only asked for a request no Http::fake() stub answered, pooled requests included.
     *
     * @param string $url
     */
    #[\Override]
    public function isAllowedRequestUrl($url): bool
    {
        // False only when the test itself called preventStrayRequests(), which has its own exception
        if (parent::isAllowedRequestUrl($url)) {
            throw NeedsFullApplicationException::refuse(sprintf('the network (%s, not answered by Http::fake())', $url));
        }

        return false;
    }
}
