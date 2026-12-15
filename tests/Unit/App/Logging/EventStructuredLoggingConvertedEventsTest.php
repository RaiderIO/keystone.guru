<?php

namespace Tests\Unit\App\Logging;

use App\Http\Middleware\Api\Logging\ApiAuthenticationLoggingInterface;
use App\Http\Middleware\Logging\DebugInfoContextLoggerLoggingInterface;
use App\Jobs\Logging\ProcessRouteFloorThumbnailCustomLoggingInterface;
use App\Jobs\Logging\ProcessRouteFloorThumbnailLoggingInterface;
use App\Logging\EventStructuredLoggingInterface;
use App\Service\AffixGroup\Logging\AffixGroupEaseTierServiceLoggingInterface;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\ChallengeModeRunData\Logging\ChallengeModeRunDataServiceLoggingInterface;
use App\Service\Cloudflare\Logging\CloudflareServiceLoggingInterface;
use App\Service\CombatLogEvent\Logging\CombatLogEventServiceLoggingInterface;
use App\Service\Dungeon\Logging\DungeonServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteSaveServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteSeasonContinuationServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteUpgradeDraftServiceLoggingInterface;
use App\Service\DungeonRoute\Logging\ThumbnailServiceLoggingInterface;
use App\Service\EnemyForces\Logging\EnemyForcesDb2ServiceLoggingInterface;
use App\Service\LiveSession\Logging\LiveSessionBufferProcessingServiceLoggingInterface;
use App\Service\LiveSession\Logging\LiveSessionStateServiceLoggingInterface;
use App\Service\MDT\Logging\MDTImportStringServiceLoggingInterface;
use App\Service\MDT\Logging\MDTMappingExportServiceLoggingInterface;
use App\Service\MDT\Logging\MDTMappingImportServiceLoggingInterface;
use App\Service\MDT\Logging\MDTMappingVersionServiceLoggingInterface;
use App\Service\Notification\Logging\NotificationServiceLoggingInterface;
use App\Service\Npc\Logging\NpcEncounterMechanicServiceLoggingInterface;
use App\Service\Spell\Cooldown\Logging\SpellCooldownImportServiceLoggingInterface;
use App\Service\Spell\Description\Logging\SpellDamageCalibrationServiceLoggingInterface;
use App\Service\Spell\Description\Logging\SpellDescriptionImportServiceLoggingInterface;
use App\Service\Spell\Description\Logging\SpellDescriptionPatchCheckServiceLoggingInterface;
use App\Service\Spell\Tuning\Logging\SpellTuningDiffServiceLoggingInterface;
use App\Service\Telemetry\Logging\TelemetryServiceLoggingInterface;
use App\Service\UrlThreat\Logging\UrlThreatServiceLoggingInterface;
use App\Service\WagoTools\Logging\WagoToolsServiceLoggingInterface;
use App\Service\WalkGraph\Logging\WalkGraphServiceLoggingInterface;
use App\Service\Wowhead\Logging\WowheadServiceLoggingInterface;
use App\Service\Wowhead\Logging\WowheadTranslationServiceLoggingInterface;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use RuntimeException;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

/**
 * Pins every log event converted to EventStructuredLogging to the level, message and context keys its hand-written
 * method produced: the message and keys are what log searches and Sentry fingerprints match on.
 */
