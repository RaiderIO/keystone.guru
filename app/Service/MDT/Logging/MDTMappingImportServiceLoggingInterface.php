<?php

namespace App\Service\MDT\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void importMappingVersionFromMDTMappingChanged(?string $mdtMappingHash, string $latestMdtMappingHash)
 * @method void importMappingVersionFromMDTCreateMappingVersion(int $version, int $id)
 * @method void importMappingVersionFromMDTStart(int $dungeonId)
 * @method void importMappingVersionFromMDTDeletePartialMappingVersion(int $version, int $id, \Throwable $throwable)
 * @method void importMappingVersionFromMDTEnd()
 * @method void importMappingVersionFromMDTPendingAcceptance(string $key, int $version)
 * @method void acceptMDTMappingForPendingMappingVersion(string $key, int $version, ?string $mdtMappingHash, string $latestMdtMappingHash)
 * @method void importDungeonMappingVersionFromMDTNoChangeDetected(string $key, ?string $latestMdtMappingHash)
 * @method void importDungeonStart()
 * @method void importDungeonTotalCounts(int $mdtDungeonID, int $normal, int $teeming)
 * @method void importDungeonOK()
 * @method void importDungeonFailed()
 * @method void importDungeonEnd()
 * @method void importNpcsDataFromMDTStart(string $key)
 * @method void importNpcsDataFromMDTIgnoreNpc(int $npcId)
 * @method void importNpcsDataFromMDTNpcNotMarkedForAllDungeons(int $npcId)
 * @method void importNpcsDataFromMDTSaveNpcException(\Exception $exception)
 * @method void importNpcsDataFromMDTNpcsUpdate(int $npcsUpdated, int $npcsInserted, int $npcDungeonsInserted)
 * @method void importNpcsDataFromMDTEnd()
 * @method void importNpcsStart()
 * @method void importNpcsDataFromMDTSaveNewNpc(int $npcId)
 * @method void importNpcsUnableToFindNpc(int $npcId)
 * @method void importNpcsUpdateExistingNpc(int $npcId)
 * @method void importNpcsEnd()
 * @method void importEnemiesStart()
 * @method void importEnemiesSkipIgnoredByNpcEnemy(string $uniqueKey)
 * @method void importEnemiesSkipTeemingEnemy(string $uniqueKey)
 * @method void importEnemiesDistanceTooLargeNotTransferringExistingEnemyLatLng(string $mdtUniqueKey, float $distance)
 * @method void importEnemiesRecoverPropertiesFromExistingEnemy(string $uniqueKey, array<string, mixed> $updatedFields)
 * @method void importEnemiesCannotRecoverPropertiesFromExistingEnemy(string $uniqueKey)
 * @method void importEnemiesCannotRecoverEnemyForcesCheckpoint(string $uniqueKey, int $enemyForcesCheckpointId)
 * @method void importEnemiesDeleteEmptyEnemyForcesCheckpoint(int $enemyForcesCheckpointId, ?string $name)
 * @method void importEnemiesPrunedEmptyEnemyForcesCheckpoints(int $dungeonId, int $count)
 * @method void importEnemiesSaveNewEnemy(int $enemyId)
 * @method void importEnemiesSaveNewEnemyException(\Exception $exception)
 * @method void importEnemiesEnd()
 * @method void importEnemyPacksStart()
 * @method void importEnemyPacksSaveNewEnemyPackOK(int $enemyPackId, int $count)
 * @method void importEnemyPacksCoupleEnemyToPackStart(int $enemyPackId)
 * @method void importEnemyPacksCoupleEnemyToEnemyPack(int $enemyId)
 * @method void importEnemyPacksCoupleEnemyToPackEnd()
 * @method void importEnemyPacksEnd()
 * @method void importEnemyPatrolsStart()
 * @method void importEnemyPatrolsUnableToFindAttachedEnemy(int $mdtCloneIndex, array<int, mixed> $mdtNpcClone, int $npcId, int $mdtId)
 * @method void importEnemyPatrolsEnemyHasPatrol(string $uniqueKey)
 * @method void importEnemyPatrolsFoundPatrolIsEmpty(string $uniqueKey)
 * @method void importEnemyPatrolsFoundExistingEnemyPatrol(int $enemyPatrolId)
 * @method void importEnemyPatrolsSaveNewPolyline(int $polylineId)
 * @method void importEnemyPatrolsSaveNewMdtPolyline(int $polylineId)
 * @method void importEnemyPatrolsSaveNewEnemyPatrol(int $enemyPatrolId)
 * @method void importEnemyPatrolsCoupleEnemyPatrolToPolyline(int $enemyPatrolId, int $polylineId)
 * @method void importEnemyPatrolsCoupleEnemyPatrolToMdtPolyline(int $enemyPatrolId, int $polylineId)
 * @method void importEnemyPatrolsCoupleEnemiesToEnemyPatrol(int $enemyPatrolId)
 * @method void importEnemyPatrolsClonedPatrolWithoutMdtPolyline(?int $newEnemyPatrolId)
 * @method void importEnemyPatrolsEnd()
 * @method void importMappingVersionFromMDTNpcSetReplaced(string $dungeonKey, int $previousNpcCount, int $incomingNpcCount, int $keptPercentage, bool $forceImport)
 * @method void importMapPOIsStart()
 * @method void importMapPOIsMDTHasMapPOIs()
 * @method void importMapPOIsMissingTranslation(string $translationKey)
 * @method void importMapPOIsDeletedClonedGenericItemMapIcons(int $deletedCount)
 * @method void importMapPOIsUnhandledMapPOI(string $mdtMapPOIType, ?int $spellId, ?int $textureFileDataId, int $subLevel)
 * @method void importMapPOIsCreatedNewMapIcon(int $mapIconId, int $floorId, int $mapIconTypeId)
 * @method void importMapPOIsMapIconAlreadyExists(int $mapIconId, array<string, mixed> $latLng, string $mdtMapPOIName)
 * @method void importMapPOIsNewDungeonFloorSwitchMarkerOK(int $dungeonFloorSwitchMarkerId, int $floorId, int $targetFloorId)
 * @method void importMapPOIsHaveExistingFloorSwitchMarkers(int $count)
 * @method void importMapPOIsHaveExistingDungeonStart(array<string, float> $latLng)
 * @method void importMapPOIsEnd()
 */
