<?php

namespace App\Service\LiveSession\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;
use Throwable;

/**
 * @method void processBufferStart(int $id, string $publicKey)
 * @method void processBufferNoPendingBatches()
 * @method void processBufferPendingBatches(int $count, ?int $highestSequence)
 * @method void processBufferNoConsumableBatches(?string $heldUntil)
 * @method void processBufferUnableToWrite()
 * @method void processBufferCombatSighting(string $eventTimestamp, string $guid, int $id)
 * @method void processBufferSkippedUnparsableLines(int $count, int $firstLineNr, string $firstLine, string $firstMessage)
 * @method void processBufferEnd()
 * @method void writeCombatLogUnableToDecompressCheckpoint()
 * @method void writeCombatLogUnableToDecompressBatch(int $batchId)
 * @method void saveCheckpointUnableToCompress()
 * @method void selectConsumableBatchesHeldBack(int $expectedSequence, int $nextSequence, int $heldCount, string $heldUntil)
 * @method void selectConsumableBatchesSkippedGap(int $expectedSequence, int $nextSequence, int $heldCount)
 * @method void processPlayerPositionsNoLastKnownPlayerPositions()
 * @method void processPlayerPositionsSavedPlayerPosition(int $id, string $playerGuid, string $characterName)
 * @method void processEnemiesBuildFailed(Throwable $throwable)
 * @method void filterRecentlySeenEnemiesStart(int $count, ?string $newestEventTimestamp)
 * @method void filterRecentlySeenEnemiesNewestEventTimestampNull()
 * @method void filterRecentlySeenEnemiesTimedOut(string $guid, ?string $lastSeenAt)
 * @method void filterRecentlySeenEnemiesEnd(int $count)
 */
#[LogEvent('processBufferStart')]
#[LogEvent('processBufferNoPendingBatches', Level::Debug)]
#[LogEvent('processBufferPendingBatches', Level::Debug)]
#[LogEvent('processBufferNoConsumableBatches', Level::Debug)]
#[LogEvent('processBufferUnableToWrite', Level::Error)]
#[LogEvent('processBufferCombatSighting', Level::Info)]
#[LogEvent('processBufferSkippedUnparsableLines', Level::Warning)]
#[LogEvent('processBufferEnd')]
#[LogEvent('writeCombatLogUnableToDecompressCheckpoint', Level::Error)]
#[LogEvent('writeCombatLogUnableToDecompressBatch', Level::Error)]
#[LogEvent('saveCheckpointUnableToCompress', Level::Error)]
#[LogEvent('selectConsumableBatchesHeldBack', Level::Info)]
#[LogEvent('selectConsumableBatchesSkippedGap', Level::Warning)]
#[LogEvent('processPlayerPositionsNoLastKnownPlayerPositions', Level::Debug)]
#[LogEvent('processPlayerPositionsSavedPlayerPosition', Level::Debug)]
#[LogEvent('processEnemiesBuildFailed', Level::Error)]
#[LogEvent('filterRecentlySeenEnemiesStart')]
#[LogEvent('filterRecentlySeenEnemiesNewestEventTimestampNull', Level::Warning)]
#[LogEvent('filterRecentlySeenEnemiesTimedOut', Level::Info)]
#[LogEvent('filterRecentlySeenEnemiesEnd')]
interface LiveSessionBufferProcessingServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
