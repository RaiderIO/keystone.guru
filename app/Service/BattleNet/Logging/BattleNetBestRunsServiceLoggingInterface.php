<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void refreshBestRunsStart(int|null $userId, int $startedAt, int $pauses)
 * @method void refreshBestRunsUnmappedSeason(int $seasonId)
 * @method void refreshBestRunsUnmappedDungeon(int $seasonId, int $challengeModeId)
 * @method void refreshBestRunsRegionBlocked(string $region, string $failure)
 * @method void refreshBestRunsPaused(int $seconds)
 * @method void refreshBestRunsPassFinished(array<string, int> $counts, bool $gaveUp)
 * @method void refreshBestRunsPassIncomplete(array<string, int> $counts, bool $gaveUp)
 * @method void refreshBestRunsPassUnusable(array<string, int> $counts, bool $gaveUp)
 * @method void refreshBestRunsEnd()
 */
#[LogEvent('refreshBestRunsStart', Level::Info)]
#[LogEvent('refreshBestRunsUnmappedSeason', Level::Warning)]
#[LogEvent('refreshBestRunsUnmappedDungeon', Level::Warning)]
#[LogEvent('refreshBestRunsRegionBlocked', Level::Notice)]
#[LogEvent('refreshBestRunsPaused', Level::Notice)]
#[LogEvent('refreshBestRunsPassFinished', Level::Info)]
#[LogEvent('refreshBestRunsPassIncomplete', Level::Warning)]
#[LogEvent('refreshBestRunsPassUnusable', Level::Error)]
#[LogEvent('refreshBestRunsEnd', Level::Info)]
interface BattleNetBestRunsServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