#[LogEvent('importMappingVersionFromMDTMappingChanged', Level::Info)]
#[LogEvent('importMappingVersionFromMDTCreateMappingVersion', Level::Info)]
#[LogEvent('importMappingVersionFromMDTStart')]
// The mapping version is not safe to leave behind half-built, so it is deleted before the exception is
// rethrown - see the catch block in importMappingVersionFromMDT().
#[LogEvent('importMappingVersionFromMDTDeletePartialMappingVersion', Level::Error)]
#[LogEvent('importMappingVersionFromMDTEnd')]
// The import refused to create a new mapping version because the current one is awaiting MDT acceptance
// of our own changes - see MDTMappingPendingAcceptanceException.
#[LogEvent('importMappingVersionFromMDTPendingAcceptance', Level::Warning)]
#[LogEvent('acceptMDTMappingForPendingMappingVersion', Level::Info)]
#[LogEvent('importDungeonMappingVersionFromMDTNoChangeDetected', Level::Warning)]
#[LogEvent('importDungeonStart')]
#[LogEvent('importDungeonTotalCounts', Level::Info)]
#[LogEvent('importDungeonOK', Level::Debug)]
#[LogEvent('importDungeonFailed', Level::Error)]
#[LogEvent('importDungeonEnd')]
#[LogEvent('importNpcsDataFromMDTStart')]
#[LogEvent('importNpcsDataFromMDTIgnoreNpc', Level::Info)]
#[LogEvent('importNpcsDataFromMDTNpcNotMarkedForAllDungeons', Level::Error)]
#[LogEvent('importNpcsDataFromMDTSaveNpcException', Level::Error)]
#[LogEvent('importNpcsDataFromMDTNpcsUpdate', Level::Debug)]
#[LogEvent('importNpcsDataFromMDTEnd')]
#[LogEvent('importNpcsStart')]
#[LogEvent('importNpcsDataFromMDTSaveNewNpc', Level::Debug)]
#[LogEvent('importNpcsUnableToFindNpc', Level::Warning)]
#[LogEvent('importNpcsUpdateExistingNpc', Level::Debug)]
#[LogEvent('importNpcsEnd')]
#[LogEvent('importEnemiesStart')]
#[LogEvent('importEnemiesSkipIgnoredByNpcEnemy', Level::Debug)]
#[LogEvent('importEnemiesSkipTeemingEnemy', Level::Debug)]
#[LogEvent('importEnemiesDistanceTooLargeNotTransferringExistingEnemyLatLng', Level::Warning)]
#[LogEvent('importEnemiesRecoverPropertiesFromExistingEnemy', Level::Debug)]
#[LogEvent('importEnemiesCannotRecoverPropertiesFromExistingEnemy', Level::Error)]
#[LogEvent('importEnemiesCannotRecoverEnemyForcesCheckpoint', Level::Warning)]
#[LogEvent('importEnemiesDeleteEmptyEnemyForcesCheckpoint', Level::Warning)]
// A dungeon-wide summary of the deletions above, logged at a level that reaches Discord: this only fires
// for checkpoints that genuinely had members in the source mapping version, so it is worth a human's attention.
#[LogEvent('importEnemiesPrunedEmptyEnemyForcesCheckpoints', Level::Error)]
#[LogEvent('importEnemiesSaveNewEnemy', Level::Debug)]
#[LogEvent('importEnemiesSaveNewEnemyException', Level::Error)]
#[LogEvent('importEnemiesEnd')]
#[LogEvent('importEnemyPacksStart')]
#[LogEvent('importEnemyPacksSaveNewEnemyPackOK', Level::Debug)]
#[LogEvent('importEnemyPacksCoupleEnemyToPackStart')]
#[LogEvent('importEnemyPacksCoupleEnemyToEnemyPack', Level::Debug)]
#[LogEvent('importEnemyPacksCoupleEnemyToPackEnd')]
#[LogEvent('importEnemyPacksEnd')]
#[LogEvent('importEnemyPatrolsStart')]
#[LogEvent('importEnemyPatrolsUnableToFindAttachedEnemy', Level::Error)]
#[LogEvent('importEnemyPatrolsEnemyHasPatrol', Level::Debug)]
#[LogEvent('importEnemyPatrolsFoundPatrolIsEmpty', Level::Warning)]
#[LogEvent('importEnemyPatrolsFoundExistingEnemyPatrol', Level::Info)]
#[LogEvent('importEnemyPatrolsSaveNewPolyline', Level::Debug)]
#[LogEvent('importEnemyPatrolsSaveNewMdtPolyline', Level::Debug)]
#[LogEvent('importEnemyPatrolsSaveNewEnemyPatrol', Level::Debug)]
#[LogEvent('importEnemyPatrolsCoupleEnemyPatrolToPolyline', Level::Debug)]
#[LogEvent('importEnemyPatrolsCoupleEnemyPatrolToMdtPolyline', Level::Debug)]
#[LogEvent('importEnemyPatrolsCoupleEnemiesToEnemyPatrol', Level::Debug)]
#[LogEvent('importEnemyPatrolsClonedPatrolWithoutMdtPolyline', Level::Info)]
#[LogEvent('importEnemyPatrolsEnd')]
#[LogEvent('importMappingVersionFromMDTNpcSetReplaced', Level::Error)]
#[LogEvent('importMapPOIsStart')]
#[LogEvent('importMapPOIsMDTHasMapPOIs', Level::Debug)]
#[LogEvent('importMapPOIsMissingTranslation', Level::Error)]
#[LogEvent('importMapPOIsDeletedClonedGenericItemMapIcons', Level::Info)]
#[LogEvent('importMapPOIsUnhandledMapPOI', Level::Error)]
#[LogEvent('importMapPOIsCreatedNewMapIcon', Level::Debug)]
#[LogEvent('importMapPOIsMapIconAlreadyExists', Level::Info)]
#[LogEvent('importMapPOIsNewDungeonFloorSwitchMarkerOK', Level::Debug)]
#[LogEvent('importMapPOIsHaveExistingFloorSwitchMarkers', Level::Info)]
#[LogEvent('importMapPOIsHaveExistingDungeonStart', Level::Info)]
#[LogEvent('importMapPOIsEnd')]
interface MDTMappingImportServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function importMapPOIsCreatedNewDungeonStart(int $dungeonStartId, int $floorId): void;
}
