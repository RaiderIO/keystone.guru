<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void findOrCreateDraftStart(int $originalDungeonRouteId)
 * @method void findOrCreateDraftExistingDraftFound(int $originalDungeonRouteId, int $draftDungeonRouteId)
 * @method void findOrCreateDraftUpgradeFailed(int $originalDungeonRouteId, int $draftDungeonRouteId)
 * @method void findOrCreateDraftEnd(int $draftDungeonRouteId)
 * @method void createDraftFromMdtStringStart(int $originalDungeonRouteId, ?int $discardExistingDraftId)
 * @method void createDraftFromMdtStringDiscardingExistingDraft(int $originalDungeonRouteId, int $draftDungeonRouteId)
 * @method void createDraftFromMdtStringUpgradingMappingVersion(int $draftDungeonRouteId, int $mappingVersionId)
 * @method void createDraftFromMdtStringFailed(int $originalDungeonRouteId, int $draftDungeonRouteId, string $message)
 * @method void createDraftFromMdtStringEnd(int $draftDungeonRouteId)
 * @method void applyStart(int $draftDungeonRouteId, ?int $originalDungeonRouteId)
 * @method void applyPublishInvariantBypassed(int $draftDungeonRouteId, int $originalDungeonRouteId)
 * @method void applyEnd(int $originalDungeonRouteId)
 * @method void discardStart(int $draftDungeonRouteId)
 * @method void discardEnd(int $draftDungeonRouteId)
 */
#[LogEvent('findOrCreateDraftStart')]
#[LogEvent('findOrCreateDraftExistingDraftFound', Level::Debug)]
#[LogEvent('findOrCreateDraftUpgradeFailed', Level::Error)]
#[LogEvent('findOrCreateDraftEnd')]
#[LogEvent('createDraftFromMdtStringStart')]
#[LogEvent('createDraftFromMdtStringDiscardingExistingDraft', Level::Info)]
#[LogEvent('createDraftFromMdtStringUpgradingMappingVersion', Level::Info)]
#[LogEvent('createDraftFromMdtStringFailed', Level::Error)]
#[LogEvent('createDraftFromMdtStringEnd')]
#[LogEvent('applyStart')]
#[LogEvent('applyPublishInvariantBypassed', Level::Warning)]
#[LogEvent('applyEnd')]
#[LogEvent('discardStart')]
#[LogEvent('discardEnd')]
interface DungeonRouteUpgradeDraftServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
