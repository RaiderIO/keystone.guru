<?php

namespace Tests\Unit\App\Logging;

use App\Http\Middleware\Api\Logging\ApiAuthenticationLoggingInterface;
use App\Http\Middleware\Logging\DebugInfoContextLoggerLoggingInterface;
use App\Logging\EventStructuredLoggingInterface;
use App\Service\AffixGroup\Logging\AffixGroupEaseTierServiceLoggingInterface;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Notification\Logging\NotificationServiceLoggingInterface;
use App\Service\UrlThreat\Logging\UrlThreatServiceLoggingInterface;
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
            'CacheService::getFailedRedisConnection'                               => [CacheServiceLoggingInterface::class, 'getFailedRedisConnection', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::rememberFailedToSetCache'                               => [CacheServiceLoggingInterface::class, 'rememberFailedToSetCache', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::rememberFailedToAcquireLock'                            => [CacheServiceLoggingInterface::class, 'rememberFailedToAcquireLock', ['key' => 'value', 'e' => new RuntimeException('failure')], Level::Error],
            'CacheService::deleteKeysByPatternStart'                               => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternStart', ['connection' => 'value', 'seconds' => 1], Level::Info],
            'CacheService::deleteKeysByPatternScanFailed'                          => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternScanFailed', ['nextKey' => 1], Level::Warning],
            'CacheService::deleteKeysByPatternRegexError'                          => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternRegexError', ['regex' => 'value', 'redisKey' => 'value'], Level::Error],
            'CacheService::deleteKeysByPatternFailedToDeleteAllKeys'               => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternFailedToDeleteAllKeys', ['amount' => 1, 'total' => 1], Level::Error],
            'CacheService::deleteKeysByPatternProgress'                            => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternProgress', ['index' => 1, 'deletedKeysCount' => 1], Level::Debug],
            'CacheService::deleteKeysByPatternEnd'                                 => [CacheServiceLoggingInterface::class, 'deleteKeysByPatternEnd', ['deletedKeysCount' => 1], Level::Info, ['deleteKeysByPatternStart', ['connection' => 'value', 'seconds' => 1]]],
            'ApiAuthentication::handleAuthenticationFailed'                        => [ApiAuthenticationLoggingInterface::class, 'handleAuthenticationFailed', ['result' => 'value'], Level::Warning],
            'ApiAuthentication::handleBasicAuthenticationDeprecated'               => [ApiAuthenticationLoggingInterface::class, 'handleBasicAuthenticationDeprecated', ['userId' => 1], Level::Info],
            'DebugInfoContextLogger::handleStart'                                  => [DebugInfoContextLoggerLoggingInterface::class, 'handleStart', ['url' => 'value', 'method' => 'value'], Level::Info],
            'DebugInfoContextLogger::handleEnd'                                    => [DebugInfoContextLoggerLoggingInterface::class, 'handleEnd', [], Level::Info, ['handleStart', ['url' => 'value', 'method' => 'value']]],
            'UrlThreatService::isThreatRequestFailed'                              => [UrlThreatServiceLoggingInterface::class, 'isThreatRequestFailed', ['url' => 'value', 'message' => 'value'], Level::Warning],
            'UrlThreatService::isThreatInvalidResponse'                            => [UrlThreatServiceLoggingInterface::class, 'isThreatInvalidResponse', ['url' => 'value', 'status' => 1], Level::Warning],
            'UrlThreatService::isThreatFound'                                      => [UrlThreatServiceLoggingInterface::class, 'isThreatFound', ['url' => 'value', 'host' => 'value'], Level::Info],
            'AffixGroupEaseTierService::parseTierListUnknownAffixGroup'            => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListUnknownAffixGroup', ['affixGroupString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListInvalidLastUpdated'           => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListInvalidLastUpdated', ['exception' => new RuntimeException('failure'), 'lastUpdated' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListParseTierStart'               => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListParseTierStart', ['affixGroupString' => 'value', 'tier' => 'value', 'count' => 1], Level::Info],
            'AffixGroupEaseTierService::parseTierListUnknownDungeon'               => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListUnknownDungeon', ['dungeonName' => 'value'], Level::Error],
            'AffixGroupEaseTierService::parseTierListSavedDungeonTier'             => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListSavedDungeonTier', ['dungeonName' => 'value', 'tier' => 'value'], Level::Debug],
            'AffixGroupEaseTierService::parseTierListParseTierEnd'                 => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListParseTierEnd', [], Level::Info, ['parseTierListParseTierStart', ['affixGroupString' => 'value', 'tier' => 'value', 'count' => 1]]],
            'AffixGroupEaseTierService::parseTierListSave'                         => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListSave', ['result' => true], Level::Debug],
            'AffixGroupEaseTierService::parseTierListDataNotUpdatedYet'            => [AffixGroupEaseTierServiceLoggingInterface::class, 'parseTierListDataNotUpdatedYet', [], Level::Info],
            'AffixGroupEaseTierService::getAffixGroupByStringUnknownAffixes'       => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringUnknownAffixes', ['unknownAffixes' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringNoAffixes'            => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringNoAffixes', ['affixString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringNoMatchingAffixGroup' => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringNoMatchingAffixGroup', ['affixString' => 'value'], Level::Error],
            'AffixGroupEaseTierService::getAffixGroupByStringAmbiguousAffixes'     => [AffixGroupEaseTierServiceLoggingInterface::class, 'getAffixGroupByStringAmbiguousAffixes', ['affixString' => 'value', 'matchingAffixes' => 'value'], Level::Error],
            'NotificationService::createMessageDeduplicated'                       => [NotificationServiceLoggingInterface::class, 'createMessageDeduplicated', ['dedupeKey' => 'value', 'notificationMessageId' => 1], Level::Debug],
            'NotificationService::deliverDispatchedToQueue'                        => [NotificationServiceLoggingInterface::class, 'deliverDispatchedToQueue', ['notificationMessageId' => 1, 'userCount' => 1], Level::Info],
            'NotificationService::deliverInline'                                   => [NotificationServiceLoggingInterface::class, 'deliverInline', ['notificationMessageId' => 1, 'userCount' => 1], Level::Debug],
            'NotificationService::markReadNotVisible'                              => [NotificationServiceLoggingInterface::class, 'markReadNotVisible', ['notificationMessageId' => 1, 'userId' => 1], Level::Warning],
            'NotificationService::retract'                                         => [NotificationServiceLoggingInterface::class, 'retract', ['notificationMessageId' => 1, 'deliveryCount' => 1], Level::Info],
        ];
    }
}
