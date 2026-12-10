<?php

namespace App\Service\CombatLog\Enums;

use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;

/**
 * The ways a polled Raider.IO run can fail to yield combat log data. Individually none of these are
 * worth reporting - they are the normal background noise of an upstream API that occasionally 502s
 * and of players uploading logs we cannot parse - so they are counted per hour by
 * CombatLogPollingHealthServiceInterface and only reported on in bulk (#4173).
 */
enum CombatLogPollingFailureReason: string
{
    /** Raider.IO answered the search API with something that isn't a run listing (typically a Cloudflare 5xx page). */
    case SearchApiError = 'search_api_error';

    /** Raider.IO has no logged run, source or segment for a polled run yet. */
    case SegmentsNotUploadedYet = 'segments_not_uploaded_yet';

    /** Raider.IO's segments endpoint answered a polled run with a 5xx, an error page or an unexpected 404. */
    case SegmentsUpstreamError = 'segments_upstream_error';

    /** Raider.IO's segments endpoint refused our access key with a 401 or 403. */
    case SegmentsAccessDenied = 'segments_access_denied';

    /** Raider.IO answered a polled run with an empty segment list: every segment it had was errored. */
    case SegmentsEmpty = 'segments_empty';

    /**
     * A segment failed to download in a way no retry fixes - a body that cannot be decoded, or a 4xx
     * other than an expired or denied signature - so the run was skipped without retrying.
     */
    case SegmentUndownloadable = 'segment_undownloadable';

    /**
     * The job gave up after exhausting its retries. Chiefly a segment that could not be downloaded or
     * wasn't a combat log at all, but also whatever infrastructure blip took the last attempt down.
     */
    case RunFailedAfterRetries = 'run_failed_after_retries';

    /** The combat log downloaded fine, but a line in it could not be parsed. */
    case ParseFailed = 'parse_failed';

    public static function forSegmentsUnavailable(CombatLogSegmentsUnavailableReason $reason): self
    {
        return match ($reason) {
            CombatLogSegmentsUnavailableReason::NotUploadedYet => self::SegmentsNotUploadedYet,
            CombatLogSegmentsUnavailableReason::UpstreamError  => self::SegmentsUpstreamError,
            CombatLogSegmentsUnavailableReason::AccessDenied   => self::SegmentsAccessDenied,
            CombatLogSegmentsUnavailableReason::EmptySegments  => self::SegmentsEmpty,
        };
    }
}
