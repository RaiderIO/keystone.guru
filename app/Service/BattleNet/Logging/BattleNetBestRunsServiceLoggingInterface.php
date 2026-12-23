<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void refreshBestRunsStart(int|null $userId, int $afterCharacterId, int $pauses)
 * @method void refreshBestRunsUnmappedSeason(int $seasonId)
 * @method void refreshBestRunsUnmappedDungeon(int $seasonId, int $challengeModeId)
 * @method void refreshBestRunsRegionUnavailable(string $region, string $failure)
 * @method void refreshBestRunsCharactersFailed(int $failed)
 * @method void refreshBestRunsPaused(int $seconds)
 * @method void refreshBestRunsGaveUp(int $pauses)
 * @method void refreshBestRunsEnd(int $refreshed, int $failed, int $skipped)
 */
#[LogEvent('refreshBestRunsStart', Level::Info)]
#[LogEvent('refreshBestRunsUnmappedSeason', Level::Warning)]
#[LogEvent('refreshBestRunsUnmappedDungeon', Level::Warning)]
#[LogEvent('refreshBestRunsRegionUnavailable', Level::Warning)]
#[LogEvent('refreshBestRunsCharactersFailed', Level::Warning)]
#[LogEvent('refreshBestRunsPaused', Level::Warning)]
#[LogEvent('refreshBestRunsGaveUp', Level::Error)]
#[LogEvent('refreshBestRunsEnd', Level::Info)]
interface BattleNetBestRunsServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
