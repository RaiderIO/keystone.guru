<?php

namespace App\Service\RaiderIO\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getHeatmapDataStart(string $url)
 * @method void getHeatmapDataInvalidResponse(string $dungeonName, string $url, ?string $response, ?string $mismatch)
 * @method void getHeatmapDataRequestFailed(string $url, string $message)
 * @method void getHeatmapDataEnd()
 * @method void searchAdvancedRunsStart(string $url)
 * @method void searchAdvancedRunsInvalidResponse(string $url, ?string $response, ?string $mismatch)
 * @method void searchAdvancedRunsEnd(int $count)
 * @method void getCombatLogSegmentsForRunStart(int $runId)
 * @method void getCombatLogSegmentsForRunInvalidResponse(int $runId, string $url, int $httpCode, int $curlErrorNumber, ?string $response, ?string $mismatch)
 * @method void getCombatLogSegmentsForRunAccessDenied(int $runId, string $url, int $httpCode, string $response)
 * @method void getCombatLogSegmentsForRunEmptySegments(int $runId, int $sourceUserId)
 * @method void getCombatLogSegmentsForRunNotYetAvailable(int $runId, string $url, int $httpCode, string $response)
 * @method void getCombatLogSegmentsForRunEnd(int $runId)
 * @method void getCharacterTimedRunsFailed(int $userCharacterId, string $failure, int $httpCode, int $curlErrorNumber, string $message, ?string $mismatch)
 */
#[LogEvent('getHeatmapDataStart')]
// Debug only: invalid responses flood the logs, and the caller throws right after.
#[LogEvent('getHeatmapDataInvalidResponse', Level::Debug)]
#[LogEvent('getHeatmapDataRequestFailed', Level::Warning)]
#[LogEvent('getHeatmapDataEnd')]
#[LogEvent('searchAdvancedRunsStart')]
// A single bad response from Raider.IO - typically a Cloudflare 5xx page - is transient and
// recovers on the next poll, so it is not worth paging over. Kept at warning so it
// is still there in the logs, and counted by CombatLogPollingHealthServiceInterface so
// combatlog:reportpollinghealth can report on the hour's volume at error level instead.
#[LogEvent('searchAdvancedRunsInvalidResponse', Level::Warning)]
#[LogEvent('searchAdvancedRunsEnd')]
#[LogEvent('getCombatLogSegmentsForRunStart')]
// Same reasoning as searchAdvancedRunsInvalidResponse() above: individually transient and
// recovered from on its own, reported on in bulk by combatlog:reportpollinghealth.
#[LogEvent('getCombatLogSegmentsForRunInvalidResponse', Level::Warning)]
#[LogEvent('getCombatLogSegmentsForRunAccessDenied', Level::Warning)]
#[LogEvent('getCombatLogSegmentsForRunEmptySegments', Level::Info)]
// A run's segments simply not having been uploaded to Raider.IO yet is an expected,
// recurring state rather than a broken API integration - logged below error so it
// doesn't page Sentry (the sentry log channel alerts on error level; see config/logging.php).
#[LogEvent('getCombatLogSegmentsForRunNotYetAvailable', Level::Info)]
#[LogEvent('getCombatLogSegmentsForRunEnd')]
// One character of many: UserCharacterBestRunsService reports on the whole pass
#[LogEvent('getCharacterTimedRunsFailed', Level::Info)]
interface RaiderIOApiServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
