<?php

namespace App\Service\EnemyForces\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void diffEnemyForcesStart(string $product, string $build, int $gameVersionId)
 * @method void diffEnemyForcesEnd()
 * @method void diffEnemyForcesUnknownBuild(string $product)
 * @method void diffEnemyForcesNoDungeons(int $gameVersionId)
 * @method void diffEnemyForcesUnresolvedDungeon(int $dungeonId, string $reason)
 * @method void writeEnemyForcesStart(int $dungeonId, int $mappingVersionId)
 * @method void writeEnemyForcesEnd()
 * @method void writeEnemyForcesRequired(int $ourEnemyForcesRequired, int $db2EnemyForcesRequired)
 * @method void writeEnemyForcesUpdateNpc(int $npcId, int $ourEnemyForces, int $db2EnemyForces)
 * @method void writeEnemyForcesCreateNpc(int $npcId, int $db2EnemyForces)
 */
#[LogEvent('diffEnemyForcesStart')]
#[LogEvent('diffEnemyForcesEnd')]
#[LogEvent('diffEnemyForcesUnknownBuild', Level::Error)]
#[LogEvent('diffEnemyForcesNoDungeons', Level::Error)]
#[LogEvent('diffEnemyForcesUnresolvedDungeon', Level::Warning)]
#[LogEvent('writeEnemyForcesStart')]
#[LogEvent('writeEnemyForcesEnd')]
#[LogEvent('writeEnemyForcesRequired', Level::Info)]
#[LogEvent('writeEnemyForcesUpdateNpc', Level::Info)]
#[LogEvent('writeEnemyForcesCreateNpc', Level::Info)]
interface EnemyForcesDb2ServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
