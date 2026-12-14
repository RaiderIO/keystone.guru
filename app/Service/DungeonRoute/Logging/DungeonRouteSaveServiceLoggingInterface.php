<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void saveStart(?int $dungeonRouteId, bool $isNew, int $dungeonId)
 * @method void saveFailed(?int $dungeonRouteId)
 * @method void saveTeamAssignmentDenied(?int $dungeonRouteId, ?int $currentTeamId, ?int $requestedTeamId, ?int $userId)
 * @method void saveTemplateCloneStart(int $dungeonRouteId, int $templateRouteId)
 * @method void saveTemplateCloneEnd(int $dungeonRouteId)
 * @method void saveEnd(?int $dungeonRouteId, bool $result)
 * @method void saveTemporaryStart(int $dungeonId)
 * @method void saveTemporarySaveFailed(int $dungeonId)
 * @method void saveTemporaryEnd(string $publicKey, bool $result)
 * @method void cloneRouteStart(int $sourceDungeonRouteId, bool $unpublished)
 * @method void cloneRouteEnd(int $newDungeonRouteId, bool $thumbnailsCopied)
 */
#[LogEvent('saveStart')]
#[LogEvent('saveFailed', Level::Error)]
#[LogEvent('saveTeamAssignmentDenied', Level::Warning)]
#[LogEvent('saveTemplateCloneStart')]
#[LogEvent('saveTemplateCloneEnd')]
#[LogEvent('saveEnd')]
#[LogEvent('saveTemporaryStart')]
#[LogEvent('saveTemporarySaveFailed', Level::Error)]
#[LogEvent('saveTemporaryEnd')]
#[LogEvent('cloneRouteStart')]
#[LogEvent('cloneRouteEnd')]
interface DungeonRouteSaveServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
