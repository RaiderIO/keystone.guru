<?php

namespace App\Service\RaiderIO\Enums;

/**
 * Why Raider.IO's combat log segments endpoint yielded nothing usable for a run.
 */
enum CombatLogSegmentsUnavailableReason: string
{
    /** A 404 for a run Raider.IO has no logged run, source or segment for (yet). */
    case NotUploadedYet = 'not_uploaded_yet';

    /** A 5xx, a transport failure, a body that isn't the expected JSON, or any 404 not listed above (e.g. hapi's route-not-found). */
    case UpstreamError = 'upstream_error';

    /** A 401 or 403: our access key or its application was refused. */
    case AccessDenied = 'access_denied';

    /** A 200 whose segment list is empty - Raider.IO drops the segments it flagged as errored. */
    case EmptySegments = 'empty_segments';

    /**
     * Whether a later attempt at the same run may succeed where this one did not.
     */
    public function isTransient(): bool
    {
        return match ($this) {
            self::UpstreamError, self::AccessDenied   => true,
            self::NotUploadedYet, self::EmptySegments => false,
        };
    }
}
