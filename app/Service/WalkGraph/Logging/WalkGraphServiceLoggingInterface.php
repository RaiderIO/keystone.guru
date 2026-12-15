<?php

namespace App\Service\WalkGraph\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void buildGraphNoRuns(int $uiMapId)
 * @method void buildGraphKeptSeededGraph(int $uiMapId, int $runCount, int $seededRunCount, int $minRuns, int $prunedContributionCount)
 * @method void buildGraphBuilt(int $uiMapId, int $runCount, int $nodeCount, int $edgeCount, int $largestComponentNodeCount, int $prunedContributionCount)
 * @method void calculatePackWalkDistancesTooFewRuns(int $mappingVersionId, int $floorId, ?int $runCount, int $minRuns)
 * @method void calculatePackWalkDistancesCalculated(int $mappingVersionId, int $floorId, int $packCount, int $snappedPackCount, int $pairCount, int $walkedPairCount, int $markerCount, int $snappedMarkerCount, int $packMarkerCount, int $walkedPackMarkerCount, int $markerPairCount, int $walkedMarkerPairCount)
 */
#[LogEvent('buildGraphNoRuns', Level::Debug)]
#[LogEvent('buildGraphKeptSeededGraph', Level::Info)]
#[LogEvent('buildGraphBuilt', Level::Info)]
#[LogEvent('calculatePackWalkDistancesTooFewRuns', Level::Debug)]
#[LogEvent('calculatePackWalkDistancesCalculated', Level::Info)]
interface WalkGraphServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