#[Group('Logging')]
#[Group('StructuredLogging')]
#[Group('EventStructuredLogging')]
class EventStructuredLoggingConvertedEventsTest extends PublicTestCase
{
    /**
     * @param class-string<EventStructuredLoggingInterface> $interface
     * @param array<string, mixed>                          $arguments
     * @param array{string, array<string, mixed>}|null      $startEvent The Start event an End event closes
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('convertedEvent_DataProvider')]
    public function call_givenConvertedEvent_logsTheSameLevelMessageAndContextKeysAsBefore(
        string $interface,
        string $event,
        array  $arguments,
        Level  $expectedLevel,
        ?array $startEvent = null,
    ): void {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production', 'app.debug' => true]);
        $logManager = LoggingFixtures::createLogManagerStub($this);
        $logged     = [];
        $logManager->method('log')->willReturnCallback(static function (string $level, string $message, array $context) use (&$logged): void {
            $logged[$message] = [$level, $context];
        });
        $this->app->instance('log', $logManager);
        $log = $this->app->make($interface);

        if ($startEvent !== null) {
            $log->{$startEvent[0]}(...$startEvent[1]);
        }

        // Act
        $log->{$event}(...$arguments);

        // Assert
        $expectedMessage = sprintf('%s::%s', substr(class_basename($interface), 0, -strlen('Interface')), $event);
        $this->assertArrayHasKey($expectedMessage, $logged);
        [$level, $context] = $logged[$expectedMessage];
        $this->assertSame($expectedLevel->getName(), $level);
        foreach ($arguments as $key => $value) {
            $this->assertArrayHasKey($key, $context);
            $this->assertSame($value, $context[$key]);
        }
    }

    /**
     * @return array<string, array{class-string<EventStructuredLoggingInterface>, string, array<string, mixed>, Level, 4?: array{string, array<string, mixed>}}>
     */
    public static function convertedEvent_DataProvider(): array
    {
        return [
            'CacheService::getFailedRedisConnection'                                                   => [CacheServiceLoggingInterface::class, 'getFailedRedisConnection', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::rememberFailedToSetCache'                                                   => [CacheServiceLoggingInterface::class, 'rememberFailedToSetCache', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::rememberFailedToAcquireLock'                                                => [CacheServiceLoggingInterface::class, 'rememberFailedToAcquireLock', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::deleteKeysByPatternStart'                                                   => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternStart', ['connection' => 'value', 'seconds' => 1], Level::Info],
            'CacheService::deleteKeysByPatternScanFailed'                                              => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternScanFailed', ['nextKey' => 1], Level::Warning],
            'CacheService::deleteKeysByPatternRegexError'                                              => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternRegexError', ['regex' => 'value', 'redisKey' => 'value'], Level::Error],
            'CacheService::deleteKeysByPatternFailedToDeleteAllKeys'                                   => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternFailedToDeleteAllKeys', ['amount' => 1, 'total' => 1], Level::Error],
            'CacheService::deleteKeysByPatternProgress'                                                => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternProgress', ['index' => 1, 'deletedKeysCount' => 1], Level::Debug],
            'CacheService::deleteKeysByPatternEnd'                                                     => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternEnd', ['deletedKeysCount' => 1], Level::Info, ['deleteKeysByPatternStart', ['connection' => 'value', 'seconds' => 1]]],
            'ApiAuthentication::handleAuthenticationFailed'                                            => [ApiAuthenticationLoggingInterface::class, 'handleAuthenticationFailed', ['result' => 'value'], Level::Warning],
            'ApiAuthentication::handleBasicAuthenticationDeprecated'                                   => [ApiAuthenticationLoggingInterface::class, 'handleBasicAuthenticationDeprecated', ['userId' => 1], Level::Info],
            'DebugInfoContextLogger::handleStart'                                                      => [DebugInfoContextLoggerLoggingInterface::class, 'handleStart', ['url' => 'value', 'method' => 'value'], Level::Info],
            'DebugInfoContextLogger::handleEnd'                                                        => [DebugInfoContextLoggerLoggingInterface::class, 'handleEnd', [], Level::Info, ['handleStart', ['url' => 'value', 'method' => 'value']]],
            'UrlThreatService::isThreatRequestFailed'                                                  => [UrlThreatServiceLoggingInterface::class, 'isThreatRequestFailed', ['url' => 'value', 'message' => 'value'], Level::Warning],
            'UrlThreatService::isThreatInvalidResponse'                                                => [UrlThreatServiceLoggingInterface::class, 'isThreatInvalidResponse', ['url' => 'value', 'status' => 1], Level::Warning],
            'UrlThreatService::isThreatFound'                                                          => [UrlThreatServiceLoggingInterface::class, 'isThreatFound', ['url' => 'value', 'host' => 'value'], Level::Info],
            'AffixGroupEaseTierService::parseTierListUnknownAffixGroup'                                => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListUnknownAffixGroup', ['affixGroupString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListInvalidLastUpdated'                               => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListInvalidLastUpdated', ['exception' => new RuntimeException('failure'), 'lastUpdated' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListParseTierStart'                                   => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListParseTierStart', ['affixGroupString' => 'value', 'tier' => 'value', 'count' => 1], Level::Info],
            'AffixGroupEaseTierService::parseTierListUnknownDungeon'                                   => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListUnknownDungeon', ['dungeonName' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListSavedDungeonTier'                                 => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListSavedDungeonTier', ['dungeonName' => 'value', 'tier' => 'value'], Level::Debug],
            'AffixGroupEaseTierService::parseTierListParseTierEnd'                                     => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListParseTierEnd', [], Level::Info, ['parseTierListParseTierStart', ['affixGroupString' => 'value', 'tier' => 'value', 'count' => 1]]],
            'AffixGroupEaseTierService::parseTierListSave'                                             => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListSave', ['result' => true], Level::Debug],
            'AffixGroupEaseTierService::parseTierListDataNotUpdatedYet'                                => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListDataNotUpdatedYet', [], Level::Info],
            'AffixGroupEaseTierService::getAffixGroupByStringUnknownAffixes'                           => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringUnknownAffixes', ['unknownAffixes' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringNoAffixes'                                => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringNoAffixes', ['affixString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringNoMatchingAffixGroup'                     => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringNoMatchingAffixGroup', ['affixString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringAmbiguousAffixes'                         => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringAmbiguousAffixes', ['affixString' => 'value', 'matchingAffixes' => 'value'], Level::Error],
            'NotificationService::createMessageDeduplicated'                                           => [NotificationServiceLoggingInterface::class, 'createMessageDeduplicated', ['dedupeKey' => 'value', 'notificationMessageId' => 1], Level::Debug],
            'NotificationService::deliverDispatchedToQueue'                                            => [NotificationServiceLoggingInterface::class, 'deliverDispatchedToQueue', ['notificationMessageId' => 1, 'userCount' => 1], Level::Info],
            'NotificationService::deliverInline'                                                       => [NotificationServiceLoggingInterface::class, 'deliverInline', ['notificationMessageId' => 1, 'userCount' => 1], Level::Debug],
            'NotificationService::markReadNotVisible'                                                  => [NotificationServiceLoggingInterface::class, 'markReadNotVisible', ['notificationMessageId' => 1, 'userId' => 1], Level::Warning],
            'NotificationService::retract'                                                             => [NotificationServiceLoggingInterface::class, 'retract', ['notificationMessageId' => 1, 'deliveryCount' => 1], Level::Info],
            'DungeonRouteService::updatePopularityStart'                                               => [DungeonRouteServiceLoggingInterface::class, 'updatePopularityStart', [], Level::Info],
            'DungeonRouteService::updatePopularityEnd'                                                 => [DungeonRouteServiceLoggingInterface::class, 'updatePopularityEnd', ['updatedRouteCount' => 1], Level::Info, ['updatePopularityStart', []]],
            'DungeonRouteService::updateRatingStart'                                                   => [DungeonRouteServiceLoggingInterface::class, 'updateRatingStart', [], Level::Info],
            'DungeonRouteService::updateRatingEnd'                                                     => [DungeonRouteServiceLoggingInterface::class, 'updateRatingEnd', ['updatedRouteCount' => 1], Level::Info, ['updateRatingStart', []]],
            'DungeonRouteService::refreshOutdatedThumbnailsStart'                                      => [DungeonRouteServiceLoggingInterface::class, 'refreshOutdatedThumbnailsStart', [], Level::Info],
            'DungeonRouteService::refreshOutdatedThumbnailsEnd'                                        => [DungeonRouteServiceLoggingInterface::class, 'refreshOutdatedThumbnailsEnd', ['queuedRouteCount' => 1, 'sendResult' => true], Level::Info, ['refreshOutdatedThumbnailsStart', []]],
            'DungeonRouteService::deleteOutdatedDungeonRoutesStart'                                    => [DungeonRouteServiceLoggingInterface::class, 'deleteOutdatedDungeonRoutesStart', [], Level::Info],
            'DungeonRouteService::deleteOutdatedDungeonRouteException'                                 => [DungeonRouteServiceLoggingInterface::class, 'deleteOutdatedDungeonRouteException', ['dungeonRouteId' => 1, 'ex' => new RuntimeException('failure')], Level::Error],
            'DungeonRouteService::deleteOutdatedDungeonRoutesEnd'                                      => [DungeonRouteServiceLoggingInterface::class, 'deleteOutdatedDungeonRoutesEnd', ['deletedRouteCount' => 1], Level::Info, ['deleteOutdatedDungeonRoutesStart', []]],
            'DungeonRouteService::touchRoutesForTeamStart'                                             => [DungeonRouteServiceLoggingInterface::class, 'touchRoutesForTeamStart', ['teamId' => 1], Level::Info],
            'DungeonRouteService::touchRoutesForTeamEnd'                                               => [DungeonRouteServiceLoggingInterface::class, 'touchRoutesForTeamEnd', ['teamId' => 1, 'updatedRouteCount' => 1], Level::Info, ['touchRoutesForTeamStart', ['teamId' => 1]]],
            'DungeonRouteService::publishScheduledDungeonRoutesStart'                                  => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRoutesStart', [], Level::Info],
            'DungeonRouteService::publishScheduledDungeonRoutesEnd'                                    => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRoutesEnd', ['publishedCount' => 1], Level::Info, ['publishScheduledDungeonRoutesStart', []]],
            'DungeonRouteService::publishScheduledDungeonRouteSkippedSchedulerNotAllowed'              => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRouteSkippedSchedulerNotAllowed', ['dungeonRouteId' => 1, 'scheduledPublishId' => 1, 'userId' => 1], Level::Warning],
            'DungeonRouteService::publishScheduledDungeonRouteSkippedNoPatreon'                        => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRouteSkippedNoPatreon', ['dungeonRouteId' => 1, 'scheduledPublishId' => 1], Level::Error],
            'DungeonRouteService::publishScheduledDungeonRouteSkippedInactiveDungeon'                  => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRouteSkippedInactiveDungeon', ['dungeonRouteId' => 1, 'dungeonId' => 1, 'scheduledPublishId' => 1], Level::Error],
            'DungeonRouteService::publishScheduledDungeonRouteSkippedUpgradeDraft'                     => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRouteSkippedUpgradeDraft', ['dungeonRouteId' => 1, 'scheduledPublishId' => 1], Level::Warning],
            'DungeonRouteService::publishScheduledDungeonRouteSkippedRequiredEnemiesNotKilled'         => [DungeonRouteServiceLoggingInterface::class, 'publishScheduledDungeonRouteSkippedRequiredEnemiesNotKilled', ['dungeonRouteId' => 1, 'scheduledPublishId' => 1], Level::Error],
            'DungeonRouteSaveService::saveStart'                                                       => [DungeonRouteSaveServiceLoggingInterface::class, 'saveStart', ['dungeonRouteId' => 1, 'isNew' => true, 'dungeonId' => 1], Level::Info],
            'DungeonRouteSaveService::saveFailed'                                                      => [DungeonRouteSaveServiceLoggingInterface::class, 'saveFailed', ['dungeonRouteId' => 1], Level::Error],
            'DungeonRouteSaveService::saveTeamAssignmentDenied'                                        => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTeamAssignmentDenied', ['dungeonRouteId' => 1, 'currentTeamId' => 1, 'requestedTeamId' => 1, 'userId' => 1], Level::Warning],
            'DungeonRouteSaveService::saveTemplateCloneStart'                                          => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTemplateCloneStart', ['dungeonRouteId' => 1, 'templateRouteId' => 1], Level::Info],
            'DungeonRouteSaveService::saveTemplateCloneEnd'                                            => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTemplateCloneEnd', ['dungeonRouteId' => 1], Level::Info, ['saveTemplateCloneStart', ['dungeonRouteId' => 1, 'templateRouteId' => 1]]],
            'DungeonRouteSaveService::saveEnd'                                                         => [DungeonRouteSaveServiceLoggingInterface::class, 'saveEnd', ['dungeonRouteId' => 1, 'result' => true], Level::Info, ['saveStart', ['dungeonRouteId' => 1, 'isNew' => true, 'dungeonId' => 1]]],
            'DungeonRouteSaveService::saveTemporaryStart'                                              => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTemporaryStart', ['dungeonId' => 1], Level::Info],
            'DungeonRouteSaveService::saveTemporarySaveFailed'                                         => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTemporarySaveFailed', ['dungeonId' => 1], Level::Error],
            'DungeonRouteSaveService::saveTemporaryEnd'                                                => [DungeonRouteSaveServiceLoggingInterface::class, 'saveTemporaryEnd', ['publicKey' => 'value', 'result' => true], Level::Info, ['saveTemporaryStart', ['dungeonId' => 1]]],
            'DungeonRouteSaveService::cloneRouteStart'                                                 => [DungeonRouteSaveServiceLoggingInterface::class, 'cloneRouteStart', ['sourceDungeonRouteId' => 1, 'unpublished' => true], Level::Info],
            'DungeonRouteSaveService::cloneRouteEnd'                                                   => [DungeonRouteSaveServiceLoggingInterface::class, 'cloneRouteEnd', ['newDungeonRouteId' => 1, 'thumbnailsCopied' => true], Level::Info, ['cloneRouteStart', ['sourceDungeonRouteId' => 1, 'unpublished' => true]]],
            'DungeonRouteUpgradeDraftService::findOrCreateDraftStart'                                  => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'findOrCreateDraftStart', ['originalDungeonRouteId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::findOrCreateDraftExistingDraftFound'                     => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'findOrCreateDraftExistingDraftFound', ['originalDungeonRouteId' => 1, 'draftDungeonRouteId' => 1], Level::Debug],
            'DungeonRouteUpgradeDraftService::findOrCreateDraftUpgradeFailed'                          => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'findOrCreateDraftUpgradeFailed', ['originalDungeonRouteId' => 1, 'draftDungeonRouteId' => 1], Level::Error],
            'DungeonRouteUpgradeDraftService::findOrCreateDraftEnd'                                    => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'findOrCreateDraftEnd', ['draftDungeonRouteId' => 1], Level::Info, ['findOrCreateDraftStart', ['originalDungeonRouteId' => 1]]],
            'DungeonRouteUpgradeDraftService::createDraftFromMdtStringStart'                           => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'createDraftFromMdtStringStart', ['originalDungeonRouteId' => 1, 'discardExistingDraftId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::createDraftFromMdtStringDiscardingExistingDraft'         => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'createDraftFromMdtStringDiscardingExistingDraft', ['originalDungeonRouteId' => 1, 'draftDungeonRouteId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::createDraftFromMdtStringUpgradingMappingVersion'         => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'createDraftFromMdtStringUpgradingMappingVersion', ['draftDungeonRouteId' => 1, 'mappingVersionId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::createDraftFromMdtStringFailed'                          => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'createDraftFromMdtStringFailed', ['originalDungeonRouteId' => 1, 'draftDungeonRouteId' => 1, 'message' => 'value'], Level::Error],
            'DungeonRouteUpgradeDraftService::createDraftFromMdtStringEnd'                             => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'createDraftFromMdtStringEnd', ['draftDungeonRouteId' => 1], Level::Info, ['createDraftFromMdtStringStart', ['originalDungeonRouteId' => 1, 'discardExistingDraftId' => 1]]],
            'DungeonRouteUpgradeDraftService::applyStart'                                              => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'applyStart', ['draftDungeonRouteId' => 1, 'originalDungeonRouteId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::applyPublishInvariantBypassed'                           => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'applyPublishInvariantBypassed', ['draftDungeonRouteId' => 1, 'originalDungeonRouteId' => 1], Level::Warning],
            'DungeonRouteUpgradeDraftService::applyEnd'                                                => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'applyEnd', ['originalDungeonRouteId' => 1], Level::Info, ['applyStart', ['draftDungeonRouteId' => 1, 'originalDungeonRouteId' => 1]]],
            'DungeonRouteUpgradeDraftService::discardStart'                                            => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'discardStart', ['draftDungeonRouteId' => 1], Level::Info],
            'DungeonRouteUpgradeDraftService::discardEnd'                                              => [DungeonRouteUpgradeDraftServiceLoggingInterface::class, 'discardEnd', ['draftDungeonRouteId' => 1], Level::Info, ['discardStart', ['draftDungeonRouteId' => 1]]],
            'DungeonRouteSeasonContinuationService::continueInNewerSeasonStart'                        => [DungeonRouteSeasonContinuationServiceLoggingInterface::class, 'continueInNewerSeasonStart', ['sourceDungeonRouteId' => 1], Level::Info],
            'DungeonRouteSeasonContinuationService::continueInNewerSeasonNoContinuationSeason'         => [DungeonRouteSeasonContinuationServiceLoggingInterface::class, 'continueInNewerSeasonNoContinuationSeason', ['sourceDungeonRouteId' => 1], Level::Info],
            'DungeonRouteSeasonContinuationService::continueInNewerSeasonFailed'                       => [DungeonRouteSeasonContinuationServiceLoggingInterface::class, 'continueInNewerSeasonFailed', ['sourceDungeonRouteId' => 1, 'continuationDungeonRouteId' => 1], Level::Error],
            'DungeonRouteSeasonContinuationService::continueInNewerSeasonEnd'                          => [DungeonRouteSeasonContinuationServiceLoggingInterface::class, 'continueInNewerSeasonEnd', ['continuationDungeonRouteId' => 1, 'seasonId' => 1], Level::Info, ['continueInNewerSeasonStart', ['sourceDungeonRouteId' => 1]]],
            'ThumbnailService::createThumbnailStart'                                                   => [ThumbnailServiceLoggingInterface::class, 'createThumbnailStart', ['publicKey' => 'value', 'floorIndex' => 1, 'attempts' => 1], Level::Info],
            'ThumbnailService::createThumbnailEnd'                                                     => [ThumbnailServiceLoggingInterface::class, 'createThumbnailEnd', [], Level::Info, ['createThumbnailStart', ['publicKey' => 'value', 'floorIndex' => 1, 'attempts' => 1]]],
            'ThumbnailService::createThumbnailCustomStart'                                             => [ThumbnailServiceLoggingInterface::class, 'createThumbnailCustomStart', ['publicKey' => 'value', 'floorIndex' => 1, 'attempts' => 1, 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1], Level::Info],
            'ThumbnailService::createThumbnailCustomEnd'                                               => [ThumbnailServiceLoggingInterface::class, 'createThumbnailCustomEnd', [], Level::Info, ['createThumbnailCustomStart', ['publicKey' => 'value', 'floorIndex' => 1, 'attempts' => 1, 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1]]],
            'ThumbnailService::doCreateThumbnailStart'                                                 => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailStart', ['publicKey' => 'value', 'floorIndex' => 1, 'targetFolder' => 'value', 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1], Level::Info],
            'ThumbnailService::doCreateThumbnailMaintenanceMode'                                       => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailMaintenanceMode', [], Level::Info],
            'ThumbnailService::doCreateThumbnailRedirectedRemoteDiskFromLocal'                         => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailRedirectedRemoteDiskFromLocal', ['disk' => 'value'], Level::Info],
            'ThumbnailService::doCreateThumbnailFileNotFoundDidPuppeteerDownloadChromium'              => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailFileNotFoundDidPuppeteerDownloadChromium', ['tmpFile' => 'value'], Level::Warning],
            'ThumbnailService::doCreateThumbnailRescale'                                               => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailRescale', ['tmpFile' => 'value', 'target' => 'value'], Level::Debug],
            'ThumbnailService::doCreateThumbnailRemovedOldPngFile'                                     => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailRemovedOldPngFile', [], Level::Debug],
            'ThumbnailService::attachThumbnailToDungeonRouteSuccess'                                   => [ThumbnailServiceLoggingInterface::class, 'attachThumbnailToDungeonRouteSuccess', ['target' => 'value', 'fileExists' => true], Level::Info],
            'ThumbnailService::doCreateThumbnailException'                                             => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailException', ['e' => new RuntimeException('failure')], Level::Error],
            'ThumbnailService::doCreateThumbnailRemovedTmpFileSuccess'                                 => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailRemovedTmpFileSuccess', [], Level::Debug],
            'ThumbnailService::doCreateThumbnailRemovedTmpFileFailure'                                 => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailRemovedTmpFileFailure', [], Level::Warning],
            'ThumbnailService::queueThumbnailRefreshPaused'                                            => [ThumbnailServiceLoggingInterface::class, 'queueThumbnailRefreshPaused', ['publicKey' => 'value'], Level::Debug],
            'ThumbnailService::queueThumbnailRefreshMappingVersionNull'                                => [ThumbnailServiceLoggingInterface::class, 'queueThumbnailRefreshMappingVersionNull', ['publicKey' => 'value'], Level::Error],
            'ThumbnailService::queueThumbnailRefreshDispatchedJob'                                     => [ThumbnailServiceLoggingInterface::class, 'queueThumbnailRefreshDispatchedJob', ['publicKey' => 'value', 'index' => 1, 'force' => true], Level::Info],
            'ThumbnailService::queueThumbnailRefreshDispatchException'                                 => [ThumbnailServiceLoggingInterface::class, 'queueThumbnailRefreshDispatchException', ['publicKey' => 'value', 'index' => 1, 'exception' => new RuntimeException('failure')], Level::Error],
            'ThumbnailService::dungeonRoutesDisplayedStampLastAccessedAtException'                     => [ThumbnailServiceLoggingInterface::class, 'dungeonRoutesDisplayedStampLastAccessedAtException', ['exception' => new RuntimeException('failure')], Level::Warning],
            'ThumbnailService::expireInactiveThumbnailsException'                                      => [ThumbnailServiceLoggingInterface::class, 'expireInactiveThumbnailsException', ['dungeonRouteId' => 1, 'exception' => new RuntimeException('failure')], Level::Error],
            'ThumbnailService::expireHeroThumbnailsException'                                          => [ThumbnailServiceLoggingInterface::class, 'expireHeroThumbnailsException', ['thumbnailId' => 1, 'exception' => new RuntimeException('failure')], Level::Error],
            'ThumbnailService::doCreateThumbnailEnd'                                                   => [ThumbnailServiceLoggingInterface::class, 'doCreateThumbnailEnd', [], Level::Info, ['doCreateThumbnailStart', ['publicKey' => 'value', 'floorIndex' => 1, 'targetFolder' => 'value', 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1]]],
            'ThumbnailService::attachThumbnailToDungeonRouteDeleteExistingThumbnail'                   => [ThumbnailServiceLoggingInterface::class, 'attachThumbnailToDungeonRouteDeleteExistingThumbnail', ['id' => 1, 'fileId' => 1, 'fileDisk' => 'value', 'filePath' => 'value', 'deleteResult' => true], Level::Debug],
            'ThumbnailService::copyThumbnailsException'                                                => [ThumbnailServiceLoggingInterface::class, 'copyThumbnailsException', ['sourcePublicKey' => 'value', 'targetPublicKey' => 'value', 'id' => 1, 'exception' => new RuntimeException('failure')], Level::Error],
            'WagoToolsService::getLatestBuildRequestFailed'                                            => [WagoToolsServiceLoggingInterface::class, 'getLatestBuildRequestFailed', ['product' => 'value'], Level::Error],
            'WagoToolsService::getLatestBuildUnknownProduct'                                           => [WagoToolsServiceLoggingInterface::class, 'getLatestBuildUnknownProduct', ['product' => 'value'], Level::Error],
            'WagoToolsService::getLatestBuildInvalidResponse'                                          => [WagoToolsServiceLoggingInterface::class, 'getLatestBuildInvalidResponse', ['product' => 'value'], Level::Error],
            'WagoToolsService::getBuildReleasedAtRequestFailed'                                        => [WagoToolsServiceLoggingInterface::class, 'getBuildReleasedAtRequestFailed', ['product' => 'value', 'build' => 'value'], Level::Error],
            'WagoToolsService::getBuildReleasedAtNotFound'                                             => [WagoToolsServiceLoggingInterface::class, 'getBuildReleasedAtNotFound', ['product' => 'value', 'build' => 'value'], Level::Warning],
            'WagoToolsService::getBuildReleasedAtInvalidResponse'                                      => [WagoToolsServiceLoggingInterface::class, 'getBuildReleasedAtInvalidResponse', ['product' => 'value', 'build' => 'value'], Level::Error],
            'WagoToolsService::getTableCsvPathCacheHit'                                                => [WagoToolsServiceLoggingInterface::class, 'getTableCsvPathCacheHit', ['table' => 'value', 'build' => 'value'], Level::Debug],
            'WagoToolsService::downloadTableStart'                                                     => [WagoToolsServiceLoggingInterface::class, 'downloadTableStart', ['table' => 'value', 'build' => 'value'], Level::Info],
            'WagoToolsService::downloadTableEnd'                                                       => [WagoToolsServiceLoggingInterface::class, 'downloadTableEnd', [], Level::Info, ['downloadTableStart', ['table' => 'value', 'build' => 'value']]],
            'WagoToolsService::downloadTableFailed'                                                    => [WagoToolsServiceLoggingInterface::class, 'downloadTableFailed', ['url' => 'value', 'httpCode' => 1, 'curlError' => 'value'], Level::Error],
            'WagoToolsService::getIconFileNamesByFileDataIdsStart'                                     => [WagoToolsServiceLoggingInterface::class, 'getIconFileNamesByFileDataIdsStart', ['fileDataIdCount' => 1], Level::Info],
            'WagoToolsService::getIconFileNamesByFileDataIdsNotFound'                                  => [WagoToolsServiceLoggingInterface::class, 'getIconFileNamesByFileDataIdsNotFound', ['fileDataId' => 1], Level::Warning],
            'WagoToolsService::getIconFileNamesByFileDataIdsEnd'                                       => [WagoToolsServiceLoggingInterface::class, 'getIconFileNamesByFileDataIdsEnd', [], Level::Info, ['getIconFileNamesByFileDataIdsStart', ['fileDataIdCount' => 1]]],
            'WowheadService::getNpcHealthHtmlParsingException'                                         => [WowheadServiceLoggingInterface::class, 'getNpcHealthHtmlParsingException', ['ex' => new RuntimeException('failure')], Level::Error],
            'WowheadService::downloadMissingSpellIconsStart'                                           => [WowheadServiceLoggingInterface::class, 'downloadMissingSpellIconsStart', [], Level::Info],
            'WowheadService::downloadMissingSpellIconsEnd'                                             => [WowheadServiceLoggingInterface::class, 'downloadMissingSpellIconsEnd', [], Level::Info, ['downloadMissingSpellIconsStart', []]],
            'WowheadService::getSpellDataSpellDoesNotExist'                                            => [WowheadServiceLoggingInterface::class, 'getSpellDataSpellDoesNotExist', ['gameVersion' => 'value', 'spellId' => 1], Level::Warning],
            'WowheadService::downloadSpellIconDownloadResult'                                          => [WowheadServiceLoggingInterface::class, 'downloadSpellIconDownloadResult', ['targetFilePath' => 'value', 'result' => true], Level::Debug],
            'WowheadService::getSpellDataIconNameNotFound'                                             => [WowheadServiceLoggingInterface::class, 'getSpellDataIconNameNotFound', ['line' => 'value', 'jsonString' => 'value'], Level::Info],
            'WowheadService::getSpellDataIconNameSpellIdDoesNotMatch'                                  => [WowheadServiceLoggingInterface::class, 'getSpellDataIconNameSpellIdDoesNotMatch', ['line' => 'value', 'json' => ['key' => 'value'], 'spellId' => 1], Level::Warning],
            'WowheadService::getSpellDataSpellSchoolNotFound'                                          => [WowheadServiceLoggingInterface::class, 'getSpellDataSpellSchoolNotFound', ['schoolsStr' => 'value', 'school' => 'value'], Level::Error],
            'WowheadService::getSpellDataSpellDispelTypeNotFound'                                      => [WowheadServiceLoggingInterface::class, 'getSpellDataSpellDispelTypeNotFound', ['dispelType' => 'value'], Level::Error],
            'WowheadService::getSpellDataDataNotSet'                                                   => [WowheadServiceLoggingInterface::class, 'getSpellDataDataNotSet', ['mechanicSet' => true, 'schoolSet' => true, 'dispelTypeSet' => true, 'castTimeSet' => true, 'durationSet' => true], Level::Warning],
            'WowheadService::getSpellTooltipTextInvalidResponse'                                       => [WowheadServiceLoggingInterface::class, 'getSpellTooltipTextInvalidResponse', ['spellId' => 1], Level::Warning],
            'WowheadService::getNpcDataNotFound'                                                       => [WowheadServiceLoggingInterface::class, 'getNpcDataNotFound', ['npcId' => 1], Level::Warning],
            'WowheadService::getNpcDataInvalidJson'                                                    => [WowheadServiceLoggingInterface::class, 'getNpcDataInvalidJson', ['npcId' => 1, 'json' => 'value'], Level::Warning],
            'WowheadTranslationService::getDungeonNamesStart'                                          => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesStart', [], Level::Info],
            'WowheadTranslationService::getDungeonNamesLocaleStart'                                    => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesLocaleStart', ['locale' => 'value'], Level::Info],
            'WowheadTranslationService::getDungeonNamesWowheadUrl'                                     => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesWowheadUrl', ['url' => 'value'], Level::Info],
            'WowheadTranslationService::getDungeonNamesSetDungeonName'                                 => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesSetDungeonName', ['dungeon' => 'value', 'localizedName' => 'value'], Level::Debug],
            'WowheadTranslationService::getDungeonNamesInvalidJson'                                    => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesInvalidJson', [], Level::Error],
            'WowheadTranslationService::getDungeonNamesMalformedHtml'                                  => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesMalformedHtml', [], Level::Error],
            'WowheadTranslationService::getDungeonNamesElementNotFound'                                => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesElementNotFound', [], Level::Error],
            'WowheadTranslationService::getDungeonNamesLocaleEnd'                                      => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesLocaleEnd', [], Level::Info, ['getDungeonNamesLocaleStart', ['locale' => 'value']]],
            'WowheadTranslationService::getDungeonNamesEnd'                                            => [WowheadTranslationServiceLoggingInterface::class, 'getDungeonNamesEnd', [], Level::Info, ['getDungeonNamesStart', []]],
            'SpellDescriptionImportService::importDescriptionsStart'                                   => [SpellDescriptionImportServiceLoggingInterface::class, 'importDescriptionsStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1], Level::Info],
            'SpellDescriptionImportService::importDescriptionsEnd'                                     => [SpellDescriptionImportServiceLoggingInterface::class, 'importDescriptionsEnd', [], Level::Info, ['importDescriptionsStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1]]],
            'SpellDescriptionImportService::importDescriptionsUnknownBuild'                            => [SpellDescriptionImportServiceLoggingInterface::class, 'importDescriptionsUnknownBuild', ['product' => 'value'], Level::Error],
            'SpellDescriptionImportService::importDescriptionsNoDescriptionsFound'                     => [SpellDescriptionImportServiceLoggingInterface::class, 'importDescriptionsNoDescriptionsFound', ['product' => 'value', 'build' => 'value'], Level::Error],
            'SpellDescriptionImportService::persistPvpTalentFlagsTableUnavailable'                     => [SpellDescriptionImportServiceLoggingInterface::class, 'persistPvpTalentFlagsTableUnavailable', ['build' => 'value', 'message' => 'value'], Level::Warning],
            'SpellDescriptionImportService::persistPvpTalentFlagsNoRows'                               => [SpellDescriptionImportServiceLoggingInterface::class, 'persistPvpTalentFlagsNoRows', ['build' => 'value'], Level::Warning],
            'SpellDescriptionImportService::persistPvpTalentFlagsDone'                                 => [SpellDescriptionImportServiceLoggingInterface::class, 'persistPvpTalentFlagsDone', ['build' => 'value', 'pvpTalentSpellCount' => 1, 'flaggedCount' => 1, 'unflaggedCount' => 1], Level::Info],
            'SpellDescriptionImportService::importTranslationsLocaleEmpty'                             => [SpellDescriptionImportServiceLoggingInterface::class, 'importTranslationsLocaleEmpty', ['locale' => 'value'], Level::Error],
            'SpellDescriptionPatchCheckService::checkForPatchStart'                                    => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchStart', ['product' => 'value', 'gameVersionKey' => 'value', 'gameVersionId' => 1], Level::Info],
            'SpellDescriptionPatchCheckService::checkForPatchUnknownBuild'                             => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchUnknownBuild', ['product' => 'value'], Level::Warning],
            'SpellDescriptionPatchCheckService::checkForPatchUpToDate'                                 => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchUpToDate', ['build' => 'value'], Level::Info],
            'SpellDescriptionPatchCheckService::checkForPatchBotTokenMissing'                          => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchBotTokenMissing', ['build' => 'value', 'connection' => 'value'], Level::Error],
            'SpellDescriptionPatchCheckService::checkForPatchCommittedStateUpToDate'                   => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchCommittedStateUpToDate', ['build' => 'value', 'lastImportedBuild' => 'value'], Level::Info],
            'SpellDescriptionPatchCheckService::checkForPatchCommittedStateUnreadable'                 => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchCommittedStateUnreadable', ['error' => 'value'], Level::Warning],
            'SpellDescriptionPatchCheckService::checkForPatchIssueAlreadyOpen'                         => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchIssueAlreadyOpen', ['build' => 'value', 'issueNumber' => 1], Level::Info],
            'SpellDescriptionPatchCheckService::checkForPatchIssueFiled'                               => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchIssueFiled', ['build' => 'value', 'previousBuild' => 'value', 'issueNumber' => 1], Level::Info],
            'SpellDescriptionPatchCheckService::checkForPatchGithubRequestFailed'                      => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchGithubRequestFailed', ['error' => 'value'], Level::Error],
            'SpellDescriptionPatchCheckService::checkForPatchEnd'                                      => [SpellDescriptionPatchCheckServiceLoggingInterface::class, 'checkForPatchEnd', [], Level::Info, ['checkForPatchStart', ['product' => 'value', 'gameVersionKey' => 'value', 'gameVersionId' => 1]]],
            'SpellCooldownImportService::importCooldownsStart'                                         => [SpellCooldownImportServiceLoggingInterface::class, 'importCooldownsStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1], Level::Info],
            'SpellCooldownImportService::importCooldownsEnd'                                           => [SpellCooldownImportServiceLoggingInterface::class, 'importCooldownsEnd', [], Level::Info, ['importCooldownsStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1]]],
            'SpellCooldownImportService::importCooldownsUnknownBuild'                                  => [SpellCooldownImportServiceLoggingInterface::class, 'importCooldownsUnknownBuild', ['product' => 'value'], Level::Error],
            'SpellCooldownImportService::importCooldownsNoSpellsFound'                                 => [SpellCooldownImportServiceLoggingInterface::class, 'importCooldownsNoSpellsFound', ['product' => 'value', 'build' => 'value'], Level::Error],
            'SpellCooldownImportService::importSpecializationsTableUnavailable'                        => [SpellCooldownImportServiceLoggingInterface::class, 'importSpecializationsTableUnavailable', ['build' => 'value', 'message' => 'value'], Level::Warning],
            'SpellCooldownImportService::fillGapsFromWowheadNoCooldown'                                => [SpellCooldownImportServiceLoggingInterface::class, 'fillGapsFromWowheadNoCooldown', ['spellId' => 1], Level::Debug],
            'SpellCooldownImportService::fillGapsFromWowheadFilled'                                    => [SpellCooldownImportServiceLoggingInterface::class, 'fillGapsFromWowheadFilled', ['spellId' => 1, 'cooldownMs' => 1, 'charges' => 1], Level::Info],
            'SpellTuningDiffService::diffStart'                                                        => [SpellTuningDiffServiceLoggingInterface::class, 'diffStart', ['fromBuild' => 'value', 'toBuild' => 'value', 'gameVersionId' => 1], Level::Info],
            'SpellTuningDiffService::diffSpellChanged'                                                 => [SpellTuningDiffServiceLoggingInterface::class, 'diffSpellChanged', ['spellId' => 1, 'changeCount' => 1], Level::Debug],
            'SpellTuningDiffService::diffEnd'                                                          => [SpellTuningDiffServiceLoggingInterface::class, 'diffEnd', [], Level::Info, ['diffStart', ['fromBuild' => 'value', 'toBuild' => 'value', 'gameVersionId' => 1]]],
            'SpellTuningDiffService::storeStart'                                                       => [SpellTuningDiffServiceLoggingInterface::class, 'storeStart', ['fromBuild' => 'value', 'toBuild' => 'value', 'gameVersionId' => 1, 'changeCount' => 1], Level::Info],
            'SpellTuningDiffService::storeEnd'                                                         => [SpellTuningDiffServiceLoggingInterface::class, 'storeEnd', [], Level::Info, ['storeStart', ['fromBuild' => 'value', 'toBuild' => 'value', 'gameVersionId' => 1, 'changeCount' => 1]]],
            'SpellDamageCalibrationService::calibrateStart'                                            => [SpellDamageCalibrationServiceLoggingInterface::class, 'calibrateStart', ['spellCount' => 1], Level::Info],
            'SpellDamageCalibrationService::calibrateEnd'                                              => [SpellDamageCalibrationServiceLoggingInterface::class, 'calibrateEnd', [], Level::Info, ['calibrateStart', ['spellCount' => 1]]],
            'SpellDamageCalibrationService::calibrateDisagreed'                                        => [SpellDamageCalibrationServiceLoggingInterface::class, 'calibrateDisagreed', ['spellId' => 1, 'candidates' => [1 => 1.5]], Level::Debug],
            'SpellDamageCalibrationService::calibrateMisaligned'                                       => [SpellDamageCalibrationServiceLoggingInterface::class, 'calibrateMisaligned', ['spellId' => 1, 'ours' => 1.5, 'theirs' => 1.5], Level::Debug],
            'MDTImportStringService::parseObjectAfterConversionFloorStillOnFacade'                     => [MDTImportStringServiceLoggingInterface::class, 'parseObjectAfterConversionFloorStillOnFacade', ['latLngWithFloor' => ['key' => 'value']], Level::Warning],
            'MDTImportStringService::getDetailsStart'                                                  => [MDTImportStringServiceLoggingInterface::class, 'getDetailsStart', [], Level::Info],
            'MDTImportStringService::getDetailsEnd'                                                    => [MDTImportStringServiceLoggingInterface::class, 'getDetailsEnd', [], Level::Info, ['getDetailsStart', []]],
            'MDTImportStringService::getDungeonRouteStart'                                             => [MDTImportStringServiceLoggingInterface::class, 'getDungeonRouteStart', ['sandbox' => true, 'save' => true, 'importAsThisWeek' => true], Level::Info],
            'MDTImportStringService::getDungeonRouteEnd'                                               => [MDTImportStringServiceLoggingInterface::class, 'getDungeonRouteEnd', [], Level::Info, ['getDungeonRouteStart', ['sandbox' => true, 'save' => true, 'importAsThisWeek' => true]]],
            'MDTImportStringService::setEncodedStringEncodedString'                                    => [MDTImportStringServiceLoggingInterface::class, 'setEncodedStringEncodedString', ['encodedString' => 'value'], Level::Debug],
            'MDTImportStringService::parseMdtNpcClonesInPullEnemyForcesNotFound'                       => [MDTImportStringServiceLoggingInterface::class, 'parseMdtNpcClonesInPullEnemyForcesNotFound', ['npcId' => 1], Level::Warning],
            'MDTMappingImportService::importMappingVersionFromMDTMappingChanged'                       => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTMappingChanged', ['mdtMappingHash' => 'value', 'latestMdtMappingHash' => 'value'], Level::Info],
            'MDTMappingImportService::importMappingVersionFromMDTCreateMappingVersion'                 => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTCreateMappingVersion', ['version' => 1, 'id' => 1], Level::Info],
            'MDTMappingImportService::importMappingVersionFromMDTStart'                                => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTStart', ['dungeonId' => 1], Level::Info],
            'MDTMappingImportService::importMappingVersionFromMDTDeletePartialMappingVersion'          => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTDeletePartialMappingVersion', ['version' => 1, 'id' => 1, 'throwable' => new RuntimeException('failure')], Level::Error],
            'MDTMappingImportService::importMappingVersionFromMDTEnd'                                  => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTEnd', [], Level::Info, ['importMappingVersionFromMDTStart', ['dungeonId' => 1]]],
            'MDTMappingImportService::importMappingVersionFromMDTPendingAcceptance'                    => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTPendingAcceptance', ['key' => 'value', 'version' => 1], Level::Warning],
            'MDTMappingImportService::acceptMDTMappingForPendingMappingVersion'                        => [MDTMappingImportServiceLoggingInterface::class, 'acceptMDTMappingForPendingMappingVersion', ['key' => 'value', 'version' => 1, 'mdtMappingHash' => 'value', 'latestMdtMappingHash' => 'value'], Level::Info],
            'MDTMappingImportService::importDungeonMappingVersionFromMDTNoChangeDetected'              => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonMappingVersionFromMDTNoChangeDetected', ['key' => 'value', 'latestMdtMappingHash' => 'value'], Level::Warning],
            'MDTMappingImportService::importDungeonStart'                                              => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonStart', [], Level::Info],
            'MDTMappingImportService::importDungeonTotalCounts'                                        => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonTotalCounts', ['mdtDungeonID' => 1, 'normal' => 1, 'teeming' => 1], Level::Info],
            'MDTMappingImportService::importDungeonOK'                                                 => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonOK', [], Level::Debug],
            'MDTMappingImportService::importDungeonFailed'                                             => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonFailed', [], Level::Error],
            'MDTMappingImportService::importDungeonEnd'                                                => [MDTMappingImportServiceLoggingInterface::class, 'importDungeonEnd', [], Level::Info, ['importDungeonStart', []]],
            'MDTMappingImportService::importNpcsDataFromMDTStart'                                      => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTStart', ['key' => 'value'], Level::Info],
            'MDTMappingImportService::importNpcsDataFromMDTIgnoreNpc'                                  => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTIgnoreNpc', ['npcId' => 1], Level::Info],
            'MDTMappingImportService::importNpcsDataFromMDTNpcNotMarkedForAllDungeons'                 => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTNpcNotMarkedForAllDungeons', ['npcId' => 1], Level::Error],
            'MDTMappingImportService::importNpcsDataFromMDTSaveNpcException'                           => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTSaveNpcException', ['exception' => new RuntimeException('failure')], Level::Error],
            'MDTMappingImportService::importNpcsDataFromMDTNpcsUpdate'                                 => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTNpcsUpdate', ['npcsUpdated' => 1, 'npcsInserted' => 1, 'npcDungeonsInserted' => 1], Level::Debug],
            'MDTMappingImportService::importNpcsDataFromMDTEnd'                                        => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTEnd', [], Level::Info, ['importNpcsDataFromMDTStart', ['key' => 'value']]],
            'MDTMappingImportService::importNpcsStart'                                                 => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsStart', [], Level::Info],
            'MDTMappingImportService::importNpcsDataFromMDTSaveNewNpc'                                 => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsDataFromMDTSaveNewNpc', ['npcId' => 1], Level::Debug],
            'MDTMappingImportService::importNpcsUnableToFindNpc'                                       => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsUnableToFindNpc', ['npcId' => 1], Level::Warning],
            'MDTMappingImportService::importNpcsUpdateExistingNpc'                                     => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsUpdateExistingNpc', ['npcId' => 1], Level::Debug],
            'MDTMappingImportService::importNpcsEnd'                                                   => [MDTMappingImportServiceLoggingInterface::class, 'importNpcsEnd', [], Level::Info, ['importNpcsStart', []]],
            'MDTMappingImportService::importEnemiesStart'                                              => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesStart', [], Level::Info],
            'MDTMappingImportService::importEnemiesSkipIgnoredByNpcEnemy'                              => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesSkipIgnoredByNpcEnemy', ['uniqueKey' => 'value'], Level::Debug],
            'MDTMappingImportService::importEnemiesSkipTeemingEnemy'                                   => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesSkipTeemingEnemy', ['uniqueKey' => 'value'], Level::Debug],
            'MDTMappingImportService::importEnemiesDistanceTooLargeNotTransferringExistingEnemyLatLng' => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesDistanceTooLargeNotTransferringExistingEnemyLatLng', ['mdtUniqueKey' => 'value', 'distance' => 1.5], Level::Warning],
            'MDTMappingImportService::importEnemiesRecoverPropertiesFromExistingEnemy'                 => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesRecoverPropertiesFromExistingEnemy', ['uniqueKey' => 'value', 'updatedFields' => ['key' => 'value']], Level::Debug],
            'MDTMappingImportService::importEnemiesCannotRecoverPropertiesFromExistingEnemy'           => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesCannotRecoverPropertiesFromExistingEnemy', ['uniqueKey' => 'value'], Level::Error],
            'MDTMappingImportService::importEnemiesCannotRecoverEnemyForcesCheckpoint'                 => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesCannotRecoverEnemyForcesCheckpoint', ['uniqueKey' => 'value', 'enemyForcesCheckpointId' => 1], Level::Warning],
            'MDTMappingImportService::importEnemiesDeleteEmptyEnemyForcesCheckpoint'                   => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesDeleteEmptyEnemyForcesCheckpoint', ['enemyForcesCheckpointId' => 1, 'name' => 'value'], Level::Warning],
            'MDTMappingImportService::importEnemiesPrunedEmptyEnemyForcesCheckpoints'                  => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesPrunedEmptyEnemyForcesCheckpoints', ['dungeonId' => 1, 'count' => 1], Level::Error],
            'MDTMappingImportService::importEnemiesSaveNewEnemy'                                       => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesSaveNewEnemy', ['enemyId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemiesSaveNewEnemyException'                              => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesSaveNewEnemyException', ['exception' => new RuntimeException('failure')], Level::Error],
            'MDTMappingImportService::importEnemiesEnd'                                                => [MDTMappingImportServiceLoggingInterface::class, 'importEnemiesEnd', [], Level::Info, ['importEnemiesStart', []]],
            'MDTMappingImportService::importEnemyPacksStart'                                           => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksStart', [], Level::Info],
            'MDTMappingImportService::importEnemyPacksSaveNewEnemyPackOK'                              => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksSaveNewEnemyPackOK', ['enemyPackId' => 1, 'count' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPacksCoupleEnemyToPackStart'                          => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksCoupleEnemyToPackStart', ['enemyPackId' => 1], Level::Info],
            'MDTMappingImportService::importEnemyPacksCoupleEnemyToEnemyPack'                          => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksCoupleEnemyToEnemyPack', ['enemyId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPacksCoupleEnemyToPackEnd'                            => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksCoupleEnemyToPackEnd', [], Level::Info, ['importEnemyPacksCoupleEnemyToPackStart', ['enemyPackId' => 1]]],
            'MDTMappingImportService::importEnemyPacksEnd'                                             => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPacksEnd', [], Level::Info, ['importEnemyPacksStart', []]],
            'MDTMappingImportService::importEnemyPatrolsStart'                                         => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsStart', [], Level::Info],
            'MDTMappingImportService::importEnemyPatrolsUnableToFindAttachedEnemy'                     => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsUnableToFindAttachedEnemy', ['mdtCloneIndex' => 1, 'mdtNpcClone' => ['key' => 'value'], 'npcId' => 1, 'mdtId' => 1], Level::Error],
            'MDTMappingImportService::importEnemyPatrolsEnemyHasPatrol'                                => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsEnemyHasPatrol', ['uniqueKey' => 'value'], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsFoundPatrolIsEmpty'                            => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsFoundPatrolIsEmpty', ['uniqueKey' => 'value'], Level::Warning],
            'MDTMappingImportService::importEnemyPatrolsFoundExistingEnemyPatrol'                      => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsFoundExistingEnemyPatrol', ['enemyPatrolId' => 1], Level::Info],
            'MDTMappingImportService::importEnemyPatrolsSaveNewPolyline'                               => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsSaveNewPolyline', ['polylineId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsSaveNewMdtPolyline'                            => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsSaveNewMdtPolyline', ['polylineId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsSaveNewEnemyPatrol'                            => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsSaveNewEnemyPatrol', ['enemyPatrolId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsCoupleEnemyPatrolToPolyline'                   => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsCoupleEnemyPatrolToPolyline', ['enemyPatrolId' => 1, 'polylineId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsCoupleEnemyPatrolToMdtPolyline'                => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsCoupleEnemyPatrolToMdtPolyline', ['enemyPatrolId' => 1, 'polylineId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsCoupleEnemiesToEnemyPatrol'                    => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsCoupleEnemiesToEnemyPatrol', ['enemyPatrolId' => 1], Level::Debug],
            'MDTMappingImportService::importEnemyPatrolsClonedPatrolWithoutMdtPolyline'                => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsClonedPatrolWithoutMdtPolyline', ['newEnemyPatrolId' => 1], Level::Info],
            'MDTMappingImportService::importEnemyPatrolsEnd'                                           => [MDTMappingImportServiceLoggingInterface::class, 'importEnemyPatrolsEnd', [], Level::Info, ['importEnemyPatrolsStart', []]],
            'MDTMappingImportService::importMappingVersionFromMDTNpcSetReplaced'                       => [MDTMappingImportServiceLoggingInterface::class, 'importMappingVersionFromMDTNpcSetReplaced', ['dungeonKey' => 'value', 'previousNpcCount' => 1, 'incomingNpcCount' => 1, 'keptPercentage' => 1, 'forceImport' => true], Level::Error],
            'MDTMappingImportService::importMapPOIsStart'                                              => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsStart', [], Level::Info],
            'MDTMappingImportService::importMapPOIsMDTHasMapPOIs'                                      => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsMDTHasMapPOIs', [], Level::Debug],
            'MDTMappingImportService::importMapPOIsMissingTranslation'                                 => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsMissingTranslation', ['translationKey' => 'value'], Level::Error],
            'MDTMappingImportService::importMapPOIsDeletedClonedGenericItemMapIcons'                   => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsDeletedClonedGenericItemMapIcons', ['deletedCount' => 1], Level::Info],
            'MDTMappingImportService::importMapPOIsUnhandledMapPOI'                                    => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsUnhandledMapPOI', ['mdtMapPOIType' => 'value', 'spellId' => 1, 'textureFileDataId' => 1, 'subLevel' => 1], Level::Error],
            'MDTMappingImportService::importMapPOIsCreatedNewMapIcon'                                  => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsCreatedNewMapIcon', ['mapIconId' => 1, 'floorId' => 1, 'mapIconTypeId' => 1], Level::Debug],
            'MDTMappingImportService::importMapPOIsMapIconAlreadyExists'                               => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsMapIconAlreadyExists', ['mapIconId' => 1, 'latLng' => ['key' => 'value'], 'mdtMapPOIName' => 'value'], Level::Info],
            'MDTMappingImportService::importMapPOIsNewDungeonFloorSwitchMarkerOK'                      => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsNewDungeonFloorSwitchMarkerOK', ['dungeonFloorSwitchMarkerId' => 1, 'floorId' => 1, 'targetFloorId' => 1], Level::Debug],
            'MDTMappingImportService::importMapPOIsHaveExistingFloorSwitchMarkers'                     => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsHaveExistingFloorSwitchMarkers', ['count' => 1], Level::Info],
            'MDTMappingImportService::importMapPOIsHaveExistingDungeonStart'                           => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsHaveExistingDungeonStart', ['latLng' => ['key' => 'value']], Level::Info],
            'MDTMappingImportService::importMapPOIsEnd'                                                => [MDTMappingImportServiceLoggingInterface::class, 'importMapPOIsEnd', [], Level::Info, ['importMapPOIsStart', []]],
            'MDTMappingVersionService::getFloorAccuracyNoCloneFound'                                   => [MDTMappingVersionServiceLoggingInterface::class, 'getFloorAccuracyNoCloneFound', ['mdtNpcId' => 1, 'cloneIndex' => 1], Level::Warning],
            'MDTMappingExportService::getDungeonEnemiesEnemiesWithoutNpcIdFound'                       => [MDTMappingExportServiceLoggingInterface::class, 'getDungeonEnemiesEnemiesWithoutNpcIdFound', ['enemyIds' => ['key' => 'value']], Level::Warning],
            'LiveSessionBufferProcessingService::processBufferStart'                                   => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferStart', ['id' => 1, 'publicKey' => 'value'], Level::Info],
            'LiveSessionBufferProcessingService::processBufferNoPendingBatches'                        => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferNoPendingBatches', [], Level::Debug],
            'LiveSessionBufferProcessingService::processBufferPendingBatches'                          => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferPendingBatches', ['count' => 1, 'highestSequence' => 1], Level::Debug],
            'LiveSessionBufferProcessingService::processBufferNoConsumableBatches'                     => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferNoConsumableBatches', ['heldUntil' => 'value'], Level::Debug],
            'LiveSessionBufferProcessingService::processBufferUnableToWrite'                           => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferUnableToWrite', [], Level::Error],
            'LiveSessionBufferProcessingService::processBufferCombatSighting'                          => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferCombatSighting', ['eventTimestamp' => 'value', 'guid' => 'value', 'id' => 1], Level::Info],
            'LiveSessionBufferProcessingService::processBufferSkippedUnparsableLines'                  => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferSkippedUnparsableLines', ['count' => 1, 'firstLineNr' => 1, 'firstLine' => 'value', 'firstMessage' => 'value'], Level::Warning],
            'LiveSessionBufferProcessingService::processBufferEnd'                                     => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processBufferEnd', [], Level::Info, ['processBufferStart', ['id' => 1, 'publicKey' => 'value']]],
            'LiveSessionBufferProcessingService::writeCombatLogUnableToDecompressCheckpoint'           => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'writeCombatLogUnableToDecompressCheckpoint', [], Level::Error],
            'LiveSessionBufferProcessingService::writeCombatLogUnableToDecompressBatch'                => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'writeCombatLogUnableToDecompressBatch', ['batchId' => 1], Level::Error],
            'LiveSessionBufferProcessingService::saveCheckpointUnableToCompress'                       => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'saveCheckpointUnableToCompress', [], Level::Error],
            'LiveSessionBufferProcessingService::selectConsumableBatchesHeldBack'                      => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'selectConsumableBatchesHeldBack', ['expectedSequence' => 1, 'nextSequence' => 1, 'heldCount' => 1, 'heldUntil' => 'value'], Level::Info],
            'LiveSessionBufferProcessingService::selectConsumableBatchesSkippedGap'                    => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'selectConsumableBatchesSkippedGap', ['expectedSequence' => 1, 'nextSequence' => 1, 'heldCount' => 1], Level::Warning],
            'LiveSessionBufferProcessingService::processPlayerPositionsNoLastKnownPlayerPositions'     => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processPlayerPositionsNoLastKnownPlayerPositions', [], Level::Debug],
            'LiveSessionBufferProcessingService::processPlayerPositionsSavedPlayerPosition'            => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processPlayerPositionsSavedPlayerPosition', ['id' => 1, 'playerGuid' => 'value', 'characterName' => 'value'], Level::Debug],
            'LiveSessionBufferProcessingService::processEnemiesBuildFailed'                            => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'processEnemiesBuildFailed', ['throwable' => new RuntimeException('failure')], Level::Error],
            'LiveSessionBufferProcessingService::filterRecentlySeenEnemiesStart'                       => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'filterRecentlySeenEnemiesStart', ['count' => 1, 'newestEventTimestamp' => 'value'], Level::Info],
            'LiveSessionBufferProcessingService::filterRecentlySeenEnemiesNewestEventTimestampNull'    => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'filterRecentlySeenEnemiesNewestEventTimestampNull', [], Level::Warning],
            'LiveSessionBufferProcessingService::filterRecentlySeenEnemiesTimedOut'                    => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'filterRecentlySeenEnemiesTimedOut', ['guid' => 'value', 'lastSeenAt' => 'value'], Level::Info],
            'LiveSessionBufferProcessingService::filterRecentlySeenEnemiesEnd'                         => [LiveSessionBufferProcessingServiceLoggingInterface::class, 'filterRecentlySeenEnemiesEnd', ['count' => 1], Level::Info, ['filterRecentlySeenEnemiesStart', ['count' => 1, 'newestEventTimestamp' => 'value']]],
            'LiveSessionStateService::broadcastStateIfChangedUnchanged'                                => [LiveSessionStateServiceLoggingInterface::class, 'broadcastStateIfChangedUnchanged', ['liveSessionId' => 1, 'hash' => 'value'], Level::Debug],
            'LiveSessionStateService::broadcastSent'                                                   => [LiveSessionStateServiceLoggingInterface::class, 'broadcastSent', ['liveSessionId' => 1, 'hash' => 'value'], Level::Debug],
            'LiveSessionStateService::broadcastFailed'                                                 => [LiveSessionStateServiceLoggingInterface::class, 'broadcastFailed', ['liveSessionId' => 1, 'throwable' => new RuntimeException('failure')], Level::Warning],
            'LiveSessionStateService::withBroadcastLockTimedOut'                                       => [LiveSessionStateServiceLoggingInterface::class, 'withBroadcastLockTimedOut', ['liveSessionId' => 1, 'waitSeconds' => 1], Level::Warning],
            'ProcessRouteFloorThumbnail::handleStart'                                                  => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleStart', ['publicKey' => 'value', 'dungeonRouteId' => 1, 'mappingVersionId' => 1, 'floorIndex' => 1, 'attempts' => 1], Level::Info],
            'ProcessRouteFloorThumbnail::handleThumbnailGenerationPaused'                              => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleThumbnailGenerationPaused', [], Level::Info],
            'ProcessRouteFloorThumbnail::handleCreateThumbnailError'                                   => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleCreateThumbnailError', [], Level::Warning],
            'ProcessRouteFloorThumbnail::handleThumbnailAlreadyUpToDate'                               => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleThumbnailAlreadyUpToDate', [], Level::Info],
            'ProcessRouteFloorThumbnail::handleMaxAttemptsReached'                                     => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleMaxAttemptsReached', [], Level::Warning],
            'ProcessRouteFloorThumbnail::handleEnd'                                                    => [ProcessRouteFloorThumbnailLoggingInterface::class, 'handleEnd', ['result' => true], Level::Info, ['handleStart', ['publicKey' => 'value', 'dungeonRouteId' => 1, 'mappingVersionId' => 1, 'floorIndex' => 1, 'attempts' => 1]]],
            'ProcessRouteFloorThumbnailCustom::handleStart'                                            => [ProcessRouteFloorThumbnailCustomLoggingInterface::class, 'handleStart', ['publicKey' => 'value', 'floorIndex' => 1, 'id' => 1, 'attempts' => 1, 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1], Level::Info],
            'ProcessRouteFloorThumbnailCustom::handleCreateCustomThumbnailError'                       => [ProcessRouteFloorThumbnailCustomLoggingInterface::class, 'handleCreateCustomThumbnailError', [], Level::Error],
            'ProcessRouteFloorThumbnailCustom::handleFinishedProcessing'                               => [ProcessRouteFloorThumbnailCustomLoggingInterface::class, 'handleFinishedProcessing', [], Level::Debug],
            'ProcessRouteFloorThumbnailCustom::handleMaxAttemptsReached'                               => [ProcessRouteFloorThumbnailCustomLoggingInterface::class, 'handleMaxAttemptsReached', [], Level::Warning],
            'ProcessRouteFloorThumbnailCustom::handleEnd'                                              => [ProcessRouteFloorThumbnailCustomLoggingInterface::class, 'handleEnd', [], Level::Info, ['handleStart', ['publicKey' => 'value', 'floorIndex' => 1, 'id' => 1, 'attempts' => 1, 'viewportWidth' => 1, 'viewportHeight' => 1, 'imageWidth' => 1, 'imageHeight' => 1, 'zoomLevel' => 1.5, 'quality' => 1]]],
            'CombatLogEventService::getCombatLogEventsStart'                                           => [CombatLogEventServiceLoggingInterface::class, 'getCombatLogEventsStart', ['filters' => ['key' => 'value']], Level::Info],
            'CombatLogEventService::getCombatLogEventsException'                                       => [CombatLogEventServiceLoggingInterface::class, 'getCombatLogEventsException', ['e' => new RuntimeException('failure')], Level::Error],
            'CombatLogEventService::getCombatLogEventsEnd'                                             => [CombatLogEventServiceLoggingInterface::class, 'getCombatLogEventsEnd', [], Level::Info, ['getCombatLogEventsStart', ['filters' => ['key' => 'value']]]],
            'CombatLogEventService::getGeotileGridAggregationStart'                                    => [CombatLogEventServiceLoggingInterface::class, 'getGeotileGridAggregationStart', ['filters' => ['key' => 'value']], Level::Info],
            'CombatLogEventService::getGeotileGridAggregationException'                                => [CombatLogEventServiceLoggingInterface::class, 'getGeotileGridAggregationException', ['e' => new RuntimeException('failure')], Level::Error],
            'CombatLogEventService::getGeotileGridAggregationEnd'                                      => [CombatLogEventServiceLoggingInterface::class, 'getGeotileGridAggregationEnd', [], Level::Info, ['getGeotileGridAggregationStart', ['filters' => ['key' => 'value']]]],
            'CombatLogEventService::getRunCountResult'                                                 => [CombatLogEventServiceLoggingInterface::class, 'getRunCountResult', ['runCount' => 1], Level::Debug],
            'CombatLogEventService::getRunCountException'                                              => [CombatLogEventServiceLoggingInterface::class, 'getRunCountException', ['e' => new RuntimeException('failure')], Level::Error],
            'CombatLogEventService::getRunCountPerDungeonResult'                                       => [CombatLogEventServiceLoggingInterface::class, 'getRunCountPerDungeonResult', ['runCount' => ['key' => 'value']], Level::Debug],
            'CombatLogEventService::getRunCountPerDungeonException'                                    => [CombatLogEventServiceLoggingInterface::class, 'getRunCountPerDungeonException', ['e' => new RuntimeException('failure')], Level::Error],
            'CombatLogEventService::getAvailableDateRangeResult'                                       => [CombatLogEventServiceLoggingInterface::class, 'getAvailableDateRangeResult', ['start' => 1, 'end' => 1], Level::Debug],
            'CombatLogEventService::getAvailableDateRangeException'                                    => [CombatLogEventServiceLoggingInterface::class, 'getAvailableDateRangeException', ['e' => new RuntimeException('failure')], Level::Error],
            'EnemyForcesDb2Service::diffEnemyForcesStart'                                              => [EnemyForcesDb2ServiceLoggingInterface::class, 'diffEnemyForcesStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1], Level::Info],
            'EnemyForcesDb2Service::diffEnemyForcesEnd'                                                => [EnemyForcesDb2ServiceLoggingInterface::class, 'diffEnemyForcesEnd', [], Level::Info, ['diffEnemyForcesStart', ['product' => 'value', 'build' => 'value', 'gameVersionId' => 1]]],
            'EnemyForcesDb2Service::diffEnemyForcesUnknownBuild'                                       => [EnemyForcesDb2ServiceLoggingInterface::class, 'diffEnemyForcesUnknownBuild', ['product' => 'value'], Level::Error],
            'EnemyForcesDb2Service::diffEnemyForcesNoDungeons'                                         => [EnemyForcesDb2ServiceLoggingInterface::class, 'diffEnemyForcesNoDungeons', ['gameVersionId' => 1], Level::Error],
            'EnemyForcesDb2Service::diffEnemyForcesUnresolvedDungeon'                                  => [EnemyForcesDb2ServiceLoggingInterface::class, 'diffEnemyForcesUnresolvedDungeon', ['dungeonId' => 1, 'reason' => 'value'], Level::Warning],
            'EnemyForcesDb2Service::writeEnemyForcesStart'                                             => [EnemyForcesDb2ServiceLoggingInterface::class, 'writeEnemyForcesStart', ['dungeonId' => 1, 'mappingVersionId' => 1], Level::Info],
            'EnemyForcesDb2Service::writeEnemyForcesEnd'                                               => [EnemyForcesDb2ServiceLoggingInterface::class, 'writeEnemyForcesEnd', [], Level::Info, ['writeEnemyForcesStart', ['dungeonId' => 1, 'mappingVersionId' => 1]]],
            'EnemyForcesDb2Service::writeEnemyForcesRequired'                                          => [EnemyForcesDb2ServiceLoggingInterface::class, 'writeEnemyForcesRequired', ['ourEnemyForcesRequired' => 1, 'db2EnemyForcesRequired' => 1], Level::Info],
            'EnemyForcesDb2Service::writeEnemyForcesUpdateNpc'                                         => [EnemyForcesDb2ServiceLoggingInterface::class, 'writeEnemyForcesUpdateNpc', ['npcId' => 1, 'ourEnemyForces' => 1, 'db2EnemyForces' => 1], Level::Info],
            'EnemyForcesDb2Service::writeEnemyForcesCreateNpc'                                         => [EnemyForcesDb2ServiceLoggingInterface::class, 'writeEnemyForcesCreateNpc', ['npcId' => 1, 'db2EnemyForces' => 1], Level::Info],
            'DungeonService::importInstanceIdsFromCsvStart'                                            => [DungeonServiceLoggingInterface::class, 'importInstanceIdsFromCsvStart', ['filePath' => 'value'], Level::Info],
            'DungeonService::importInstanceIdsFromCsvUnableToParseFile'                                => [DungeonServiceLoggingInterface::class, 'importInstanceIdsFromCsvUnableToParseFile', [], Level::Error],
            'DungeonService::importInstanceIdsFromCsvInstanceIdEmpty'                                  => [DungeonServiceLoggingInterface::class, 'importInstanceIdsFromCsvInstanceIdEmpty', ['index' => 1], Level::Warning],
            'DungeonService::importInstanceIdsFromCsvUpdatedZoneId'                                    => [DungeonServiceLoggingInterface::class, 'importInstanceIdsFromCsvUpdatedZoneId', ['dungeonKey' => 'value', 'instanceId' => 1], Level::Debug],
            'DungeonService::importInstanceIdsFromCsvEnd'                                              => [DungeonServiceLoggingInterface::class, 'importInstanceIdsFromCsvEnd', [], Level::Info, ['importInstanceIdsFromCsvStart', ['filePath' => 'value']]],
            'WalkGraphService::buildGraphNoRuns'                                                       => [WalkGraphServiceLoggingInterface::class, 'buildGraphNoRuns', ['uiMapId' => 1], Level::Debug],
            'WalkGraphService::buildGraphKeptSeededGraph'                                              => [WalkGraphServiceLoggingInterface::class, 'buildGraphKeptSeededGraph', ['uiMapId' => 1, 'runCount' => 1, 'seededRunCount' => 1, 'minRuns' => 1, 'prunedContributionCount' => 1], Level::Info],
            'WalkGraphService::buildGraphBuilt'                                                        => [WalkGraphServiceLoggingInterface::class, 'buildGraphBuilt', ['uiMapId' => 1, 'runCount' => 1, 'nodeCount' => 1, 'edgeCount' => 1, 'largestComponentNodeCount' => 1, 'prunedContributionCount' => 1], Level::Info],
            'WalkGraphService::calculatePackWalkDistancesTooFewRuns'                                   => [WalkGraphServiceLoggingInterface::class, 'calculatePackWalkDistancesTooFewRuns', ['mappingVersionId' => 1, 'floorId' => 1, 'runCount' => 1, 'minRuns' => 1], Level::Debug],
            'WalkGraphService::calculatePackWalkDistancesCalculated'                                   => [WalkGraphServiceLoggingInterface::class, 'calculatePackWalkDistancesCalculated', ['mappingVersionId' => 1, 'floorId' => 1, 'packCount' => 1, 'snappedPackCount' => 1, 'pairCount' => 1, 'walkedPairCount' => 1, 'markerCount' => 1, 'snappedMarkerCount' => 1, 'packMarkerCount' => 1, 'walkedPackMarkerCount' => 1, 'markerPairCount' => 1, 'walkedMarkerPairCount' => 1], Level::Info],
            'ChallengeModeRunDataService::convertStart'                                                => [ChallengeModeRunDataServiceLoggingInterface::class, 'convertStart', [], Level::Info],
            'ChallengeModeRunDataService::convertEnd'                                                  => [ChallengeModeRunDataServiceLoggingInterface::class, 'convertEnd', [], Level::Info, ['convertStart', []]],
            'ChallengeModeRunDataService::convertChallengeModeRunDataStart'                            => [ChallengeModeRunDataServiceLoggingInterface::class, 'convertChallengeModeRunDataStart', ['challengeModeRunDataId' => 1], Level::Info],
            'ChallengeModeRunDataService::convertChallengeModeRunDataNoChallengeModeIdSet'             => [ChallengeModeRunDataServiceLoggingInterface::class, 'convertChallengeModeRunDataNoChallengeModeIdSet', [], Level::Debug],
            'ChallengeModeRunDataService::convertChallengeModeRunDataEnd'                              => [ChallengeModeRunDataServiceLoggingInterface::class, 'convertChallengeModeRunDataEnd', ['count' => 1], Level::Info, ['convertChallengeModeRunDataStart', ['challengeModeRunDataId' => 1]]],
            'NpcEncounterMechanicService::buildEncounterTooFewRuns'                                    => [NpcEncounterMechanicServiceLoggingInterface::class, 'buildEncounterTooFewRuns', ['dungeonId' => 1, 'encounterId' => 1, 'runCount' => 1, 'minRuns' => 1], Level::Debug],
            'NpcEncounterMechanicService::buildEncounterNoGameVersion'                                 => [NpcEncounterMechanicServiceLoggingInterface::class, 'buildEncounterNoGameVersion', ['dungeonId' => 1, 'encounterId' => 1], Level::Warning],
            'NpcEncounterMechanicService::buildEncounterBuilt'                                         => [NpcEncounterMechanicServiceLoggingInterface::class, 'buildEncounterBuilt', ['dungeonId' => 1, 'encounterId' => 1, 'runCount' => 1, 'rowCount' => 1], Level::Info],
            'TelemetryService::recordDataPointsFailed'                                                 => [TelemetryServiceLoggingInterface::class, 'recordDataPointsFailed', ['dataPointCount' => 1, 'exception' => 'value'], Level::Error],
            'TelemetryService::checkCommandRunDurationSlowRun'                                         => [TelemetryServiceLoggingInterface::class, 'checkCommandRunDurationSlowRun', ['commandName' => 'value', 'elapsedMs' => 1.5, 'medianMs' => 1.5, 'runs' => 1, 'factor' => 1.5], Level::Error],
            'TelemetryService::checkCommandRunDurationFailed'                                          => [TelemetryServiceLoggingInterface::class, 'checkCommandRunDurationFailed', ['commandName' => 'value', 'exception' => 'value'], Level::Error],
            'CloudflareService::getIpRangesInvalidIpAddress'                                           => [CloudflareServiceLoggingInterface::class, 'getIpRangesInvalidIpAddress', ['ipAddress' => 'value'], Level::Warning],
        ];
    }
}
