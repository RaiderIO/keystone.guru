<?php

namespace App\Service\MDT\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void parseObjectAfterConversionFloorStillOnFacade(array<string, mixed> $latLngWithFloor)
 * @method void getDetailsStart()
 * @method void getDetailsEnd()
 * @method void getDungeonRouteStart(bool $sandbox, bool $save, bool $importAsThisWeek)
 * @method void getDungeonRouteEnd()
 * @method void setEncodedStringEncodedString(string $encodedString)
 * @method void parseMdtNpcClonesInPullEnemyForcesNotFound(?int $npcId)
 */
#[LogEvent('parseObjectAfterConversionFloorStillOnFacade', Level::Warning)]
#[LogEvent('getDetailsStart')]
#[LogEvent('getDetailsEnd')]
#[LogEvent('getDungeonRouteStart')]
#[LogEvent('getDungeonRouteEnd')]
#[LogEvent('setEncodedStringEncodedString', Level::Debug)]
#[LogEvent('parseMdtNpcClonesInPullEnemyForcesNotFound', Level::Warning)]
interface MDTImportStringServiceLoggingInterface extends MDTBaseServiceLoggingInterface
{
}
