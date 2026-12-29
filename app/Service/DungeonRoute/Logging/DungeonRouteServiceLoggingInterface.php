<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void updatePopularityStart()
 * @method void updatePopularityEnd(int $updatedRouteCount, int $resetRouteCount)
 * @method void updateRatingStart()
 * @method void updateRatingEnd(int $updatedRouteCount)
 * @method void refreshOutdatedThumbnailsStart()
 * @method void refreshOutdatedThumbnailsEnd(int $queuedRouteCount, bool $sendResult)
 * @method void deleteOutdatedDungeonRoutesStart()
 * @method void deleteOutdatedDungeonRouteException(int $dungeonRouteId, \Exception $ex)
 * @method void deleteOutdatedDungeonRoutesEnd(int $deletedRouteCount)
 * @method void touchRoutesForTeamStart(int $teamId)
 * @method void touchRoutesForTeamEnd(int $teamId, int $updatedRouteCount)
 * @method void publishScheduledDungeonRoutesStart()
 * @method void publishScheduledDungeonRoutesEnd(int $publishedCount)
 * @method void publishScheduledDungeonRouteSkippedSchedulerNotAllowed(int $dungeonRouteId, int $scheduledPublishId, ?int $userId)
 * @method void publishScheduledDungeonRouteSkippedNoPatreon(int $dungeonRouteId, int $scheduledPublishId)
 * @method void publishScheduledDungeonRouteSkippedInactiveDungeon(int $dungeonRouteId, int $dungeonId, int $scheduledPublishId)
 * @method void publishScheduledDungeonRouteSkippedUpgradeDraft(int $dungeonRouteId, int $scheduledPublishId)
 * @method void publishScheduledDungeonRouteSkippedRequiredEnemiesNotKilled(int $dungeonRouteId, int $scheduledPublishId)
 */
#[LogEvent('updatePopularityStart')]
#[LogEvent('updatePopularityEnd')]
#[LogEvent('updateRatingStart')]
#[LogEvent('updateRatingEnd')]
#[LogEvent('refreshOutdatedThumbnailsStart')]
#[LogEvent('refreshOutdatedThumbnailsEnd')]
#[LogEvent('deleteOutdatedDungeonRoutesStart')]
#[LogEvent('deleteOutdatedDungeonRouteException', Level::Error)]
#[LogEvent('deleteOutdatedDungeonRoutesEnd')]
#[LogEvent('touchRoutesForTeamStart')]
#[LogEvent('touchRoutesForTeamEnd')]
#[LogEvent('publishScheduledDungeonRoutesStart')]
#[LogEvent('publishScheduledDungeonRoutesEnd')]
#[LogEvent('publishScheduledDungeonRouteSkippedSchedulerNotAllowed', Level::Warning)]
#[LogEvent('publishScheduledDungeonRouteSkippedNoPatreon', Level::Error)]
#[LogEvent('publishScheduledDungeonRouteSkippedInactiveDungeon', Level::Error)]
#[LogEvent('publishScheduledDungeonRouteSkippedUpgradeDraft', Level::Warning)]
#[LogEvent('publishScheduledDungeonRouteSkippedRequiredEnemiesNotKilled', Level::Error)]
interface DungeonRouteServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
